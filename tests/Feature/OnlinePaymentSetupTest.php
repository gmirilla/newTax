<?php

namespace Tests\Feature;

use App\Mail\PaymentGatewayChanged;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPaymentGateway;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BookkeepingService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class OnlinePaymentSetupTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sk_test_abcdef123456WXYZ';

    private Tenant $tenant;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->tenant = $this->makeTenant(true);
        $this->admin  = $this->makeUser($this->tenant, 'admin');
    }

    private function makeTenant(bool $allowed): Tenant
    {
        $plan = Plan::create([
            'slug' => 'pay-' . uniqid(), 'name' => 'Pay', 'price_monthly' => 0,
            'is_active' => true, 'limits' => ['online_payments' => $allowed],
        ]);

        $tenant = Tenant::create([
            'name' => 'Pay Co', 'slug' => 'pay-co-' . uniqid(), 'email' => uniqid() . '@test.ng',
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
            'tenant_id' => $tenant->id, 'name' => ucfirst($role), 'email' => $role . uniqid() . '@test.ng',
            'password' => bcrypt('password'), 'role' => $role, 'is_active' => true, 'email_verified_at' => now(),
        ]);
    }

    private function keys(array $extra = []): array
    {
        return array_merge([
            'provider'         => 'paystack',
            'mode'             => 'test',
            'public_key'       => 'pk_test_publicvalue1234',
            'secret_key'       => self::SECRET,
            'current_password' => 'password',
        ], $extra);
    }

    private function saveKeys(array $extra = []): TenantPaymentGateway
    {
        $this->actingAs($this->admin)->post(route('settings.payments.store'), $this->keys($extra))
            ->assertSessionHasNoErrors()->assertRedirect();

        return TenantPaymentGateway::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
    }

    private function paystackAccepts(bool $accepts = true): void
    {
        Http::fake(['*/balance' => $accepts
            ? Http::response(['status' => true, 'data' => []], 200)
            : Http::response(['status' => false, 'message' => 'Invalid key'], 401)]);
    }

    // ── System user ──────────────────────────────────────────────────────────

    public function test_system_user_cannot_sign_in_even_with_a_known_password(): void
    {
        $system = User::systemOnlinePayments();
        DB::table('users')->where('id', $system->id)->update(['password' => bcrypt('password')]);

        $this->assertNull($system->tenant_id);
        $this->assertFalse($system->is_active);
        $this->assertFalse($system->isSuperAdmin());
        $this->assertFalse(Auth::attempt(['email' => $system->email, 'password' => 'password']));
        $this->postJson('/api/v1/auth/token', ['email' => $system->email, 'password' => 'password'])
            ->assertStatus(401);
    }

    public function test_system_user_gets_no_password_reset_and_no_api_token(): void
    {
        Notification::fake();
        $system = User::systemOnlinePayments();

        Password::sendResetLink(['email' => $system->email]);
        Notification::assertNothingSent();

        $this->expectException(\LogicException::class);
        $system->createToken('x');
    }

    public function test_system_user_cannot_be_changed_or_deleted(): void
    {
        $system = User::systemOnlinePayments();

        foreach ([fn () => $system->fresh()->update(['is_active' => true]), fn () => $system->fresh()->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The system user was modified.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertFalse(User::systemOnlinePayments()->is_active);
    }

    public function test_unattended_payment_is_recorded_under_the_system_user_and_balances(): void
    {
        $customer = Customer::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Cust', 'is_company' => true, 'is_active' => true,
        ]);
        $invoice = Invoice::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $customer->id, 'created_by' => $this->admin->id,
            'invoice_number' => 'INV-PAY-1', 'invoice_date' => now(), 'due_date' => now()->addDays(7),
            'status' => 'sent', 'subtotal' => 1000, 'vat_amount' => 0, 'wht_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 1000, 'amount_paid' => 0, 'balance_due' => 1000,
        ]);
        $bank   = Account::where('tenant_id', $this->tenant->id)->where('code', '1002')->firstOrFail();
        $system = User::systemOnlinePayments();

        $this->assertGuest();
        $payment = app(InvoiceService::class)->recordPayment($invoice, [
            'payment_date' => now()->toDateString(), 'amount' => 1000, 'method' => 'online',
            'payment_account_id' => $bank->id,
        ], $system);

        $this->assertSame($system->id, (int) $payment->recorded_by);

        $transactions = Transaction::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->get();
        $this->assertCount(2, $transactions); // revenue + receipt
        foreach ($transactions as $transaction) {
            $this->assertSame($system->id, (int) $transaction->created_by);
            $entries = JournalEntry::withoutGlobalScope('tenant')->where('transaction_id', $transaction->id)->get();
            $this->assertEquals(
                $entries->where('entry_type', 'debit')->sum('amount'),
                $entries->where('entry_type', 'credit')->sum('amount'),
            );
        }

        $log = AuditLog::where('event', 'payment_recorded')->firstOrFail();
        $this->assertEquals($this->tenant->id, $log->tenant_id);
        $this->assertEquals($system->id, $log->user_id);
    }

    // ── Gateway settings ─────────────────────────────────────────────────────

    public function test_admin_saves_keys_which_are_encrypted_and_never_shown_again(): void
    {
        $gateway = $this->saveKeys();

        $raw = DB::table('tenant_payment_gateways')->where('id', $gateway->id)->value('credentials');
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertSame(self::SECRET, $gateway->credentials['secret_key']);
        $this->assertSame('WXYZ', $gateway->secret_last4);
        $this->assertFalse($gateway->is_active);
        $this->assertArrayNotHasKey('credentials', $gateway->toArray());
        $this->assertSame('Online Payment Clearing', $gateway->account->name);

        $this->get(route('settings.payments.index'))->assertOk()
            ->assertSee('WXYZ')->assertDontSee(self::SECRET);

        $logged = AuditLog::all()->toJson();
        $this->assertStringNotContainsString(self::SECRET, $logged);
        $this->assertStringNotContainsString('pk_test_publicvalue1234', $logged);

        Mail::assertSent(PaymentGatewayChanged::class, fn ($mail) => $mail->hasTo($this->admin->email));
    }

    public function test_wrong_password_or_wrong_mode_key_saves_nothing(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('settings.payments.store'), $this->keys(['current_password' => 'nope']))
            ->assertSessionHasErrors('current_password');
        $this->post(route('settings.payments.store'), $this->keys(['mode' => 'live']))
            ->assertSessionHasErrors(['public_key', 'secret_key']);

        $this->assertNull(session()->getOldInput('secret_key'));
        $this->assertSame(0, TenantPaymentGateway::withoutGlobalScope('tenant')->count());
    }

    public function test_activation_requires_a_passing_connection_test(): void
    {
        $gateway = $this->saveKeys();

        $this->post(route('settings.payments.activate', $gateway), ['current_password' => 'password'])
            ->assertSessionHas('error');
        $this->assertFalse($gateway->fresh()->is_active);

        $this->paystackAccepts();
        $this->post(route('settings.payments.test', $gateway))->assertSessionHas('success');
        $this->post(route('settings.payments.activate', $gateway), ['current_password' => 'password'])
            ->assertSessionHas('success');
        $this->assertTrue($gateway->fresh()->is_active);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer ' . self::SECRET));

        // Replacing the keys takes the gateway offline until it is tested again.
        $this->saveKeys(['secret_key' => 'sk_test_replacement9999']);
        $this->assertFalse($gateway->fresh()->is_active);
        $this->assertNull($gateway->fresh()->verified_at);
    }

    public function test_rejected_keys_are_not_marked_as_tested(): void
    {
        $gateway = $this->saveKeys();
        $this->paystackAccepts(false);

        $this->post(route('settings.payments.test', $gateway))->assertSessionHas('error');

        $this->assertNull($gateway->fresh()->verified_at);
    }

    public function test_only_one_gateway_is_active_and_it_can_be_deactivated_and_removed(): void
    {
        $this->paystackAccepts();
        $test = $this->saveKeys();
        $live = $this->saveKeys([
            'mode' => 'live', 'public_key' => 'pk_live_public1234', 'secret_key' => 'sk_live_secret5678',
        ]);

        foreach ([$test, $live] as $gateway) {
            $this->post(route('settings.payments.test', $gateway));
            $this->post(route('settings.payments.activate', $gateway), ['current_password' => 'password']);
        }

        $this->assertFalse($test->fresh()->is_active);
        $this->assertTrue($live->fresh()->is_active);
        $this->assertSame($test->account_id, $live->account_id);

        $this->post(route('settings.payments.deactivate', $live), ['current_password' => 'password']);
        $this->assertFalse($live->fresh()->is_active);

        $this->delete(route('settings.payments.destroy', $live), ['current_password' => 'password']);
        $this->assertNull(TenantPaymentGateway::withoutGlobalScope('tenant')->find($live->id));
    }

    public function test_database_refuses_a_second_active_gateway(): void
    {
        $test = $this->saveKeys();
        $live = $this->saveKeys([
            'mode' => 'live', 'public_key' => 'pk_live_public1234', 'secret_key' => 'sk_live_secret5678',
        ]);
        $test->update(['is_active' => true]);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $live->update(['is_active' => true]);
    }

    public function test_non_admins_cannot_view_or_change_keys(): void
    {
        foreach (['accountant', 'staff'] as $role) {
            $user = $this->makeUser($this->tenant, $role);

            $this->actingAs($user)->get(route('settings.payments.index'))->assertRedirect();
            $this->actingAs($user)->post(route('settings.payments.store'), $this->keys())->assertRedirect();
        }

        $this->assertSame(0, TenantPaymentGateway::withoutGlobalScope('tenant')->count());
    }

    public function test_another_companys_admin_cannot_touch_the_gateway(): void
    {
        $gateway  = $this->saveKeys();
        $outsider = $this->makeUser($this->makeTenant(true), 'admin');

        $this->actingAs($outsider)
            ->delete(route('settings.payments.destroy', $gateway), ['current_password' => 'password'])
            ->assertNotFound();

        $this->assertNotNull(TenantPaymentGateway::withoutGlobalScope('tenant')->find($gateway->id));
    }

    public function test_impersonating_superadmin_can_look_but_not_change(): void
    {
        $gateway = $this->saveKeys();
        $this->withSession(['superadmin_id' => 999]);

        $this->get(route('settings.payments.index'))->assertOk()->assertSee('View only')->assertDontSee('Save keys');
        $this->post(route('settings.payments.store'), $this->keys())->assertForbidden();
        $this->post(route('settings.payments.test', $gateway))->assertForbidden();
        $this->delete(route('settings.payments.destroy', $gateway), ['current_password' => 'password'])->assertForbidden();
    }

    public function test_plan_without_online_payments_is_sent_to_billing(): void
    {
        $admin = $this->makeUser($this->makeTenant(false), 'admin');

        $response = $this->actingAs($admin)->get(route('settings.payments.index'));

        $response->assertRedirect();
        $this->assertStringContainsString('billing', $response->headers->get('Location'));
    }
}
