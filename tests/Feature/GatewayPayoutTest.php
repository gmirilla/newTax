<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Customer;
use App\Models\GatewayPayout;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BookkeepingService;
use App\Services\OnlinePaymentService;
use App\Services\TenantGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GatewayPayoutTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;
    private TenantPaymentGateway $gateway;
    private Account $bank;

    /** The fee the fake provider reports, in kobo. Null means it reports none. */
    private ?int $providerFee = 1600_00;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(fn ($request) => Http::response(['status' => true, 'data' => [
            'reference' => basename($request->url()), 'status' => 'success',
            'amount' => 100_000_00, 'currency' => 'NGN', 'fees' => $this->providerFee,
        ]]));

        $this->tenant  = $this->makeTenant(true);
        $this->admin   = $this->makeUser($this->tenant, 'admin');
        $this->gateway = app(TenantGatewayService::class)->saveKeys($this->tenant, $this->admin, 'paystack', 'live', [
            'public_key' => 'pk_live_public1234', 'secret_key' => 'sk_live_payoutsecret1234',
        ]);
        $this->gateway->update(['verified_at' => now(), 'is_active' => true]);
        $this->bank = Account::withoutGlobalScope('tenant')
            ->where('tenant_id', $this->tenant->id)->where('code', '1002')->firstOrFail();
    }

    private function makeTenant(bool $allowed): Tenant
    {
        $plan = Plan::create([
            'slug' => 'co-' . uniqid(), 'name' => 'Co', 'price_monthly' => 0,
            'is_active' => true, 'limits' => ['online_payments' => $allowed],
        ]);
        $tenant = Tenant::create([
            'name' => 'Shop Co', 'slug' => 'shop-' . uniqid(), 'email' => uniqid() . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        app(BookkeepingService::class)->provisionDefaultAccounts($tenant);

        return $tenant;
    }

    private function makeUser(Tenant $tenant, string $role): User
    {
        return User::forceCreate([
            'tenant_id' => $tenant->id, 'name' => ucfirst($role), 'email' => uniqid() . '@test.ng',
            'password' => bcrypt('password'), 'role' => $role, 'is_active' => true, 'email_verified_at' => now(),
        ]);
    }

    private function pendingPayment(): OnlinePayment
    {
        $customer = Customer::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Buyer', 'email' => 'buyer@test.ng',
            'is_company' => true, 'is_active' => true,
        ]);
        $invoice = Invoice::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $customer->id, 'created_by' => $this->admin->id,
            'invoice_number' => 'INV-' . uniqid(), 'invoice_date' => now(), 'due_date' => now()->addDays(7),
            'status' => 'sent', 'subtotal' => 100000, 'vat_amount' => 0, 'wht_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 100000, 'amount_paid' => 0, 'balance_due' => 100000,
        ]);

        return OnlinePayment::create([
            'tenant_id' => $this->tenant->id, 'invoice_id' => $invoice->id, 'gateway_id' => $this->gateway->id,
            'provider' => 'paystack', 'mode' => 'live', 'reference' => 'ATX-' . uniqid(),
            'amount' => 100000, 'currency' => 'NGN', 'payer_email' => 'buyer@test.ng', 'status' => 'pending',
        ]);
    }

    private function paidPayment(): OnlinePayment
    {
        return app(OnlinePaymentService::class)->settle($this->pendingPayment());
    }

    private function fresh(OnlinePayment $payment): OnlinePayment
    {
        return OnlinePayment::withoutGlobalScope('tenant')->findOrFail($payment->id);
    }

    private function balance(int $accountId): float
    {
        $sum = fn (string $type) => (float) JournalEntry::withoutGlobalScope('tenant')
            ->where('account_id', $accountId)->where('entry_type', $type)->sum('amount');

        return round($sum('debit') - $sum('credit'), 2);
    }

    private function assertLedgerBalances(): void
    {
        foreach (Transaction::withoutGlobalScope('tenant')->get() as $transaction) {
            $lines = JournalEntry::withoutGlobalScope('tenant')->where('transaction_id', $transaction->id)->get();
            $this->assertNotEmpty($lines);
            $this->assertEquals(
                round($lines->where('entry_type', 'debit')->sum('amount'), 2),
                round($lines->where('entry_type', 'credit')->sum('amount'), 2),
            );
        }
    }

    private function record(array $payments, float $amount, ?User $as = null, array $extra = [])
    {
        return $this->actingAs($as ?? $this->admin)->from(route('payouts.index'))->post(route('payouts.store'), $extra + [
            'payments' => array_map(fn ($p) => $p->id, $payments), 'bank_account_id' => $this->bank->id,
            'payout_date' => now()->toDateString(), 'amount' => number_format($amount, 2, '.', ''),
        ]);
    }

    // ── Fees ─────────────────────────────────────────────────────────────────

    public function test_settling_books_the_fee_once(): void
    {
        $payment = $this->paidPayment();
        app(OnlinePaymentService::class)->settle($this->fresh($payment));
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals(1600, (float) $payment->fee);
        $this->assertNotNull($payment->fee_transaction_id);
        $this->assertEquals(98400, $this->balance($this->gateway->account_id));

        $fees = Account::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)
            ->where('name', 'Payment Processing Fees')->get();
        $this->assertCount(1, $fees);
        $this->assertEquals('expense', $fees->first()->type);
        $this->assertEquals(1600, $this->balance($fees->first()->id));
        $this->assertLedgerBalances();
    }

    public function test_a_missing_fee_does_not_block_the_payment_and_is_filled_in_later(): void
    {
        $this->providerFee = null;
        $payment = $this->paidPayment();

        $this->assertSame('paid', $payment->status);
        $this->assertNull($payment->fee);

        $this->providerFee = 1600_00;
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertEquals(1600, (float) $this->fresh($payment)->fee);
        $this->assertEquals(98400, $this->balance($this->gateway->account_id));
    }

    // ── Payouts ──────────────────────────────────────────────────────────────

    public function test_admin_records_a_payout_that_clears_the_holding_account(): void
    {
        $payments = [$this->paidPayment(), $this->paidPayment()];

        $this->record($payments, 196800)->assertSessionHas('success');

        $payout = GatewayPayout::firstOrFail();
        $this->assertEquals([200000, 3200, 196800], [(float) $payout->gross, (float) $payout->fees, (float) $payout->net]);
        $this->assertSame($payout->id, $this->fresh($payments[0])->payout_id);
        $this->assertEquals(196800, $this->balance($this->bank->id));
        $this->assertEquals(0, $this->balance($this->gateway->account_id));
        $this->assertLedgerBalances();
        $this->actingAs($this->admin)->get(route('payouts.index'))->assertOk()->assertSee('196,800.00');
    }

    public function test_accountant_may_record_but_staff_may_not(): void
    {
        $payment = $this->paidPayment();

        $this->record([$payment], 98400, $this->makeUser($this->tenant, 'staff'));
        $this->assertSame(0, GatewayPayout::count());

        $accountant = $this->makeUser($this->tenant, 'accountant');
        $this->actingAs($accountant)->get(route('payouts.index'))->assertOk()->assertSee('Record payout');
        $this->record([$payment], 98400, $accountant)->assertSessionHas('success');
        $this->assertSame(1, GatewayPayout::count());
    }

    public function test_amount_must_match_and_a_payment_is_paid_out_only_once(): void
    {
        $payment = $this->paidPayment();

        $this->record([$payment], 100000)->assertSessionHas('error');
        $this->assertSame(0, GatewayPayout::count());

        $this->record([$payment], 98400)->assertSessionHas('success');
        $this->record([$payment], 98400)->assertSessionHas('error');
        $this->assertSame(1, GatewayPayout::count());
    }

    public function test_another_companys_payment_or_bank_account_is_refused(): void
    {
        $payment = $this->paidPayment();
        $other   = $this->makeTenant(true);
        $intruder = $this->makeUser($other, 'admin');
        $theirBank = Account::withoutGlobalScope('tenant')->where('tenant_id', $other->id)->where('code', '1002')->firstOrFail();

        $this->record([$payment], 98400, $intruder, ['bank_account_id' => $theirBank->id])->assertSessionHas('error');
        $this->record([$payment], 98400, null, ['bank_account_id' => $theirBank->id])->assertSessionHas('error');

        $this->assertSame(0, GatewayPayout::withoutGlobalScope('tenant')->count());
        $this->assertNull($this->fresh($payment)->payout_id);
    }

    public function test_undo_reverses_the_entry_and_frees_the_payment(): void
    {
        $payment = $this->paidPayment();
        $this->record([$payment], 98400);
        $payout = GatewayPayout::firstOrFail();

        $intruder = $this->makeUser($this->makeTenant(true), 'admin');
        $this->actingAs($intruder)->delete(route('payouts.destroy', $payout->id))->assertNotFound();
        app()->forgetInstance('currentTenant'); // each real request starts without one

        $this->actingAs($this->admin)->delete(route('payouts.destroy', $payout))->assertSessionHas('success');
        $this->actingAs($this->admin)->delete(route('payouts.destroy', $payout))->assertSessionHas('error');

        $this->assertTrue($payout->fresh()->isVoided());
        $this->assertNull($this->fresh($payment)->payout_id);
        $this->assertEquals(0, $this->balance($this->bank->id));
        $this->assertEquals(98400, $this->balance($this->gateway->account_id));
        $this->assertLedgerBalances();
    }

    public function test_plan_without_online_payments_is_sent_to_billing(): void
    {
        $admin = $this->makeUser($this->makeTenant(false), 'admin');

        $this->actingAs($admin)->get(route('payouts.index'))->assertRedirect(route('billing'));
    }

    public function test_a_downgraded_company_can_still_record_money_already_collected(): void
    {
        $this->paidPayment();
        $this->tenant->plan->update(['limits' => ['online_payments' => false]]);

        $this->actingAs($this->admin->fresh())->get(route('payouts.index'))->assertOk();
    }

    public function test_impersonating_support_cannot_record_a_payout(): void
    {
        $payment = $this->paidPayment();

        $this->withSession(['superadmin_id' => 999]);
        $this->record([$payment], 98400)->assertForbidden();
        $this->assertSame(0, GatewayPayout::count());
    }
}
