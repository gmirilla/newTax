<?php

namespace Tests\Feature;

use App\Models\{AuditLog, Customer, Expense, FirmClientLink, Invoice, InvoiceItem, Plan, Tenant, User, UserInvite};
use App\Services\FirmClientLinkService;
use App\Support\SafeValueBinder;
use App\Support\SensitiveData;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** Regression tests for the Medium and Low findings of the 2026-12-19 security audit. */
class SecurityMediumFixesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $a;
    private Tenant $b;
    private User $adminA;
    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::create(['slug' => 'sec2', 'name' => 'S', 'price_monthly' => 0, 'is_active' => true,
            'limits' => ['maintenance' => true, 'api_access' => true, 'storefront' => true, 'users' => 20]]);
        $this->a = $this->tenant('a', $plan);
        $this->b = $this->tenant('b', $plan);
        $this->adminA = $this->user($this->a);
        $this->adminB = $this->user($this->b);
    }

    private function tenant(string $n, Plan $plan): Tenant
    {
        return Tenant::create(['name' => "Co $n", 'slug' => $n . uniqid(), 'email' => uniqid() . '@t.ng', 'tax_category' => 'small',
            'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear()]);
    }

    private function user(Tenant $t, array $over = []): User
    {
        return User::forceCreate(array_merge(['tenant_id' => $t->id, 'name' => 'User ' . uniqid(), 'email' => uniqid() . '@t.ng', 'password' => bcrypt('Secret-123'),
            'role' => 'admin', 'is_active' => true, 'email_verified_at' => now()], $over));
    }

    private function as(User $u)
    {
        app()->forgetInstance('currentTenant');

        return $this->actingAs($u);
    }

    // ── A01-004 maintenance forms ────────────────────────────────────────────

    public function test_maintenance_forms_list_only_this_companys_people_and_refuse_outsiders(): void
    {
        $own   = $this->user($this->a, ['name' => 'Own Technician']);
        $other = $this->user($this->b, ['name' => 'Foreign Technician']);

        $html = $this->as($this->adminA)->get(route('maintenance.assets.create'))->assertOk()->getContent();
        $this->assertStringContainsString('Own Technician', $html);
        $this->assertStringNotContainsString('Foreign Technician', $html);

        $this->as($this->adminA)->post(route('maintenance.assets.store'), [
            'asset_code' => 'X1', 'asset_name' => 'Pump', 'status' => 'active', 'assigned_operator_id' => $other->id,
        ])->assertSessionHasErrors('assigned_operator_id');
    }

    // ── A01-009 superadmin ───────────────────────────────────────────────────

    public function test_a_deactivated_superadmin_is_locked_out(): void
    {
        $sa = User::forceCreate(['tenant_id' => null, 'name' => 'SA', 'email' => 'sa@t.ng', 'password' => bcrypt('x'), 'role' => 'admin',
            'is_active' => true, 'is_superadmin' => true, 'email_verified_at' => now()]);
        $this->actingAs($sa)->get(route('superadmin.dashboard'))->assertOk();

        $sa->update(['is_active' => false]);
        $this->actingAs($sa->fresh())->get(route('superadmin.dashboard'))->assertForbidden();
    }

    // ── A07-002 sessions ─────────────────────────────────────────────────────

    public function test_changing_the_password_ends_other_sessions_and_api_tokens(): void
    {
        config(['session.driver' => 'database']);
        $this->adminA->createToken('t');
        $row = fn ($id) => ['id' => $id, 'user_id' => $this->adminA->id, 'ip_address' => '1', 'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()];
        DB::table('sessions')->insert([$row('other-browser'), $row('stolen')]);
        $oldRemember = $this->adminA->remember_token;

        $this->as($this->adminA)->withSession([])->put(route('profile.password'), [
            'current_password' => 'Secret-123', 'password' => 'Brand-New-456', 'password_confirmation' => 'Brand-New-456',
        ])->assertSessionHas('success');

        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['other-browser', 'stolen'])->count());
        $this->assertSame(0, $this->adminA->tokens()->count());
        $this->assertNotSame($oldRemember, $this->adminA->fresh()->remember_token);
    }

    public function test_a_password_reset_also_ends_all_sessions_and_tokens(): void
    {
        config(['session.driver' => 'database']);
        $this->adminA->createToken('t');
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $this->adminA->id, 'ip_address' => '1', 'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);
        $token = \Illuminate\Support\Facades\Password::createToken($this->adminA);

        $this->post(route('password.update'), ['token' => $token, 'email' => $this->adminA->email, 'password' => 'Brand-New-456', 'password_confirmation' => 'Brand-New-456'])
            ->assertRedirect(route('login'));

        $this->assertSame(0, DB::table('sessions')->where('id', 'old')->count());
        $this->assertSame(0, $this->adminA->tokens()->count());
    }

    // ── A06-002 invites ──────────────────────────────────────────────────────

    private function invite(string $email): UserInvite
    {
        return UserInvite::create(['tenant_id' => $this->a->id, 'email' => $email, 'role' => 'admin', 'token' => str()->random(64),
            'invited_by' => $this->adminA->id, 'expires_at' => now()->addDay()]);
    }

    private function accept(UserInvite $i)
    {
        return $this->post(route('invite.accept', $i->token), ['name' => 'New Name', 'password' => 'Brand-New-456', 'password_confirmation' => 'Brand-New-456']);
    }

    public function test_an_invite_cannot_take_over_a_live_account_in_another_company_or_a_platform_account(): void
    {
        $victim = $this->user($this->b, ['email' => 'victim@t.ng']);
        $this->accept($this->invite('victim@t.ng'))->assertSessionHas('error');
        $this->assertSame($this->b->id, $victim->fresh()->tenant_id);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Secret-123', $victim->fresh()->password));

        $sa = User::forceCreate(['tenant_id' => null, 'name' => 'SA', 'email' => 'boss@t.ng', 'password' => bcrypt('Secret-123'), 'role' => 'admin',
            'is_active' => true, 'is_superadmin' => true, 'email_verified_at' => now()]);
        $this->accept($this->invite('boss@t.ng'))->assertSessionHas('error');
        $this->assertNull($sa->fresh()->tenant_id);
    }

    public function test_an_invite_still_brings_back_a_removed_member_and_adds_new_people(): void
    {
        $removed = $this->user($this->a, ['email' => 'back@t.ng', 'is_active' => false]);
        $this->accept($this->invite('back@t.ng'))->assertSessionDoesntHaveErrors();
        $this->assertTrue($removed->fresh()->is_active);

        auth()->logout();
        $this->accept($this->invite('fresh@t.ng'));
        $this->assertSame($this->a->id, User::where('email', 'fresh@t.ng')->first()->tenant_id);
    }

    // ── A09 logging ──────────────────────────────────────────────────────────

    public function test_sign_ins_and_failures_are_recorded_without_passwords(): void
    {
        $this->post(route('login'), ['email' => $this->adminA->email, 'password' => 'WrongPass-1']);
        $this->post(route('login'), ['email' => $this->adminA->email, 'password' => 'Secret-123']);

        $events = AuditLog::where('tags', 'security')->pluck('event')->all();
        $this->assertContains('login_failed', $events);
        $this->assertContains('login', $events);
        $this->assertStringNotContainsString('WrongPass-1', AuditLog::where('tags', 'security')->get()->toJson());
        $this->assertStringNotContainsString('Secret-123', AuditLog::where('tags', 'security')->get()->toJson());
    }

    public function test_bank_and_salary_fields_are_masked_in_the_activity_log(): void
    {
        $m = SensitiveData::mask(['first_name' => 'Ada', 'account_number' => '0123456789', 'basic_salary' => 500000, 'housing_allowance' => 1, 'bank_name' => 'GTB', 'description' => 'x']);

        $this->assertSame('Ada', $m['first_name']);
        $this->assertSame(SensitiveData::MASK, $m['account_number']);
        $this->assertSame(SensitiveData::MASK, $m['basic_salary']);
        $this->assertSame(SensitiveData::MASK, $m['housing_allowance']);
        $this->assertSame('x', $m['description']);
    }

    // ── A01-007 / A01-008 partner access ─────────────────────────────────────

    private function link(Tenant $firm, Tenant $client, User $by): FirmClientLink
    {
        $link = FirmClientLink::create(['firm_tenant_id' => $firm->id, 'client_tenant_id' => $client->id, 'status' => FirmClientLink::STATUS_ACTIVE,
            'requested_by_user_id' => $by->id, 'approved_at' => now()]);
        app(FirmClientLinkService::class)->provisionProxyUser($link);

        return $link->refresh();
    }

    public function test_a_client_proxy_cannot_hop_on_to_the_clients_own_clients(): void
    {
        $c = $this->tenant('c', $this->a->plan);
        $ab = $this->link($this->a, $this->b, $this->adminA);   // A is B's accountant
        $bc = $this->link($this->b, $c, $this->adminB);          // B is C's accountant

        $this->as($this->adminA)->post(route('partners.clients.enter', $ab))->assertRedirect(route('dashboard'));
        $this->post(route('partners.clients.enter', $bc))->assertForbidden();
    }

    public function test_the_proxy_login_cannot_be_changed_from_inside_a_client(): void
    {
        $ab = $this->link($this->a, $this->b, $this->adminA);
        $this->as($this->adminA)->post(route('partners.clients.enter', $ab));
        $proxy = $ab->proxyUser;
        $email = $proxy->email;

        $this->patch(route('profile.update'), ['name' => 'X', 'email' => 'mine@evil.ng', 'current_password' => 'x'])->assertForbidden();
        $this->put(route('profile.password'), ['current_password' => 'x', 'password' => 'Brand-New-456', 'password_confirmation' => 'Brand-New-456'])->assertForbidden();
        $this->assertSame($email, $proxy->fresh()->email);
    }

    public function test_a_client_session_ends_when_the_firm_employee_is_deactivated_or_the_link_revoked(): void
    {
        $ab = $this->link($this->a, $this->b, $this->adminA);
        $this->as($this->adminA)->post(route('partners.clients.enter', $ab));
        $this->get(route('dashboard'))->assertOk();

        $this->adminA->update(['is_active' => false]);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->adminA->update(['is_active' => true]);
        $this->as($this->adminA)->post(route('partners.clients.enter', $ab));
        $ab->update(['status' => FirmClientLink::STATUS_REVOKED]);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_changing_your_email_needs_your_password_and_must_be_confirmed_again(): void
    {
        $this->as($this->adminA)->patch(route('profile.update'), ['name' => 'N', 'email' => 'new@t.ng'])->assertSessionHasErrors('current_password');
        $this->assertNotSame('new@t.ng', $this->adminA->fresh()->email);

        $this->as($this->adminA)->patch(route('profile.update'), ['name' => 'N', 'email' => 'new@t.ng', 'current_password' => 'Secret-123'])->assertSessionDoesntHaveErrors();
        $this->assertSame('new@t.ng', $this->adminA->fresh()->email);
        $this->assertNull($this->adminA->fresh()->email_verified_at);

        // Changing only the name does not ask for a password.
        $this->as($this->adminA->fresh())->patch(route('profile.update'), ['name' => 'Renamed', 'email' => 'new@t.ng'])->assertSessionDoesntHaveErrors();
    }

    // ── A01-005 module switches ──────────────────────────────────────────────

    public function test_switched_off_modules_are_closed_to_that_accountant_only(): void
    {
        $acct = $this->user($this->a, ['role' => 'accountant', 'module_access' => ['invoices' => false, 'expenses' => false, 'reports' => false]]);
        $ok   = $this->user($this->a, ['role' => 'accountant']);

        foreach (['invoices.index', 'quotes.index', 'transactions.expenses', 'reports.index'] as $route) {
            $this->as($acct)->get(route($route))->assertRedirect(route('dashboard'));
            $this->as($ok)->get(route($route))->assertOk();
        }
        $this->as($this->adminA)->get(route('invoices.index'))->assertOk();
    }

    // ── A01-006 receipts ─────────────────────────────────────────────────────

    private function expense(Tenant $t, User $u, ?string $path = null): Expense
    {
        app(\App\Services\BookkeepingService::class)->provisionDefaultAccounts($t);
        $account = \App\Models\Account::withoutGlobalScope('tenant')->where('tenant_id', $t->id)->where('type', 'expense')->first();

        return Expense::withoutGlobalScope('tenant')->forceCreate(['account_id' => $account->id, 'tenant_id' => $t->id, 'reference' => 'EXP-' . uniqid(), 'expense_date' => '2026-01-01', 'category' => 'office',
            'description' => 'x', 'amount' => 100, 'net_payable' => 100, 'status' => 'pending', 'receipt_path' => $path, 'created_by' => $u->id]);
    }

    public function test_receipts_are_saved_privately_and_only_served_to_their_company(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put("receipts/{$this->a->id}/r.txt", 'RECEIPT-BODY');
        $exp = $this->expense($this->a, $this->adminA, "receipts/{$this->a->id}/r.txt");

        $this->as($this->adminA)->get(route('transactions.expenses.receipt', $exp))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->as($this->adminB)->get(route('transactions.expenses.receipt', $exp))->assertNotFound();
        auth()->logout();
        app()->forgetInstance('currentTenant');
        $this->get(route('transactions.expenses.receipt', $exp))->assertRedirect(route('login'));
    }

    public function test_old_public_receipts_still_open_and_new_uploads_go_to_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put("receipts/{$this->a->id}/old.txt", 'OLD');
        $old = $this->expense($this->a, $this->adminA, "receipts/{$this->a->id}/old.txt");
        $this->as($this->adminA)->get(route('transactions.expenses.receipt', $old))->assertOk();

        $this->artisan('receipts:make-private')->assertSuccessful();
        Storage::disk('local')->assertExists("receipts/{$this->a->id}/old.txt");
        Storage::disk('public')->assertMissing("receipts/{$this->a->id}/old.txt");
        $this->as($this->adminA)->get(route('transactions.expenses.receipt', $old->fresh()))->assertOk();
    }

    // ── A05-002 exports ──────────────────────────────────────────────────────

    public function test_export_text_starting_with_equals_is_never_a_formula_but_our_sum_is(): void
    {
        $sheet = (new Spreadsheet())->getActiveSheet();
        $binder = new SafeValueBinder();

        \PhpOffice\PhpSpreadsheet\Cell\Cell::setValueBinder($binder);
        $sheet->setCellValue('A1', '=HYPERLINK("http://evil","x")');
        $sheet->setCellValue('A2', '=SUM(A4:A9)');
        $sheet->setCellValue('A3', '1500.50');

        $this->assertSame('s', $sheet->getCell('A1')->getDataType());
        $this->assertSame('f', $sheet->getCell('A2')->getDataType());
        $this->assertSame('n', $sheet->getCell('A3')->getDataType());
    }

    // ── A06-003 payments ─────────────────────────────────────────────────────

    private function invoiceFor(Tenant $t, User $u, ?int $customerId, float $total = 1000): Invoice
    {
        $inv = Invoice::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'customer_id' => $customerId, 'created_by' => $u->id, 'invoice_number' => 'INV-' . uniqid(),
            'invoice_date' => '2026-01-01', 'due_date' => '2026-02-01', 'status' => 'sent', 'subtotal' => $total, 'vat_amount' => 0, 'wht_amount' => 0,
            'discount_amount' => 0, 'total_amount' => $total, 'amount_paid' => 0, 'balance_due' => $total]);
        InvoiceItem::create(['invoice_id' => $inv->id, 'description' => 'W', 'quantity' => 1, 'unit_price' => $total, 'subtotal' => $total, 'vat_applicable' => false, 'vat_amount' => 0, 'total' => $total]);

        return $inv;
    }

    public function test_payments_cannot_exceed_the_balance_or_target_supplier_bills_and_totals_add_up(): void
    {
        $cust = Customer::create(['tenant_id' => $this->a->id, 'name' => 'C', 'is_active' => true]);
        $inv  = $this->invoiceFor($this->a, $this->adminA, $cust->id);
        $svc  = app(\App\Services\InvoiceService::class);
        $pay  = fn ($amt, $i = null) => ['payment_date' => '2026-01-05', 'amount' => $amt, 'method' => 'cash'];

        // two separate in-memory copies, as two simultaneous requests would hold
        $copy1 = Invoice::withoutGlobalScope('tenant')->find($inv->id);
        $copy2 = Invoice::withoutGlobalScope('tenant')->find($inv->id);
        $svc->recordPayment($copy1, $pay(400), $this->adminA);
        $svc->recordPayment($copy2, $pay(300), $this->adminA);

        $fresh = Invoice::withoutGlobalScope('tenant')->find($inv->id);
        $this->assertEquals(700, $fresh->amount_paid);
        $this->assertEquals(300, $fresh->balance_due);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->recordPayment(Invoice::withoutGlobalScope('tenant')->find($inv->id), $pay(301), $this->adminA);
    }

    public function test_supplier_bills_cannot_be_paid_through_the_invoice_payment_service(): void
    {
        $bill = $this->invoiceFor($this->a, $this->adminA, null);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Services\InvoiceService::class)->recordPayment($bill, ['payment_date' => '2026-01-05', 'amount' => 10, 'method' => 'cash'], $this->adminA);
    }

    public function test_the_api_payment_needs_a_ledger_account(): void
    {
        $cust = Customer::create(['tenant_id' => $this->a->id, 'name' => 'C', 'is_active' => true]);
        $inv  = $this->invoiceFor($this->a, $this->adminA, $cust->id);
        \Laravel\Sanctum\Sanctum::actingAs($this->adminA, ['*']);

        $this->postJson("/api/v1/invoices/{$inv->id}/payment", ['payment_date' => '2026-01-05', 'amount' => 10, 'method' => 'cash'])
            ->assertStatus(422)->assertJsonValidationErrors('payment_account_id');
    }

    // ── A06-004 storefront ───────────────────────────────────────────────────

    public function test_checkout_is_throttled_and_checks_turnstile_when_configured(): void
    {
        \App\Models\Storefront::create(['tenant_id' => $this->a->id, 'is_enabled' => true, 'pickup_enabled' => true, 'pickup_address' => 'x']);

        config(['turnstile.secret_key' => 'secret']);
        Http::fake(['*' => Http::response(['success' => false], 200)]);
        $this->post(route('storefront.checkout.submit', $this->a->slug), ['cf-turnstile-response' => 'bad'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'robot'));

        config(['turnstile.secret_key' => null]);
        $codes = [];
        for ($i = 0; $i < 12; $i++) {
            $codes[] = $this->post(route('storefront.checkout.submit', $this->a->slug), [])->status();
        }
        $this->assertContains(429, $codes);
    }

    // ── A06-005 / A08-001 headers and scripts ────────────────────────────────

    public function test_browser_protection_headers_are_sent(): void
    {
        $res = $this->get(route('home'));
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Referrer-Policy');

        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
        $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_pages_load_alpine_from_our_own_server_not_a_cdn(): void
    {
        foreach ([route('home'), route('storefront.index', $this->a->slug)] as $url) {
            $html = $this->get($url)->getContent();
            $this->assertStringNotContainsString('unpkg.com', $html);
            $this->assertStringNotContainsString('jsdelivr.net', $html);
        }
        $this->assertFileExists(public_path('js/vendor/alpine-3.17.6.min.js'));
        $this->assertStringNotContainsString('jsdelivr', $this->as($this->adminA)->get(route('dashboard'))->getContent());
    }
}
