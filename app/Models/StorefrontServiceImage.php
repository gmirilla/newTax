<?php

namespace App\Models;

use App\Models\Concerns\HasThumbnail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorefrontServiceImage extends Model
{
    use HasThumbnail;

    protected $fillable = [
        'tenant_id', 'storefront_service_id', 'image_path', 'thumb_path', 'sort_order',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function ($query) {
            if (app()->bound('currentTenant')) {
                $query->where('storefront_service_images.tenant_id', app('currentTenant')->id);
            }
        });
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(StorefrontService::class, 'storefront_service_id');
    }
}
