<?php

namespace App\Console\Commands;

use App\Models\Storefront;
use App\Models\StorefrontProductImage;
use App\Models\StorefrontServiceImage;
use App\Services\ThumbnailService;
use Illuminate\Console\Command;

class MakeShopThumbnails extends Command
{
    protected $signature = 'storefront:make-thumbnails';

    protected $description = 'Make small copies of shop photos uploaded before thumbnails existed (safe to run again)';

    public function handle(ThumbnailService $thumbs): int
    {
        $made = $skipped = 0;
        $jobs = [
            [StorefrontProductImage::class, 'image_path', 'thumb_path', 480, 480],
            [StorefrontServiceImage::class, 'image_path', 'thumb_path', 480, 480],
            [Storefront::class, 'banner_image', 'banner_thumb', 720, 240],
        ];

        foreach ($jobs as [$model, $from, $to, $w, $h]) {
            $model::withoutGlobalScope('tenant')->whereNotNull($from)->whereNull($to)
                ->chunkById(50, function ($rows) use ($thumbs, $from, $to, $w, $h, &$made, &$skipped) {
                    foreach ($rows as $row) {
                        $path = $thumbs->make($row->{$from}, $w, $h);
                        $path ? $made++ : $skipped++;
                        if ($path) {
                            $row->update([$to => $path]);
                        }
                    }
                });
        }

        $this->info("Made {$made} thumbnail(s)." . ($skipped ? " {$skipped} photo(s) were missing, unreadable or too large; the original is used for those." : ''));

        return self::SUCCESS;
    }
}
