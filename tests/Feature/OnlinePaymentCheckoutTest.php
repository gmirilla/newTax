<?php

namespace Tests\Feature;

use App\Mail\OnlinePaymentNotice;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\JournalEntry;
use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BookkeepingService;
use App\Services\TenantGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OnlinePaymentCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sk_live_checkoutsecret1234';

    private Tenant $tenant;
    private User $admin;
    private Customer $customer;
    private TenantPaymentGateway $gateway;
    private Invoice $invoice;

    /** What the fake provider says when asked about a transaction. */
    private array $providerSays = ['status' => 'success', 'amount' => 100000, 'currency' => 'NGN'];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/transaction/initialize')) {
                return Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc']]);
            }
            if (str_contains($request->url(), '/transaction/verify/')) {
                return Http::response(['status' => true, 'data' => $this->providerSays + [
                    'reference' => basename($request->url()),
                ]]);
            }

            return Http::response(['status' => true]);
        });

        $plan = Plan::create([
            'slug' => 'co-' . uniqid(), 'name' => 'Co', 'price_monthly' => 0,
            'is_active' => true, 'limits' => ['online_payments' => true],
        ]);
        $this->tenant = Tenant::create([
            'name' => 'Shop Co', 'slug' => 'shop-' . uniqid(), 'email' => 'shop@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        app(BookkeepingService::class)->provisionDefaultAccounts($this->tenant);

        $this->admin = User::forceCreate([
            'tenant_id' => $this->tenant->id, 'name' => 'Admin', 'email' => 'owner@test.ng',
            'password' => bcrypt('password'), 'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->customer = Customer::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Buyer', 'email' => 'buyer@test.ng',
            'is_company' => true, 'is_active' => true,
        ]);

        $this->gateway = $this->makeGateway('live', self::SECRET);
        $this->invoice = Invoice::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->customer->id, 'created_by' => $this->admin->id,
            'invoice_number' => 'INV-ON-1', 'invoice_date' => now(), 'due_date' => now()->addDays(7),
            'status' => 'sent', 'subtotal' => 1000, 'vat_amount' => 0, 'wht_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 1000, 'amount_paid' => 0, 'balance_due' => 1000,
        ]);
    }

    private function makeGateway(string $mode, string $secret): TenantPaymentGateway
    {
        $gateway = app(TenantGatewayService::class)->saveKeys($this->tenant, $this->admin, 'paystack', $mode, [
            'public_key' => "pk_{$mode}_public1234", 'secret_key' => $secret,
        ]);
        $gateway->update(['verified_at' => now(), 'is_active' => true]);

        return $gateway;
    }

    private function startPayment(): OnlinePayment
    {
        $this->post(route('invoice.public.pay', $this->invoice->public_token))
            ->assertRedirect('https://checkout.paystack.com/abc');

        return OnlinePayment::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    private function returnFromCheckout(OnlinePayment $payment)
    {
        return $this->get(route('invoice.public.pay.callback', $this->invoice->public_token) . '?reference=' . $payment->reference);
    }

    private function webhook(OnlinePayment $payment, ?string $secret = null)
    {
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $payment->reference]]);

        return $this->call('POST', route('webhooks.tenant-payments', $this->gateway->webhook_token), [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, $secret ?? self::SECRET),
            'CONTENT_TYPE'              => 'application/json',
        ], $body);
    }

    private function freshInvoice(): Invoice
    {
        return Invoice::withoutGlobalScope('tenant')->findOrFail($this->invoice->id);
    }

    private function recordedPayments(): int
    {
        return InvoicePayment::withoutGlobalScope('tenant')->count();
    }

    // ── What the customer sees ───────────────────────────────────────────────

    public function test_customer_sees_pay_button_and_bank_details(): void
    {
        BankAccount::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'name' => 'Main', 'bank_name' => 'Test Bank',
            'account_number' => '0123456789', 'is_default' => true, 'is_active' => true,
            'gl_account_id' => $this->gateway->account_id,
        ]);

        $this->get(route('invoice.public.show', $this->invoice->public_token))
            ->assertOk()->assertSee('Pay &#8358;1,000.00 now', false)->assertSee('0123456789')
            ->assertDontSee(self::SECRET);
    }

    public function test_without_a_gateway_there_is_no_button_and_no_way_to_start(): void
    {
        $this->gateway->update(['is_active' => false]);
        BankAccount::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'name' => 'Main', 'bank_name' => 'Test Bank',
            'account_number' => '9998887776', 'is_active' => true,
            'gl_account_id' => $this->gateway->account_id,
        ]);

        $this->get(route('invoice.public.show', $this->invoice->public_token))
            ->assertOk()->assertDontSee(route('invoice.public.pay', $this->invoice->public_token) . '"', false)->assertSee('9998887776');

        $this->post(route('invoice.public.pay', $this->invoice->public_token))->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::withoutGlobalScope('tenant')->count());
    }

    public function test_drafts_paid_invoices_and_plans_without_the_feature_cannot_be_paid(): void
    {
        foreach (['draft', 'paid'] as $status) {
            $this->invoice->update(['status' => $status]);
            $this->post(route('invoice.public.pay', $this->invoice->public_token))->assertSessionHas('error');
        }

        $this->invoice->update(['status' => 'sent']);
        $this->tenant->plan->update(['limits' => ['online_payments' => false]]);
        $this->post(route('invoice.public.pay', $this->invoice->public_token))->assertSessionHas('error');
    }

    public function test_test_mode_is_only_for_the_companys_admin_and_records_nothing(): void
    {
        $this->gateway->update(['is_active' => false]);
        $this->makeGateway('test', 'sk_test_checkoutsecret1234');

        $this->post(route('invoice.public.pay', $this->invoice->public_token))->assertSessionHas('error');

        $this->actingAs($this->admin);
        $payment = $this->startPayment();
        $this->returnFromCheckout($payment)->assertSessionHas('success');

        $this->assertSame(OnlinePayment::TEST_SUCCESSFUL, $payment->fresh()->status);
        $this->assertSame(0, $this->recordedPayments());
        $this->assertSame('sent', $this->freshInvoice()->status);
    }

    // ── Settlement ───────────────────────────────────────────────────────────

    public function test_verified_payment_marks_invoice_paid_once_with_balanced_books(): void
    {
        $payment = $this->startPayment();
        $this->assertEquals(1000, $payment->amount);

        $this->returnFromCheckout($payment)->assertSessionHas('success', 'Payment received. Thank you.');
        $this->webhook($payment)->assertOk();
        $this->returnFromCheckout($payment)->assertRedirect();

        $this->assertSame(1, $this->recordedPayments());
        $invoice = $this->freshInvoice();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(0, $invoice->balance_due);

        $system  = User::systemOnlinePayments();
        $receipt = Transaction::withoutGlobalScope('tenant')->where('type', 'receipt')->sole();
        $this->assertEquals($system->id, $receipt->created_by);

        $entries = JournalEntry::withoutGlobalScope('tenant')->where('transaction_id', $receipt->id)->get();
        $this->assertEquals($this->gateway->account_id, $entries->firstWhere('entry_type', 'debit')->account_id);
        $this->assertEquals(
            $entries->where('entry_type', 'debit')->sum('amount'),
            $entries->where('entry_type', 'credit')->sum('amount'),
        );

        Mail::assertSent(OnlinePaymentNotice::class, 1);
    }

    public function test_webhook_alone_records_the_payment(): void
    {
        $payment = $this->startPayment();

        $this->webhook($payment)->assertOk();

        $this->assertSame('paid', $this->freshInvoice()->status);
    }

    public function test_forged_webhook_is_rejected(): void
    {
        $payment = $this->startPayment();

        $this->webhook($payment, 'sk_live_wrong')->assertStatus(401);

        $this->assertSame(0, $this->recordedPayments());
    }

    public function test_the_provider_not_the_request_decides_whether_money_arrived(): void
    {
        $payment = $this->startPayment();
        $this->providerSays = ['status' => 'abandoned', 'amount' => 100000, 'currency' => 'NGN'];

        $this->returnFromCheckout($payment);
        $this->webhook($payment)->assertStatus(503);

        $this->assertSame(OnlinePayment::PENDING, $payment->fresh()->status);
        $this->assertSame(0, $this->recordedPayments());
    }

    public function test_underpayment_is_held_for_review_not_recorded(): void
    {
        $payment = $this->startPayment();
        $this->providerSays = ['status' => 'success', 'amount' => 100, 'currency' => 'NGN'];

        $this->returnFromCheckout($payment);

        $this->assertSame(OnlinePayment::REVIEW, $payment->fresh()->status);
        $this->assertSame(0, $this->recordedPayments());
        $this->assertSame('sent', $this->freshInvoice()->status);
    }

    public function test_second_payment_for_the_same_invoice_is_flagged_and_can_be_resolved(): void
    {
        $first  = $this->startPayment();
        $second = $this->startPayment();

        $this->returnFromCheckout($first);
        $this->returnFromCheckout($second);

        $this->assertSame(1, $this->recordedPayments());
        $this->assertSame(OnlinePayment::REVIEW, $second->fresh()->status);
        Mail::assertSent(OnlinePaymentNotice::class, fn ($mail) => $mail->reviewReason !== null);

        $this->actingAs($this->admin);
        $this->get(route('invoices.show', $this->invoice->id))->assertOk()->assertSee('not in your books');
        $this->post(route('settings.online-payments.resolve', $second))->assertSessionHas('success');
        $this->get(route('invoices.show', $this->invoice->id))->assertDontSee('not in your books');
        $this->get(route('settings.payments.index'))->assertOk()->assertSee('Dealt with');
    }

    public function test_scheduled_recheck_picks_up_a_missed_payment(): void
    {
        $payment = $this->startPayment();

        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(OnlinePayment::PAID, $payment->fresh()->status);
    }

    public function test_payment_started_before_deactivation_is_still_recorded(): void
    {
        $payment = $this->startPayment();
        $this->gateway->update(['is_active' => false]);

        $this->webhook($payment)->assertOk();

        $this->assertSame('paid', $this->freshInvoice()->status);
    }

    public function test_live_keys_cannot_be_removed_while_a_payment_is_unconfirmed(): void
    {
        $this->startPayment();

        $this->actingAs($this->admin)
            ->delete(route('settings.payments.destroy', $this->gateway), ['current_password' => 'password'])
            ->assertSessionHas('error');

        $this->assertNotNull(TenantPaymentGateway::withoutGlobalScope('tenant')->find($this->gateway->id));
    }

    public function test_payment_is_booked_to_the_invoices_company_even_if_another_company_is_signed_in(): void
    {
        $payment = $this->startPayment();

        $other = Tenant::create([
            'name' => 'Other', 'slug' => 'other-' . uniqid(), 'email' => 'other@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true,
        ]);
        $outsider = User::forceCreate([
            'tenant_id' => $other->id, 'name' => 'Outsider', 'email' => 'outsider@test.ng',
            'password' => bcrypt('password'), 'role' => 'admin', 'is_active' => true,
        ]);

        $this->actingAs($outsider);
        $this->returnFromCheckout($payment)->assertRedirect();

        $this->assertSame(1, $this->recordedPayments());
        $this->assertSame(
            2,
            Transaction::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->count(),
        );
    }
}
