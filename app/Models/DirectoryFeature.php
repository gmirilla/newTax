<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A period during which a shop is shown as sponsored in the directory. */
class DirectoryFeature extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const GRANTED = 'granted';
    public const MISMATCH = 'mismatch';

    protected $fillable = ['storefront_id', 'reference', 'amount', 'days', 'status', 'paid_at', 'starts_at', 'ends_at', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** Paid or given, and not over yet (it may still be waiting to start). */
    public function scopeCurrent(Builder $q): void
    {
        $q->whereIn('status', [self::PAID, self::GRANTED])->where('ends_at', '>', now());
    }

    public function scopeRunning(Builder $q): void
    {
        $q->current()->where('starts_at', '<=', now());
    }
}
