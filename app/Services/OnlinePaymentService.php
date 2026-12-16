<?php

namespace App\Services;

use App\Mail\OnlinePaymentNotice;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\Gateways\GatewayRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OnlinePaymentService
{
    private const PAYABLE_STATUSES = ['sent', 'partial', 'overdue'];

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly InvoiceService $invoices,
        private readonly GatewayAccountingService $accounting,
    ) {}

    /**
     * The gateway a customer may pay this invoice with, or null if it cannot be
     * paid online. Test keys are only usable by the company's own admin.
     */
    public function gatewayFor(Invoice $invoice, ?User $viewer = null): ?TenantPaymentGateway
    {
        $tenant = $invoice->tenant;

        if (!$tenant || !$tenant->is_active || !$tenant->planAllows('online_payments')
            || !in_array($invoice->status, self::PAYABLE_STATUSES, true)
            || (float) $invoice->balance_due <= 0
            || ($invoice->currency ?: 'NGN') !== 'NGN') {
            return null;
        }

        $gateway = TenantPaymentGateway::withoutGlobalScope('tenant')
            ->where('tenant_id', $invoice->tenant_id)
            ->where('is_active', true)
            ->first();

        if (!$gateway || !isset($this->registry->all()[$gateway->provider])) {
            return null;
        }

        if ($gateway->mode === TenantPaymentGateway::MODE_TEST && !$this->isOwnAdmin($viewer, $invoice)) {
            return null;
        }

        return $gateway;
    }

    /**
     * Open a checkout for the full balance.
     *
     * @return string|null the provider's payment page, or null if it refused or was unreachable
     */
    public function start(Invoice $invoice, TenantPaymentGateway $gateway, string $email): ?string
    {
        $payment = OnlinePayment::create([
            'tenant_id'   => $invoice->tenant_id,
            'invoice_id'  => $invoice->id,
            'gateway_id'  => $gateway->id,
            'provider'    => $gateway->provider,
            'mode'        => $gateway->mode,
            'reference'   => 'ATX-' . Str::upper(Str::random(20)),
            'amount'      => $invoice->balance_due,
            'currency'    => 'NGN',
            'payer_email' => $email,
            'status'      => OnlinePayment::PENDING,
        ]);

        $url = $this->registry->get($gateway->provider)->initialize($gateway->credentials, [
            'reference'      => $payment->reference,
            'amount_kobo'    => $this->kobo($payment->amount),
            'currency'       => $payment->currency,
            'email'          => $email,
            'callback_url'   => route('invoice.public.pay.callback', $invoice->public_token),
            'invoice_number' => $invoice->invoice_number,
        ]);

        if (!$url) {
            $payment->update(['status' => OnlinePayment::FAILED]);
        }

        return $url;
    }

    /**
     * Ask the provider what really happened and apply it once. Safe to call any
     * number of times, from the webhook, the customer's return and the scheduler.
     * Nothing sent by the browser or the webhook body is trusted for money.
     */
    public function settle(OnlinePayment $payment): OnlinePayment
    {
        if ($payment->isSettled()) {
            return $payment;
        }

        $gateway = TenantPaymentGateway::withoutGlobalScope('tenant')->find($payment->gateway_id);

        if (!$gateway) {
            return $payment; // keys were removed; nothing can be verified
        }

        $result = $this->registry->get($gateway->provider)->verify($gateway->credentials, $payment->reference);

        if (!$result || $result['status'] === 'pending') {
            return $payment;
        }

        $tenant = Tenant::findOrFail($payment->tenant_id);

        [$payment, $changed] = $this->asTenant($tenant, fn () => DB::transaction(
            fn () => $this->apply($payment->id, $gateway, $result)
        ));

        if ($changed && in_array($payment->status, [OnlinePayment::PAID, OnlinePayment::REVIEW], true)) {
            $this->notifyAdmins($payment);
        }

        return $payment;
    }

    /** @return array{0: OnlinePayment, 1: bool} the payment and whether this call changed it */
    private function apply(int $paymentId, TenantPaymentGateway $gateway, array $result): array
    {
        $payment = OnlinePayment::lockForUpdate()->findOrFail($paymentId);

        if ($payment->isSettled()) {
            return [$payment, false];
        }

        if ($result['status'] !== 'success') {
            $payment->update(['status' => OnlinePayment::FAILED]);

            return [$payment, true];
        }

        // Locked so two payments for one invoice cannot both be applied.
        $invoice = Invoice::lockForUpdate()->findOrFail($payment->invoice_id);
        $paidAt  = now();

        $problem = match (true) {
            $result['currency'] !== $payment->currency
                => "The provider reported {$result['currency']}, not {$payment->currency}.",
            $result['amount_kobo'] !== $this->kobo($payment->amount)
                => 'The amount paid (' . number_format($result['amount_kobo'] / 100, 2) . ') differs from the amount requested.',
            default => null,
        };

        if (!$problem && $payment->mode === TenantPaymentGateway::MODE_TEST) {
            $payment->update(['status' => OnlinePayment::TEST_SUCCESSFUL, 'paid_at' => $paidAt]);

            return [$payment, true];
        }

        $problem ??= match (true) {
            in_array($invoice->status, ['void', 'cancelled'], true)
                => "The invoice was {$invoice->status} when the money arrived.",
            $this->kobo($payment->amount) > $this->kobo($invoice->balance_due)
                => 'The invoice had already been paid, fully or partly. The customer may need a refund.',
            default => null,
        };

        if ($problem) {
            $payment->update(['status' => OnlinePayment::REVIEW, 'review_reason' => $problem, 'paid_at' => $paidAt]);

            return [$payment, true];
        }

        $recorded = $this->invoices->recordPayment($invoice, [
            'payment_date'       => $paidAt->toDateString(),
            'amount'             => (float) $payment->amount,
            'method'             => 'online',
            'reference'          => $payment->reference,
            'notes'              => 'Paid online via ' . $this->registry->get($gateway->provider)->label(),
            'payment_account_id' => $gateway->account_id,
        ], User::systemOnlinePayments());

        $payment->update([
            'status'             => OnlinePayment::PAID,
            'invoice_payment_id' => $recorded->id,
            'paid_at'            => $paidAt,
        ]);

        if (($result['fee_kobo'] ?? null) !== null) {
            $this->bookFee($payment, $result['fee_kobo']);
        }

        return [$payment->refresh(), true];
    }

    /** Fill in the fee of a recorded payment that arrived without one. */
    public function fetchFee(OnlinePayment $payment): void
    {
        $gateway = TenantPaymentGateway::withoutGlobalScope('tenant')->find($payment->gateway_id);

        if (!$gateway || $payment->status !== OnlinePayment::PAID || $payment->fee !== null) {
            return;
        }

        $result = $this->registry->get($gateway->provider)->verify($gateway->credentials, $payment->reference);

        if ($result && $result['status'] === 'success' && ($result['fee_kobo'] ?? null) !== null) {
            $this->bookFee($payment, $result['fee_kobo']);
        }
    }

    /** A fee that cannot be booked must not undo the customer's payment; it is retried later. */
    private function bookFee(OnlinePayment $payment, int $feeKobo): void
    {
        try {
            $this->accounting->recordFee($payment, $feeKobo);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Run as the invoice's company, whoever (if anyone) is signed in, so that
     * ledger account lookups resolve to the right books.
     */
    private function asTenant(Tenant $tenant, \Closure $callback): mixed
    {
        $previous = app()->bound('currentTenant') ? app('currentTenant') : null;
        app()->instance('currentTenant', $tenant);

        try {
            return $callback();
        } finally {
            $previous ? app()->instance('currentTenant', $previous) : app()->forgetInstance('currentTenant');
        }
    }

    private function notifyAdmins(OnlinePayment $payment): void
    {
        $invoice = Invoice::withoutGlobalScope('tenant')->find($payment->invoice_id);

        $admins = User::where('tenant_id', $payment->tenant_id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get();

        foreach ($admins as $admin) {
            try {
                Mail::to($admin->email)->send(new OnlinePaymentNotice(
                    $admin->name, $invoice->invoice_number, (float) $payment->amount,
                    $payment->reference, $payment->review_reason, $invoice->id,
                ));
            } catch (\Throwable $e) {
                report($e); // the payment is already recorded
            }
        }
    }

    private function isOwnAdmin(?User $viewer, Invoice $invoice): bool
    {
        return $viewer
            && $viewer->tenant_id == $invoice->tenant_id
            && $viewer->isAdmin()
            && !session()->has('superadmin_id');
    }

    private function kobo(float|string $naira): int
    {
        return (int) round((float) $naira * 100);
    }
}
