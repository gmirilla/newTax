<?php

namespace Tests\Feature;

use App\Models\{CitRecord, Customer, Employee, MaintenanceAsset, Payroll, PayrollItem, Plan, Quote, Tenant, User, VatReturn, WhtRecord};
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Regression tests for the 2026-12-19 security audit (cross-company access, replay, throttling).
 */
class SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $a;
    private Tenant $b;
    private User $adminA;
    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create(['slug' => 'sec', 'name' => 'S', 'price_monthly' => 0, 'is_active' => true,
            'limits' => ['payroll' => true, 'maintenance' => true, 'api_access' => true]]);

        $this->a = $this->tenant('a', $plan);
        $this->b = $this->tenant('b', $plan);
        $this->adminA = $this->admin($this->a);
        $this->adminB = $this->admin($this->b);
    }

    private function tenant(string $n, Plan $plan): Tenant
    {
        return Tenant::create(['name' => "Co $n", 'slug' => $n . uniqid(), 'email' => uniqid() . '@t.ng', 'tax_category' => 'small',
            'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear()]);
    }

    private function admin(Tenant $t, array $over = []): User
    {
        return User::forceCreate(array_merge(['tenant_id' => $t->id, 'name' => 'Admin', 'email' => uniqid() . '@t.ng', 'password' => bcrypt('Secret-123'),
            'role' => 'admin', 'is_active' => true, 'email_verified_at' => now()], $over));
    }

    /** Each request starts clean in production; tests share one container. */
    private function as(User $u)
    {
        app()->forgetInstance('currentTenant');

        return $this->actingAs($u);
    }

    // ── Payroll ──────────────────────────────────────────────────────────────

    private function payrollOf(Tenant $t, User $by): array
    {
        $emp = Employee::withoutGlobalScopes()->create(['tenant_id' => $t->id, 'employee_id' => 'E' . uniqid(), 'first_name' => 'Secretname', 'last_name' => 'Person',
            'bank_name' => 'VictimBank', 'account_number' => '0123456789', 'hire_date' => '2024-01-01', 'job_title' => 'x', 'basic_salary' => 500000, 'is_active' => true]);
        $p = Payroll::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'pay_year' => 2026, 'pay_month' => 1, 'pay_date' => '2026-01-31', 'status' => 'draft', 'created_by' => $by->id]);
        $item = PayrollItem::forceCreate(['payroll_id' => $p->id, 'employee_id' => $emp->id, 'basic_salary' => 500000, 'gross_pay' => 500000, 'net_pay' => 400000]);

        return [$p, $item];
    }

    public function test_another_company_cannot_read_or_approve_payroll(): void
    {
        [$p, $item] = $this->payrollOf($this->b, $this->adminB);

        foreach ([
            fn () => $this->as($this->adminA)->get(route('payroll.show', $p)),
            fn () => $this->as($this->adminA)->get(route('payroll.payslip', $item)),
            fn () => $this->as($this->adminA)->get(route('payroll.export.pdf', $p)),
            fn () => $this->as($this->adminA)->get(route('payroll.export.excel', $p)),
        ] as $call) {
            $res = $call();
            $this->assertContains($res->status(), [403, 404]);
            $this->assertStringNotContainsString('Secretname', $res->getContent());
            $this->assertStringNotContainsString('0123456789', $res->getContent());
        }

        $this->as($this->adminA)->post(route('payroll.approve', $p));
        $this->assertSame('draft', $p->fresh()->status);
    }

    public function test_a_company_can_still_open_its_own_payroll_and_payslip(): void
    {
        [$p, $item] = $this->payrollOf($this->a, $this->adminA);

        $this->as($this->adminA)->get(route('payroll.show', $p))->assertOk();
        $this->as($this->adminA)->get(route('payroll.payslip', $item))->assertOk()->assertSee('Secretname');
    }

    // ── VAT / WHT / CIT ──────────────────────────────────────────────────────

    private function vat(Tenant $t, string $status = 'pending', int $month = 1): VatReturn
    {
        return VatReturn::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'tax_year' => 2026, 'tax_month' => $month, 'period_start' => '2026-01-01',
            'period_end' => '2026-01-31', 'output_vat' => 1, 'input_vat' => 0, 'net_vat_payable' => 1, 'due_date' => '2026-02-21', 'status' => $status]);
    }

    public function test_another_company_cannot_file_or_amend_a_vat_return(): void
    {
        $v = $this->vat($this->b);
        $this->as($this->adminA)->post(route('tax.vat.filed', $v), ['filing_reference' => 'HACK', 'filed_date' => '2026-02-01']);
        $this->assertSame('pending', $v->fresh()->status);

        $filed = $this->vat($this->b, 'filed', 2);
        $filed->update(['filing_reference' => 'REAL-REF']);
        $this->as($this->adminA)->post(route('tax.vat.amend', $filed), ['reason' => 'x']);
        $this->as($this->adminA)->post(route('tax.vat.paid', $filed), ['paid_date' => '2026-02-01', 'amount_paid' => 1, 'payment_account' => 1]);
        $this->assertSame('filed', $filed->fresh()->status);
        $this->assertSame('REAL-REF', $filed->fresh()->filing_reference);
    }

    public function test_a_company_can_file_its_own_vat_return(): void
    {
        $v = $this->vat($this->a);
        $this->as($this->adminA)->post(route('tax.vat.filed', $v), ['filing_reference' => 'MINE', 'filed_date' => '2026-02-01'])->assertSessionHas('success');
        $this->assertSame('filed', $v->fresh()->status);
    }

    public function test_wht_remit_is_tenant_checked_and_works_for_the_owner(): void
    {
        $mk = fn (Tenant $t) => WhtRecord::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'deduction_date' => '2026-01-10', 'gross_amount' => 100,
            'transaction_type' => 'contracts', 'wht_rate' => 5, 'wht_amount' => 5, 'net_payment' => 95, 'is_company' => true, 'tax_month' => 1, 'tax_year' => 2026, 'filing_status' => 'pending']);
        $theirs = $mk($this->b);
        $mine = $mk($this->a);

        $this->as($this->adminA)->post(route('tax.wht.remit', $theirs));
        $this->assertSame('pending', $theirs->fresh()->filing_status);

        $this->as($this->adminA)->post(route('tax.wht.remit', $mine))->assertSessionHas('success');
        $this->assertSame('remitted', $mine->fresh()->filing_status);
    }

    public function test_cit_filing_works_for_the_owner_and_not_for_another_company(): void
    {
        $mk = fn (Tenant $t) => CitRecord::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'tax_year' => 2025, 'status' => 'pending']);
        $theirs = $mk($this->b);
        $mine = $mk($this->a);
        $payload = ['filing_reference' => 'CIT-1', 'filed_date' => '2026-03-01'];

        $this->as($this->adminA)->post(route('tax.cit.filed', $theirs), $payload);
        $this->assertSame('pending', $theirs->fresh()->status);

        $this->as($this->adminA)->post(route('tax.cit.filed', $mine), $payload)->assertSessionHas('success');
        $this->assertSame('filed', $mine->fresh()->status);
    }

    // ── Quotes ───────────────────────────────────────────────────────────────

    public function test_another_company_cannot_use_a_quote(): void
    {
        $cust = Customer::create(['tenant_id' => $this->b->id, 'name' => 'VictimCust', 'is_active' => true]);
        $q = Quote::withoutGlobalScope('tenant')->forceCreate(['tenant_id' => $this->b->id, 'customer_id' => $cust->id, 'quote_number' => 'Q-1', 'quote_date' => '2026-01-01',
            'expiry_date' => '2026-02-01', 'subtotal' => 100, 'total_amount' => 100, 'status' => 'sent', 'notes' => 'VICTIM-NOTES', 'created_by' => $this->adminB->id]);

        foreach (['quotes.show', 'quotes.edit', 'quotes.pdf'] as $r) {
            $res = $this->as($this->adminA)->get(route($r, $q));
            $this->assertContains($res->status(), [403, 404], $r);
            $this->assertStringNotContainsString('VICTIM-NOTES', $res->getContent());
        }
        $this->as($this->adminA)->post(route('quotes.decline', $q));
        $this->as($this->adminA)->post(route('quotes.accept', $q));
        $this->as($this->adminA)->post(route('quotes.send', $q));
        $this->as($this->adminA)->delete(route('quotes.destroy', $q));

        $fresh = Quote::withoutGlobalScope('tenant')->find($q->id);
        $this->assertNotNull($fresh);
        $this->assertSame('sent', $fresh->status);
    }

    // ── Script injection ─────────────────────────────────────────────────────

    public function test_asset_fields_are_escaped_on_the_asset_page(): void
    {
        $asset = MaintenanceAsset::withoutGlobalScopes()->forceCreate(['tenant_id' => $this->a->id, 'asset_code' => 'A1', 'asset_name' => 'Pump',
            'manufacturer' => '<script>alert(1)</script>', 'model' => '<img src=x onerror=alert(2)>', 'status' => 'active', 'created_by' => $this->adminA->id]);

        $html = $this->as($this->adminA)->get(route('maintenance.assets.show', $asset))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    // ── Seeder ───────────────────────────────────────────────────────────────

    public function test_the_demo_user_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        (new UserSeeder())->run();
    }

    public function test_the_database_seeder_only_adds_plans_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('db:seed', ['--force' => true]);

        $this->assertNull(User::where('email', 'superadmin@accounttaxng.com')->first());
    }

    // ── Billing replay ───────────────────────────────────────────────────────

    public function test_replaying_a_payment_reference_does_not_extend_the_subscription_again(): void
    {
        Mail::fake();
        $plan = Plan::create(['name' => 'Paid', 'slug' => 'paid', 'price_monthly' => 5000, 'price_yearly' => 50000, 'limits' => [], 'is_active' => true, 'is_public' => true]);
        Http::fake(['*/transaction/verify/*' => Http::response(['status' => true, 'data' => [
            'status' => 'success', 'amount' => 500000, 'currency' => 'NGN', 'customer' => ['customer_code' => 'CUS_1'], 'plan_object' => ['subscriptions' => []],
            'metadata' => ['tenant_id' => $this->a->id, 'plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'is_upgrade' => false, 'credit_applied' => 0],
        ]], 200)]);

        $this->as($this->adminA)->get(route('billing.callback', ['reference' => 'NB-REPLAY-1']))->assertSessionHas('success');
        $firstExpiry = $this->a->fresh()->subscription_expires_at;
        $this->assertSame(1, $this->a->subscriptionPayments()->count());

        // Time passes, the user revisits the same link.
        $this->travel(10)->days();
        $res = $this->as($this->adminA)->get(route('billing.callback', ['reference' => 'NB-REPLAY-1']));

        $res->assertSessionHas('success', fn ($m) => str_contains($m, 'already been applied'));
        $this->assertEquals($firstExpiry->toDateTimeString(), $this->a->fresh()->subscription_expires_at->toDateTimeString());
        $this->assertSame(1, $this->a->subscriptionPayments()->count());
    }

    // ── API token ────────────────────────────────────────────────────────────

    public function test_api_sign_in_is_throttled_after_a_few_wrong_passwords(): void
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = $this->postJson('/api/v1/auth/token', ['email' => $this->adminA->email, 'password' => 'wrong' . $i])->status();
        }

        $this->assertSame([401, 401, 401, 401, 401, 429, 429, 429], $codes);
    }

    public function test_api_tokens_are_refused_for_inactive_platform_proxy_and_system_accounts_and_expire(): void
    {
        $ok = $this->postJson('/api/v1/auth/token', ['email' => $this->adminA->email, 'password' => 'Secret-123'])->assertOk();
        $this->assertNotNull(\Laravel\Sanctum\PersonalAccessToken::first()->expires_at);
        $this->assertTrue(\Laravel\Sanctum\PersonalAccessToken::first()->expires_at->gt(now()->addDays(80)));

        foreach ([['is_active' => false], ['is_superadmin' => true], ['is_partner_proxy' => true]] as $flags) {
            $u = $this->admin($this->a, $flags);
            $this->postJson('/api/v1/auth/token', ['email' => $u->email, 'password' => 'Secret-123'])->assertUnauthorized();
        }
    }
}
