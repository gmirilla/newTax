<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Storefront extends Model
{
    protected $fillable = [
        'tenant_id', 'is_enabled', 'vat_applicable', 'whatsapp_number', 'banner_image', 'description',
        'pickup_enabled', 'delivery_enabled', 'pickup_address', 'delivery_states',
        'directory_opt_in', 'directory_status', 'directory_name', 'directory_tagline', 'directory_category',
        'directory_keywords', 'directory_city', 'directory_state', 'directory_show_whatsapp', 'directory_show_phone',
        'directory_show_address', 'directory_review_note', 'directory_submitted_at', 'directory_approved_at',
        'directory_terms_accepted_at', 'directory_reviewed_by', 'directory_show_items', 'directory_items_from', 'banner_thumb',
        'directory_listed_since', 'directory_show_orders', 'directory_show_reviews', 'directory_auto_approved_at', 'directory_rank',
    ];

    protected $casts = [
        'is_enabled'       => 'boolean',
        'vat_applicable'   => 'boolean',
        'pickup_enabled'   => 'boolean',
        'delivery_enabled' => 'boolean',
        'delivery_states'  => 'array',
        'directory_opt_in' => 'boolean',
        'directory_show_whatsapp' => 'boolean',
        'directory_show_phone'    => 'boolean',
        'directory_show_address'  => 'boolean',
        'directory_show_items'    => 'boolean',
        'directory_items_from'    => 'datetime',
        'directory_show_orders'   => 'boolean',
        'directory_show_reviews'  => 'boolean',
        'directory_auto_approved_at' => 'datetime',
        'directory_listed_since'  => 'datetime',
        'directory_submitted_at'  => 'datetime',
        'directory_approved_at'   => 'datetime',
        'directory_terms_accepted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function ($query) {
            if (app()->bound('currentTenant')) {
                $query->where('storefronts.tenant_id', app('currentTenant')->id);
            }
        });
    }

    public const DIR_NONE      = 'none';
    public const DIR_PENDING   = 'pending';
    public const DIR_APPROVED  = 'approved';
    public const DIR_REJECTED  = 'rejected';
    public const DIR_SUSPENDED = 'suspended';

    public function directoryLive(): bool
    {
        return $this->directory_opt_in && $this->directory_status === self::DIR_APPROVED;
    }

    public function directoryCategoryLabel(): ?string
    {
        return config('directory.categories.' . $this->directory_category);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** WhatsApp deep link pre-filled with an order summary. */
    public function whatsappLink(string $text): ?string
    {
        if (!$this->whatsapp_number) {
            return null;
        }

        $number = preg_replace('/\D+/', '', $this->whatsapp_number);

        return "https://wa.me/{$number}?text=" . rawurlencode($text);
    }

    public function offersPickupAndDelivery(): bool
    {
        return $this->pickup_enabled && $this->delivery_enabled;
    }

    /** Display lines for the public "where we deliver / pick up" notice. */
    public function deliveryNoticeLines(): array
    {
        $lines = [];

        if ($this->delivery_enabled && !empty($this->delivery_states)) {
            $lines[] = 'Delivery to: ' . implode(', ', $this->delivery_states);
        }

        if ($this->pickup_enabled && $this->pickup_address) {
            $lines[] = 'Pickup available at: ' . $this->pickup_address;
        }

        return $lines;
    }
}
