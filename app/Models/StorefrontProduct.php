<?php

namespace App\Models;

use App\Models\Concerns\ScreenedForDirectory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorefrontProduct extends Model
{
    use ScreenedForDirectory;

    public const MAX_IMAGES = 4;

    public const DIR_HELD    = 'held';
    public const DIR_HIDDEN  = 'hidden';
    public const DIR_CLEARED = 'cleared';

    protected $fillable = [
        'tenant_id', 'inventory_item_id', 'storefront_category_id',
        'is_published', 'vat_applicable', 'web_description', 'sort_order',
    ];

    protected $casts = [
        'is_published'   => 'boolean',
        'vat_applicable' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if (! $m->exists || $m->isDirty(['web_description'])) {
                $m->screenForDirectory();
            }
        });

        static::addGlobalScope('tenant', function ($query) {
            if (app()->bound('currentTenant')) {
                $query->where('storefront_products.tenant_id', app('currentTenant')->id);
            }
        });
    }

    public function directoryText(): string
    {
        // Read the item without scopes: moderators and commands have no current company.
        $item = InventoryItem::withoutGlobalScopes()->find($this->inventory_item_id);

        return ($item?->name ?? '') . ' ' . ($this->web_description ?: ($item?->description ?? ''));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StorefrontCategory::class, 'storefront_category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(StorefrontProductImage::class)->orderBy('sort_order');
    }

    public function description(): string
    {
        return $this->web_description ?: (string) ($this->item?->description ?? '');
    }
}
