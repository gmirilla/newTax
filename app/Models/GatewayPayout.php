<?php

namespace App\Models;

use App\Models\Scopes\CurrentTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A transfer from a gateway to the company's bank, covering one or more online payments. */
class GatewayPayout extends Model
{
    protected $fillable = [
        'tenant_id', 'bank_account_id', 'payout_date', 'gross', 'fees', 'net', 'note',
        'transaction_id', 'reversal_transaction_id', 'created_by', 'voided_by', 'voided_at',
    ];

    protected function casts(): array
    {
        return [
            'tenant_id'   => 'integer',
            'payout_date' => 'date',
            'gross'       => 'decimal:2',
            'fees'        => 'decimal:2',
            'net'         => 'decimal:2',
            'voided_at'   => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', new CurrentTenantScope());
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bank_account_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OnlinePayment::class, 'payout_id');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
