<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookkeepingService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class CheckInvoiceJournalsCommandTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;
    private Customer $customer;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create([
            'name' => 'Check Co', 'slug' => 'check-co', 'email' => 'c@check.ng', 'tax_category' => 'small',
            'annual_turnover' => 1_000_000, 'currency' => 'NGN', 'is_active' => true,
        ]);
        $this->admin = User::create([
            'tenant_id' => $this->tenant->id, 'name' => 'A', 'email' => 'a@check.ng', 'password' => bcrypt('x'), 'role' => 'admin', 'is_active' => true,
        ]);
        $this->customer = Customer::create(['tenant_id' => $this->tenant->id, 'name' => 'Cust', 'is_active' => true]);
        app(BookkeepingService::class)->provisionDefaultAccounts($this->tenant);
        $this->actingAs($this->admin);
    }

    private function invoice(string $status, array $over = [], ?Tenant $tenant = null): Invoice
    {
        $this->n++;
        $tenant ??= $this->tenant;

        return Invoice::withoutGlobalScope('tenant')->create($over + [
            'tenant_id' => $tenant->id, 'customer_id' => $this->customer->id, 'created_by' => $this->admin->id,
            'invoice_number' => "INV-CHK-{$this->n}", 'invoice_date' => now()->subDays(30), 'due_date' => now()->subDays(5),
            'status' => $status, 'subtotal' => 1000, 'vat_amount' => 0, 'wht_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 1000, 'amount_paid' => 0, 'balance_due' => 1000,
        ]);
    }

    /** A journal for the invoice that credits revenue only (no VAT line). */
    private function journalWithoutVat(Invoice $invoice): void
    {
        $ar  = Account::where('tenant_id', $this->tenant->id)->where('code', '1100')->first();
        $rev = Account::where('tenant_id', $this->tenant->id)->where('code', '4001')->first();
        $tx = app(BookkeepingService::class)->postJournalEntry($this->tenant, [
            'transaction_date' => now()->toDateString(), 'type' => 'sale', 'description' => 'old', 'reference' => $invoice->invoice_number, 'created_by' => $this->admin->id,
        ], [
            ['account_id' => $ar->id, 'entry_type' => 'debit', 'amount' => 1075, 'description' => 'AR'],
            ['account_id' => $rev->id, 'entry_type' => 'credit', 'amount' => 1075, 'description' => 'Revenue'],
        ]);
        $invoice->update(['transaction_id' => $tx->id]);
    }

    public function test_it_is_clean_when_every_issued_invoice_is_journalled(): void
    {
        Bus::fake();
        $svc = app(InvoiceService::class);
        $draft = $svc->create($this->tenant, ['customer_id' => $this->customer->id, 'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(), 'vat_applicable' => true],
            [['description' => 'x', 'quantity' => 1, 'unit_price' => 100000, 'vat_applicable' => true]]);
        $this->post(route('invoices.send', $draft))->assertSessionHas('success');

        $this->artisan('invoices:check-journals')->expectsOutputToContain('All issued customer invoices have')->assertExitCode(0);
    }

    public function test_it_flags_issued_invoices_with_no_journal_but_not_drafts_voids_or_supplier_bills(): void
    {
        $this->invoice('sent', ['invoice_number' => 'INV-MISSING-SENT']);
        $this->invoice('overdue', ['invoice_number' => 'INV-MISSING-OVERDUE']);
        $this->invoice('paid', ['invoice_number' => 'INV-MISSING-PAID']);
        $this->invoice('draft', ['invoice_number' => 'INV-IS-DRAFT']);
        $this->invoice('void', ['invoice_number' => 'INV-IS-VOID']);
        $this->invoice('sent', ['invoice_number' => 'BILL-SUPPLIER', 'customer_id' => null]);

        $this->artisan('invoices:check-journals')
            ->expectsOutputToContain('never journalled (revenue and VAT missing from the ledger): 3')
            ->expectsOutputToContain('INV-MISSING-SENT')
            ->expectsOutputToContain('INV-MISSING-OVERDUE')
            ->expectsOutputToContain('INV-MISSING-PAID')
            ->doesntExpectOutputToContain('INV-IS-DRAFT')
            ->doesntExpectOutputToContain('INV-IS-VOID')
            ->doesntExpectOutputToContain('BILL-SUPPLIER')
            ->assertExitCode(1);
    }

    public function test_it_flags_a_journal_that_has_no_vat_credit(): void
    {
        $noVat = $this->invoice('sent', ['invoice_number' => 'INV-NO-VAT-LINE', 'vat_amount' => 75, 'total_amount' => 1075]);
        $this->journalWithoutVat($noVat);
        $noVatNeeded = $this->invoice('sent', ['invoice_number' => 'INV-ZERO-VAT']);   // vat_amount 0: nothing to credit
        $this->journalWithoutVat($noVatNeeded);

        $this->artisan('invoices:check-journals')
            ->expectsOutputToContain('nothing credited to VAT Payable (2100): 1')
            ->expectsOutputToContain('INV-NO-VAT-LINE')
            ->doesntExpectOutputToContain('INV-ZERO-VAT')
            ->assertExitCode(1);
    }

    public function test_it_flags_a_link_to_a_missing_transaction(): void
    {
        $inv = $this->invoice('sent', ['invoice_number' => 'INV-BROKEN-LINK']);
        \DB::table('invoices')->where('id', $inv->id)->update(['transaction_id' => null]);
        $this->journalWithoutVat($inv);
        $voided = $this->invoice('sent', ['invoice_number' => 'INV-VOIDED-TX']);
        $this->journalWithoutVat($voided);
        \DB::table('transactions')->where('id', $voided->fresh()->transaction_id)->update(['status' => 'voided']);

        $this->artisan('invoices:check-journals')
            ->expectsOutputToContain('missing or unposted transaction: 1')
            ->expectsOutputToContain('INV-VOIDED-TX')
            ->assertExitCode(1);
    }

    public function test_it_is_read_only_and_can_be_limited_to_one_tenant(): void
    {
        $other = Tenant::create([
            'name' => 'Other Co', 'slug' => 'other-co', 'email' => 'o@check.ng', 'tax_category' => 'small',
            'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true,
        ]);
        $mine   = $this->invoice('sent', ['invoice_number' => 'INV-MINE']);
        $theirs = $this->invoice('sent', ['invoice_number' => 'INV-THEIRS'], $other);

        $journalsBefore = JournalEntry::count();

        $this->artisan('invoices:check-journals', ['--tenant' => $this->tenant->id])
            ->expectsOutputToContain('INV-MINE')->doesntExpectOutputToContain('INV-THEIRS')->assertExitCode(1);

        $this->assertSame($journalsBefore, JournalEntry::count());
        $this->assertNull($mine->fresh()->transaction_id);
        $this->assertNull($theirs->fresh()->transaction_id);
        $this->assertSame('sent', $mine->fresh()->status);
    }
}
