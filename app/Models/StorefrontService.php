<?php

namespace App\Models;

use App\Models\Concerns\ScreenedForDirectory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorefrontService extends Model
{
    use ScreenedForDirectory, SoftDeletes;

    public const MAX_IMAGES = 4;

    public const DIR_HELD    = 'held';
    public const DIR_HIDDEN  = 'hidden';
    public const DIR_CLEARED = 'cleared';

    protected $fillable = [
        'tenant_id', 'storefront_category_id', 'name', 'description',
        'price', 'price_on_request', 'is_published', 'vat_applicable', 'sort_order',
    ];

    protected $casts = [
        'price'          => 'decimal:2',
        'price_on_request' => 'boolean',
        'is_published'   => 'boolean',
        'vat_applicable' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if (! $m->exists || $m->isDirty(['name', 'description'])) {
                $m->screenForDirectory();
            }
        });

        static::addGlobalScope('tenant', function ($query) {
            if (app()->bound('currentTenant')) {
                $query->where('storefront_services.tenant_id', app('currentTenant')->id);
            }
        });
    }

    public function directoryText(): string
    {
        return $this->name . ' ' . $this->description;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StorefrontCategory::class, 'storefront_category_id');
    }

    /** True when customers must ask the shop for a price. Such a service can never be bought online. */
    public function isPriceOnRequest(): bool
    {
        return (bool) $this->price_on_request;
    }

    public function images(): HasMany
    {
        return $this->hasMany(StorefrontServiceImage::class)->orderBy('sort_order');
    }
}
