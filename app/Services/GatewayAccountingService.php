<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\GatewayPayout;
use App\Models\OnlinePayment;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The ledger side of money a gateway collects. A customer's payment sits in the
 * clearing account until the fee is taken out of it and the rest is paid to the bank.
 */
class GatewayAccountingService
{
    private const FEE_ACCOUNT_NAME = 'Payment Processing Fees';

    public function __construct(
        private readonly BookkeepingService $bookkeeping,
        private readonly TenantGatewayService $gateways,
    ) {}

    /**
     * Book the provider's charge on a recorded payment. Does nothing if it is
     * already booked, so it is safe to call again.
     *
     *   DR  Payment Processing Fees
     *   CR  Online Payment Clearing
     */
    public function recordFee(OnlinePayment $payment, int $feeKobo): void
    {
        DB::transaction(function () use ($payment, $feeKobo) {
            $locked = OnlinePayment::withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status !== OnlinePayment::PAID || $locked->fee !== null
                || $feeKobo < 0 || $feeKobo > (int) round((float) $locked->amount * 100)) {
                return;
            }

            $fee         = $feeKobo / 100;
            $transaction = null;

            if ($feeKobo > 0) {
                $tenant      = Tenant::findOrFail($locked->tenant_id);
                $description = "Gateway fee: {$locked->reference}";

                $transaction = $this->bookkeeping->postJournalEntry($tenant, [
                    'transaction_date' => ($locked->paid_at ?? now())->toDateString(),
                    'type'             => 'journal',
                    'description'      => $description,
                    'reference'        => 'FEE-' . $locked->reference,
                    'created_by'       => User::systemOnlinePayments()->id,
                ], [
                    ['account_id' => $this->feeAccount($tenant)->id, 'entry_type' => 'debit', 'amount' => $fee, 'description' => $description],
                    ['account_id' => $this->clearingAccountId($tenant, $locked), 'entry_type' => 'credit', 'amount' => $fee, 'description' => $description],
                ]);
            }

            $locked->forceFill(['fee' => $fee, 'fee_transaction_id' => $transaction?->id])->save();
        });
    }

    /** Recorded live payments the company has not yet seen arrive in its bank. */
    public function awaitingPayout(Tenant $tenant): Builder
    {
        return OnlinePayment::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('mode', TenantPaymentGateway::MODE_LIVE)
            ->where('status', OnlinePayment::PAID)
            ->whereNull('payout_id');
    }

    /**
     * Record a transfer to the bank.
     *
     *   DR  Bank                       net
     *   CR  Online Payment Clearing    net
     *
     * @param int[]  $paymentIds
     * @param string $received   the amount on the bank statement, which must equal the net
     *
     * @throws \DomainException if the selection cannot be paid out
     */
    public function recordPayout(
        Tenant $tenant,
        User $actor,
        array $paymentIds,
        int $bankAccountId,
        string $date,
        string $received,
        ?string $note = null,
    ): GatewayPayout {
        $payout = DB::transaction(function () use ($tenant, $actor, $paymentIds, $bankAccountId, $date, $received, $note) {
            $ids = array_unique(array_map('intval', $paymentIds));

            // Locked so one payment cannot go into two payouts.
            $payments = $this->awaitingPayout($tenant)->whereIn('id', $ids)->lockForUpdate()->get();

            if (!$ids || $payments->count() !== count($ids)) {
                throw new \DomainException('Some of those payments can no longer be paid out. Refresh the page and try again.');
            }

            if ($payments->contains(fn ($p) => $p->fee === null)) {
                throw new \DomainException('The fee for one of those payments is not known yet. Try again in a few minutes.');
            }

            $bank = $this->bankAccounts($tenant)->firstWhere('id', $bankAccountId);

            if (!$bank) {
                throw new \DomainException('Choose one of your bank accounts.');
            }

            $kobo  = fn ($naira) => (int) round((float) $naira * 100);
            $gross = $payments->sum(fn ($p) => $kobo($p->amount));
            $fees  = $payments->sum(fn ($p) => $kobo($p->fee));
            $net   = $gross - $fees;

            if ($net <= 0 || $kobo($received) !== $net) {
                throw new \DomainException('The amount received does not match the payments ticked, which come to ₦' . number_format($net / 100, 2) . ' after fees.');
            }

            $description = 'Online payment payout (' . $payments->count() . ' payment' . ($payments->count() === 1 ? '' : 's') . ')';

            $entries = [['account_id' => $bank->id, 'entry_type' => 'debit', 'amount' => $net / 100, 'description' => $description]];

            foreach ($payments->groupBy(fn ($p) => $this->clearingAccountId($tenant, $p)) as $accountId => $group) {
                $entries[] = [
                    'account_id'  => $accountId,
                    'entry_type'  => 'credit',
                    'amount'      => $group->sum(fn ($p) => $kobo($p->amount) - $kobo($p->fee)) / 100,
                    'description' => $description,
                ];
            }

            $transaction = $this->bookkeeping->postJournalEntry($tenant, [
                'transaction_date' => $date,
                'type'             => 'journal',
                'description'      => $description,
                'notes'            => $note,
                'created_by'       => $actor->id,
            ], $entries);

            $payout = GatewayPayout::create([
                'tenant_id'       => $tenant->id,
                'bank_account_id' => $bank->id,
                'payout_date'     => $date,
                'gross'           => $gross / 100,
                'fees'            => $fees / 100,
                'net'             => $net / 100,
                'note'            => $note,
                'transaction_id'  => $transaction->id,
                'created_by'      => $actor->id,
            ]);

            OnlinePayment::withoutGlobalScope('tenant')
                ->whereIn('id', $payments->pluck('id'))
                ->update(['payout_id' => $payout->id]);

            return $payout;
        });

        AuditLog::record('gateway_payout_recorded', $payout, [], ['net' => $payout->net], 'payments');

        return $payout;
    }

    /**
     * Undo a payout recorded by mistake: post the opposite entry and free its payments.
     *
     * @throws \DomainException
     */
    public function voidPayout(GatewayPayout $payout, User $actor): void
    {
        DB::transaction(function () use ($payout, $actor) {
            $locked = GatewayPayout::withoutGlobalScope('tenant')->lockForUpdate()->findOrFail($payout->id);

            if ($locked->isVoided()) {
                throw new \DomainException('That payout has already been undone.');
            }

            $tenant   = Tenant::findOrFail($locked->tenant_id);
            $original = \App\Models\Transaction::withoutGlobalScope('tenant')
                ->with('journalEntries')
                ->findOrFail($locked->transaction_id);

            $reversal = $this->bookkeeping->postJournalEntry($tenant, [
                'transaction_date' => $locked->payout_date->toDateString(),
                'type'             => 'reversal',
                'description'      => "Undo: {$original->description}",
                'created_by'       => $actor->id,
            ], $original->journalEntries->map(fn ($entry) => [
                'account_id'  => $entry->account_id,
                'entry_type'  => $entry->entry_type === 'debit' ? 'credit' : 'debit',
                'amount'      => (float) $entry->amount,
                'description' => "Undo: {$entry->description}",
            ])->all());

            OnlinePayment::withoutGlobalScope('tenant')
                ->where('payout_id', $locked->id)
                ->update(['payout_id' => null]);

            $locked->update([
                'voided_at'               => now(),
                'voided_by'               => $actor->id,
                'reversal_transaction_id' => $reversal->id,
            ]);
        });

        AuditLog::record('gateway_payout_voided', $payout, [], ['net' => $payout->net], 'payments');
    }

    /** Ledger accounts a payout may be received into. */
    public function bankAccounts(Tenant $tenant)
    {
        return Account::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('type', 'asset')
            ->where('sub_type', 'bank')
            ->orderBy('code')
            ->get();
    }

    private function clearingAccountId(Tenant $tenant, OnlinePayment $payment): int
    {
        $gateway = $payment->gateway_id
            ? TenantPaymentGateway::withoutGlobalScope('tenant')->find($payment->gateway_id)
            : null;

        return (int) ($gateway?->account_id ?? $this->gateways->clearingAccount($tenant)->id);
    }

    private function feeAccount(Tenant $tenant): Account
    {
        $accounts = fn () => Account::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

        if ($existing = $accounts()->where('name', self::FEE_ACCOUNT_NAME)->where('type', 'expense')->first()) {
            return $existing;
        }

        $taken = $accounts()->pluck('code')->all();
        $code  = 5600;
        while (in_array((string) $code, $taken, true)) {
            $code++;
        }

        return Account::create([
            'tenant_id' => $tenant->id,
            'code'      => (string) $code,
            'name'      => self::FEE_ACCOUNT_NAME,
            'type'      => 'expense',
            'sub_type'  => 'other_expense',
            'is_system' => true,
        ]);
    }
}
