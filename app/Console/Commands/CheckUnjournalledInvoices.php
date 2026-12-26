<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only ledger check for customer invoices. Never changes data.
 *
 * Revenue and VAT are journalled when an invoice is sent. This lists the ones where that did not happen:
 *   1. issued (sent/partial/overdue/paid) but no journal at all;
 *   2. journal link points at a missing or non-posted transaction;
 *   3. VAT was charged but the journal has no credit to VAT Payable (2100).
 */
class CheckUnjournalledInvoices extends Command
{
    protected $signature = 'invoices:check-journals {--tenant= : Only this tenant id} {--limit=200 : Rows to list per check}';
    protected $description = 'List issued invoices that are missing their revenue / VAT journal (read-only)';

    private const ISSUED = ['sent', 'partial', 'overdue', 'paid'];

    public function handle(): int
    {
        $base = fn () => Invoice::withoutGlobalScope('tenant')
            ->whereNotNull('customer_id')               // supplier bills are handled elsewhere
            ->whereIn('status', self::ISSUED)
            ->when($this->option('tenant'), fn ($q, $id) => $q->where('tenant_id', (int) $id));

        $none = $base()->whereNull('transaction_id');

        $broken = $base()->whereNotNull('transaction_id')->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('transactions')
                ->whereColumn('transactions.id', 'invoices.transaction_id')
                ->where('transactions.status', 'posted');
        });

        $noVat = $base()->whereNotNull('transaction_id')->where('vat_amount', '>', 0)->whereExists(function ($q) {
            $q->select(DB::raw(1))->from('transactions')
                ->whereColumn('transactions.id', 'invoices.transaction_id')
                ->where('transactions.status', 'posted');
        })->whereNotExists(function ($q) {
            $q->select(DB::raw(1))->from('journal_entries')
                ->join('accounts', 'accounts.id', '=', 'journal_entries.account_id')
                ->whereColumn('journal_entries.transaction_id', 'invoices.transaction_id')
                ->where('journal_entries.entry_type', 'credit')
                ->where('accounts.code', '2100');
        });

        $problems = 0;
        $problems += $this->report('Issued but never journalled (revenue and VAT missing from the ledger)', $none);
        $problems += $this->report('Journal link points at a missing or unposted transaction', $broken);
        $problems += $this->report('VAT charged but nothing credited to VAT Payable (2100)', $noVat);

        if ($problems === 0) {
            $this->info('All issued customer invoices have a revenue and VAT journal.');
        } else {
            $this->warn("{$problems} invoice(s) need attention. Nothing was changed.");
        }

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function report(string $title, $query): int
    {
        $count = (clone $query)->count();
        $this->line('');
        $this->line("<options=bold>{$title}: {$count}</>");

        if ($count === 0) {
            return 0;
        }

        $rows = (clone $query)->orderBy('tenant_id')->orderBy('invoice_date')
            ->limit((int) $this->option('limit'))
            ->get(['id', 'tenant_id', 'invoice_number', 'invoice_date', 'status', 'subtotal', 'vat_amount', 'total_amount', 'amount_paid'])
            ->map(fn ($i) => [
                $i->tenant_id, $i->id, $i->invoice_number, $i->invoice_date?->toDateString(), $i->status,
                number_format((float) $i->vat_amount, 2), number_format((float) $i->total_amount, 2), number_format((float) $i->amount_paid, 2),
            ])->all();

        $this->table(['Tenant', 'ID', 'Invoice', 'Date', 'Status', 'VAT', 'Total', 'Paid'], $rows);

        if ($count > count($rows)) {
            $this->line('... and ' . ($count - count($rows)) . ' more (raise --limit).');
        }

        return $count;
    }
}
