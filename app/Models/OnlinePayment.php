<?php

namespace App\Models;

use App\Models\Scopes\CurrentTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt by a customer to pay an invoice through a company's gateway. */
class OnlinePayment extends Model
{
    public const PENDING = 'pending';
    public const PAID    = 'paid';
    public const FAILED  = 'failed';
    /** Money was taken but could not be applied to the invoice. A person must sort it out. */
    public const REVIEW  = 'review';
    public const TEST_SUCCESSFUL = 'test_successful';

    /** Statuses that are never changed by a later notification from the provider. */
    public const SETTLED = [self::PAID, self::REVIEW, self::TEST_SUCCESSFUL];

    protected $fillable = [
        'tenant_id', 'invoice_id', 'gateway_id', 'provider', 'mode', 'reference', 'amount',
        'currency', 'payer_email', 'status', 'review_reason', 'invoice_payment_id',
        'paid_at', 'resolved_at', 'resolved_by_user_id', 'fee', 'fee_transaction_id', 'payout_id',
    ];

    protected function casts(): array
    {
        return [
            'tenant_id'   => 'integer',
            'amount'      => 'decimal:2',
            'fee'         => 'decimal:2',
            'paid_at'     => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', new CurrentTenantScope());
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(TenantPaymentGateway::class, 'gateway_id');
    }

    public function isSettled(): bool
    {
        return in_array($this->status, self::SETTLED, true);
    }
}
