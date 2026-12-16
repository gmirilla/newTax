<?php

namespace App\Models;

use App\Models\Scopes\CurrentTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A company's own payment gateway keys, used to collect money from its customers. */
class TenantPaymentGateway extends Model
{
    public const MODE_TEST = 'test';
    public const MODE_LIVE = 'live';

    protected $fillable = [
        'tenant_id', 'provider', 'mode', 'credentials', 'secret_last4', 'account_id',
        'is_active', 'verified_at', 'webhook_token', 'updated_by_user_id',
    ];

    protected $hidden = ['credentials', 'webhook_token'];

    protected function casts(): array
    {
        return [
            'tenant_id'   => 'integer',
            'credentials' => 'encrypted:array',
            'is_active'   => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', new CurrentTenantScope());
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
