<?php

namespace App\Http\Controllers;

use App\Mcp\BlogTools;
use App\Mcp\NewsTools;
use App\Mcp\ToolException;
use App\Mcp\ToolSet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Remote MCP server (Streamable HTTP, stateless, JSON answers). The tools are in App\Mcp\BlogTools and App\Mcp\NewsTools. */
class McpController extends Controller
{
    private const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    /** @var list<ToolSet> */
    private array $sets;

    public function __construct(BlogTools $blog, NewsTools $news)
    {
        $this->sets = [$blog, $news];
    }

    public function __invoke(Request $request): Response
    {
        $message = json_decode($request->getContent(), true);
        if (! is_array($message)) {
            return $this->error(null, -32700, 'Parse error', 400);
        }
        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null)) {
            return $this->error(null, -32600, 'Invalid request', 400);
        }
        // Notifications get no answer
        if (! isset($message['id'])) {
            return response('', 202);
        }

        $id     = $message['id'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => $this->result($id, $this->initialize($params)),
            'ping'       => $this->result($id, new stdClass),
            'tools/list' => $this->result($id, ['tools' => array_merge(...array_map(fn (ToolSet $set) => $set->describe(), $this->sets))]),
            'tools/call' => $this->call($request, $id, $params),
            default      => $this->error($id, -32601, 'Method not found'),
        };
    }

    private function initialize(array $params): array
    {
        $version = $params['protocolVersion'] ?? null;

        return [
            'protocolVersion' => in_array($version, self::PROTOCOL_VERSIONS, true) ? $version : self::PROTOCOL_VERSIONS[0],
            'capabilities'    => ['tools' => new stdClass],
            'serverInfo'      => ['name' => 'almanyadayiz', 'version' => '1.1.0'],
            'instructions'    => 'Manages the Turkish articles (posts), news, categories and home page sliders of almanyadayiz.de. posts are guides that stay useful, news are current events with sources. New articles and news are drafts. Texts must not be copied from berlindeyiz.de or bulurum.de. Publish, unpublish or change public pages only when the user asked for it. Events are not here: the site shows the events of berlindeyiz.de.',
        ];
    }

    private function call(Request $request, mixed $id, array $params): Response
    {
        $name = $params['name'] ?? null;
        $tools = is_string($name) ? collect($this->sets)->first(fn (ToolSet $set) => $set->has($name)) : null;
        if (! $tools) {
            return $this->error($id, -32602, 'Unknown tool');
        }
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        $failed = true;
        try {
            $result = DB::transaction(fn () => $tools->call($name, $arguments));
            $failed = false;
        } catch (ValidationException $e) {
            $result = 'Nothing was changed. ' . implode(' ', collect($e->errors())->flatten()->all());
        } catch (ToolException $e) {
            $result = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $result = 'Server error. Nothing was changed.';
        }

        if (! $tools->isReadOnly($name)) {
            Log::info('MCP', ['tool' => $name, 'id' => $arguments['id'] ?? null, 'failed' => $failed, 'ip' => $request->ip()]);
        }

        return $this->result($id, [
            'content' => [['type' => 'text', 'text' => is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)]],
            'isError' => $failed,
        ]);
    }

    private function result(mixed $id, mixed $result): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function error(mixed $id, int $code, string $message, int $status = 200): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
