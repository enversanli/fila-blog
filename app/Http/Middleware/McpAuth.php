<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Key check of the MCP server: "Authorization: Bearer <MCP_CONNECTOR_KEY>". */
class McpAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('services.mcp.key');

        // A short key could be guessed, so it counts as not configured
        if (strlen($key) < 32) {
            return response()->json(['error' => 'MCP_CONNECTOR_KEY is not configured.'], 503);
        }

        // Header only: a key in the URL would end up in server logs
        $provided = preg_match('/^Bearer\s+(\S+)$/i', (string) $request->header('Authorization'), $match) ? $match[1] : '';

        if (! hash_equals($key, $provided)) {
            return response()->json(['error' => 'Unauthorized.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        return $next($request);
    }
}
