<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CitService;
use App\Services\ReportService;
use App\Services\VatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The nightly job turns unpaid and part-paid invoices into 'overdue'. They must still count in
 * VAT, CIT and the reports, otherwise VAT already collected on a part-paid invoice vanishes from the return.
 */
class OverdueInvoicesInTaxFiguresTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Customer $customer;
    private User $user;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create([
            'name' => 'Overdue Co', 'slug' => 'overdue-co', 'email' => 'o@o.ng', 'tax_category' => 'medium',
            'annual_turnover' => 50_000_000, 'currency' => 'NGN', 'is_active' => true,
        ]);
        $this->user = User::create(['tenant_id' => $this->tenant->id, 'name' => 'A', 'email' => 'a@o.ng', 'password' => bcrypt('x'), 'role' => 'admin', 'is_active' => true]);
        $this->customer = Customer::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'C', 'is_active' => true]);
    }

    /** 100,000 + 7,500 VAT = 107,500 total, dated 15 March of the given year. */
    private function invoice(string $status, float $paid, int $year = 2026): Invoice
    {
        $this->n++;

        return Invoice::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->customer->id, 'created_by' => $this->user->id,
            'invoice_number' => "INV-OD-{$this->n}", 'invoice_date' => "{$year}-03-15", 'due_date' => "{$year}-04-15",
            'status' => $status, 'vat_applicable' => true, 'subtotal' => 100000, 'vat_amount' => 7500, 'wht_amount' => 0,
            'discount_amount' => 0, 'total_amount' => 107500, 'amount_paid' => $paid, 'balance_due' => 107500 - $paid,
        ]);
    }

    public function test_the_revenue_statuses_include_overdue(): void
    {
        foreach (['sent', 'partial', 'overdue', 'paid'] as $status) {
            $this->assertContains($status, Invoice::REVENUE_STATUSES);
        }
        $this->assertNotContains('draft', Invoice::REVENUE_STATUSES);
        $this->assertNotContains('void', Invoice::REVENUE_STATUSES);
        $this->assertNotContains('cancelled', Invoice::REVENUE_STATUSES);
    }

    public function test_vat_already_collected_on_a_part_paid_overdue_invoice_stays_in_the_return(): void
    {
        $this->invoice('overdue', 53750);   // half paid: half of the 7,500 VAT was collected

        $return = app(VatService::class)->computeMonthlyReturn($this->tenant, 2026, 3);

        $this->assertEqualsWithDelta(3750.00, $return['output_vat'], 0.001);
    }

    public function test_overdue_and_partial_contribute_the_same_vat_for_the_same_payment(): void
    {
        $this->invoice('partial', 53750);
        $partial = app(VatService::class)->computeMonthlyReturn($this->tenant, 2026, 3)['output_vat'];

        Invoice::withoutGlobalScope('tenant')->update(['status' => 'overdue']);
        $overdue = app(VatService::class)->computeMonthlyReturn($this->tenant, 2026, 3)['output_vat'];

        $this->assertSame($partial, $overdue);
    }

    public function test_unpaid_overdue_invoice_adds_no_vat_but_drafts_and_voids_never_count(): void
    {
        $this->invoice('overdue', 0);
        $this->invoice('draft', 107500);
        $this->invoice('void', 107500);

        $this->assertSame(0.0, app(VatService::class)->computeMonthlyReturn($this->tenant, 2026, 3)['output_vat']);
    }

    public function test_fully_paid_invoice_still_counts_in_full(): void
    {
        $this->invoice('paid', 107500);
        $this->invoice('overdue', 107500);   // fully paid but not yet flipped: still counts in full

        $this->assertEqualsWithDelta(15000.00, app(VatService::class)->computeMonthlyReturn($this->tenant, 2026, 3)['output_vat'], 0.001);
    }

    public function test_cit_turnover_includes_overdue_invoices(): void
    {
        $this->invoice('paid', 107500);
        $this->invoice('overdue', 0);
        $this->invoice('draft', 0);

        $cit = app(CitService::class)->compute($this->tenant, 2026);

        $this->assertEqualsWithDelta(200000.00, $cit['annual_turnover'], 0.001);
    }

    public function test_vat_report_and_dashboard_include_overdue_invoices(): void
    {
        $this->invoice('overdue', 107500);

        $report = app(ReportService::class)->getVatReport($this->tenant, 2026, 3);
        $this->assertCount(1, $report['output_vat']['items']);
        $this->assertEqualsWithDelta(7500.00, $report['output_vat']['total'], 0.001);

        $dash = app(ReportService::class)->getComplianceDashboard($this->tenant, 2026);
        $this->assertEqualsWithDelta(100000.00, $dash['invoices']['total_revenue'], 0.001);
        $this->assertEqualsWithDelta(7500.00, $dash['vat']['output_total'], 0.001);
    }
}
