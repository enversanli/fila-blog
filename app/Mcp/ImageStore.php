<?php

namespace App\Mcp;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Downloads images for posts and sliders. The same image always gets the same file name, so it is stored once. */
class ImageStore
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /**
     * @param  array{int, int}|null  $fit  larger images are scaled down to this width and height
     * @return array{path: string, width: int, height: int}
     */
    public function fromUrl(string $url, string $disk, string $directory, string $name, ?array $fit = null): array
    {
        $response = $this->download($url);
        $body     = $response->successful() ? $response->body() : '';
        if (! $response->successful()) {
            throw new ToolException("The image could not be downloaded: HTTP {$response->status()}. Nothing was changed.");
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw new ToolException('The image is larger than 10 MB. Nothing was changed.');
        }
        // Trust the file content, not its name or the Content-Type header
        $size = @getimagesizefromstring($body);
        $type = $size['mime'] ?? '';
        if (! isset(self::TYPES[$type])) {
            throw new ToolException('This is not a jpg, png, webp or gif image. Nothing was changed.');
        }

        $file = trim($directory . '/' . (Str::slug(Str::limit($name, 80, '')) ?: 'gorsel') . '-' . substr(hash('sha256', $body), 0, 10) . '.' . self::TYPES[$type], '/');
        [$width, $height] = $size;
        if ($fit && ($width > $fit[0] || $height > $fit[1]) && $scaled = $this->scale($body, $type, $width, $height, $fit)) {
            [$body, $width, $height] = $scaled;
        }
        if (! Storage::disk($disk)->exists($file) && ! Storage::disk($disk)->put($file, $body)) {
            throw new ToolException('The image could not be saved. Nothing was changed.');
        }

        return ['path' => $file, 'width' => $width, 'height' => $height];
    }

    private function scale(string $body, string $type, int $width, int $height, array $fit): ?array
    {
        if ($type === 'image/gif' || $width * $height > 24_000_000 || ! function_exists('imagescale') || ! $image = @imagecreatefromstring($body)) {
            return null;
        }
        $factor = min($fit[0] / $width, $fit[1] / $height);
        imagepalettetotruecolor($image);
        $image = imagescale($image, max(1, (int) floor($width * $factor)), max(1, (int) floor($height * $factor)));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        match ($type) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png'  => imagepng($image),
            'image/webp' => imagewebp($image, null, 85),
        };

        return [ob_get_clean(), imagesx($image), imagesy($image)];
    }

    /** The server itself loads the address, so it must not lead into the internal network. Redirects are checked too. */
    private function download(string $url): Response
    {
        for ($i = 0; $i < 4; $i++) {
            $parts = parse_url($url) ?: [];
            $host  = $parts['host'] ?? '';
            if (strtolower($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || ($parts['port'] ?? 443) !== 443) {
                throw new ToolException('Only https image addresses are allowed. Nothing was changed.');
            }
            $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new ToolException('This image address is not allowed or does not exist. Nothing was changed.');
            }
            try {
                // The checked IP is pinned
                $response = Http::timeout(20)->withoutRedirecting()
                    ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]]])
                    ->get($url);
            } catch (Throwable $e) {
                throw new ToolException('The image could not be downloaded. Nothing was changed.', previous: $e);
            }
            $next = $response->header('Location');
            if (! $response->redirect() || $next === '') {
                return $response;
            }
            $url = str_starts_with($next, '/') && ! str_starts_with($next, '//') ? "https://{$host}{$next}" : $next;
        }
        throw new ToolException('The image address redirects too often. Nothing was changed.');
    }
}
