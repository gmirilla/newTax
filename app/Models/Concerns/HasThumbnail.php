<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Storage;

/** For models with image_path and thumb_path on the public disk. */
trait HasThumbnail
{
    /** Small version when there is one, otherwise the original upload. */
    public function thumbUrl(): string
    {
        return Storage::url($this->thumb_path ?: $this->image_path);
    }
}
