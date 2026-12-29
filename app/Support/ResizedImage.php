<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Smaller WebP copies of uploaded images. A copy is made once, on the first visit, and kept in "resized" on the same disk. */
class ResizedImage
{
    private const MAX_PIXELS = 16_000_000;

    /** The address of the copy, or of the original when no smaller copy is possible. */
    public static function url(string $disk, ?string $path, int $width): ?string
    {
        if (blank($path)) {
            return null;
        }
        $storage = Storage::disk($disk);

        try {
            return $storage->url(self::copy($storage, $path, $width) ?? $path);
        } catch (Throwable $e) {
            report($e);

            return $storage->url($path);
        }
    }

    private static function copy(Filesystem $storage, string $path, int $width): ?string
    {
        if (! $storage->exists($path)) {
            return null;
        }
        // A new file with an old name gets a new copy
        $key  = substr(md5($path . $storage->lastModified($path) . $width), 0, 10);
        $copy = 'resized/' . (Str::slug(Str::limit(pathinfo($path, PATHINFO_FILENAME), 80, '')) ?: 'gorsel') . "-{$width}-{$key}.webp";
        if ($storage->exists($copy)) {
            return $copy;
        }
        if (Cache::has("resized-skip:{$key}")) {
            return null;
        }

        $body = $storage->get($path);
        $webp = self::webp($body, $width);
        if ($webp === null || strlen($webp) >= strlen($body)) {
            Cache::put("resized-skip:{$key}", true, now()->addDay());

            return null;
        }
        // Written under another name first, so that no visitor gets half a file
        $temporary = $copy . '.' . Str::random(8);
        if (! $storage->put($temporary, $webp) || ! $storage->move($temporary, $copy)) {
            return null;
        }

        return $copy;
    }

    private static function webp(string $body, int $width): ?string
    {
        $size = @getimagesizefromstring($body);
        if (! $size || ! in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $size[0] * $size[1] > self::MAX_PIXELS || ! function_exists('imagewebp')) {
            return null;
        }
        // Photos that the camera marked as turned would lose their direction
        if ($size['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($body));
            if (($exif['Orientation'] ?? 1) > 1) {
                return null;
            }
        }
        if (! $image = @imagecreatefromstring($body)) {
            return null;
        }
        imagepalettetotruecolor($image);
        if ($size[0] > $width) {
            $image = imagescale($image, $width);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        $saved = imagewebp($image, null, 80);
        $webp  = ob_get_clean();

        return $saved && $webp !== '' ? $webp : null;
    }
}
