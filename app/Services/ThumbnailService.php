<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Small WebP copies of shop photos, so a page of cards does not download full-size uploads.
 * Re-encoding also drops photo metadata such as GPS position.
 */
class ThumbnailService
{
    /** Path of the new thumbnail on the public disk, or null when one could not be made. */
    public function make(string $path, int $width = 480, int $height = 480): ?string
    {
        try {
            return $this->build($path, $width, $height);
        } catch (\Throwable $e) {
            // The original still works, so a bad photo must never block an upload.
            Log::warning('Thumbnail failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function delete(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    private function build(string $path, int $width, int $height): ?string
    {
        $disk = Storage::disk('public');
        if (! function_exists('imagewebp') || ! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);
        $size  = @getimagesizefromstring($bytes);
        if (! $size || $size[0] < 1 || $size[1] < 1 || ! $this->fitsInMemory($size[0] * $size[1])) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }

        $source = $this->upright($source, $bytes, $size[2]);
        [$w, $h] = [imagesx($source), imagesy($source)];

        // Crop from the centre to the wanted shape, and never enlarge a small photo.
        $scale = max($width / $w, $height / $h);
        $cropW = min($w, (int) round($width / $scale));
        $cropH = min($h, (int) round($height / $scale));
        $shrink = min(1, $scale);
        $outW  = max(1, (int) round($cropW * $shrink));
        $outH  = max(1, (int) round($cropH * $shrink));

        $thumb = imagecreatetruecolor($outW, $outH);
        imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
        imagecopyresampled($thumb, $source, 0, 0, intdiv($w - $cropW, 2), intdiv($h - $cropH, 2), $outW, $outH, $cropW, $cropH);

        ob_start();
        imagewebp($thumb, null, 76);
        $webp = (string) ob_get_clean();

        $target = dirname($path) . '/thumbs/' . pathinfo($path, PATHINFO_FILENAME) . '.webp';

        return $webp !== '' && $disk->put($target, $webp) ? $target : null;
    }

    /** Phones save portrait photos sideways with a note to rotate them. */
    private function upright(\GdImage $image, string $bytes, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif  = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
        $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }

    /** GD holds about 5 bytes a pixel, twice while rotating. Skip photos that would exhaust memory. */
    private function fitsInMemory(int $pixels): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        return $limit <= 0 || $pixels * 10 + 16_000_000 < $limit - memory_get_usage(true);
    }
}
