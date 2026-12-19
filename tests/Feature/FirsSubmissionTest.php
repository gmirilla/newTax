<?php

namespace Tests\Feature;

use App\Jobs\FIRS\ProcessFirsInvoiceJob;
use App\Models\Customer;
use App\Models\FirsApiLog;
use App\Models\Invoice;
use App\Models\InvoiceFirsSubmission;
use App\Models\InvoiceItem;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantFirsCredential;
use App\Models\User;
use App\Services\FIRS\IrnService;
use App\Services\FIRS\UblPayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FirsSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;
    private Customer $customer;
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.firs.retries' => 2, 'services.firs.base_url' => 'https://nrs.test']);

        $this->tenant   = $this->makeTenant(true, '1234567890');
        $this->admin    = $this->makeUser($this->tenant, 'admin');
        $this->customer = Customer::create(['tenant_id' => $this->tenant->id, 'name' => 'Buyer Ltd', 'tin' => '9876543210', 'is_company' => true, 'is_active' => true]);
        $this->invoice  = $this->makeInvoice($this->tenant, $this->customer, $this->admin, 'inv-2026-0001');

        TenantFirsCredential::create(['tenant_id' => $this->tenant->id, 'service_id' => 'SVC', 'api_key' => 'key', 'secret_key' => 'secret', 'is_active' => true]);
    }

    private function makeTenant(bool $firs, ?string $tin): Tenant
    {
        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => ['firs' => $firs]]);

        return Tenant::create([
            'name' => 'Acme Ltd', 'slug' => 'acme-' . uniqid(), 'email' => uniqid() . '@test.ng', 'tin' => $tin,
            'tax_category' => 'small', 'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
    }

    private function makeUser(Tenant $tenant, string $role): User
    {
        return User::forceCreate([
            'tenant_id' => $tenant->id, 'name' => ucfirst($role), 'email' => uniqid() . '@test.ng',
            'password' => bcrypt('x'), 'role' => $role, 'is_active' => true, 'email_verified_at' => now(),
        ]);
    }

    private function makeInvoice(Tenant $tenant, Customer $customer, User $user, string $number, string $status = 'sent'): Invoice
    {
        $invoice = Invoice::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'created_by' => $user->id,
            'invoice_number' => $number, 'invoice_date' => '2026-01-15', 'due_date' => '2026-02-15', 'status' => $status,
            'subtotal' => 100000, 'vat_amount' => 7500, 'wht_amount' => 5000, 'discount_amount' => 0,
            'total_amount' => 102500, 'amount_paid' => 0, 'balance_due' => 102500,
        ]);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'description' => 'Work', 'quantity' => 1, 'unit_price' => 100000,
            'subtotal' => 100000, 'vat_applicable' => true, 'vat_amount' => 7500, 'total' => 107500]);

        return $invoice;
    }

    private function runJob(): void
    {
        (new ProcessFirsInvoiceJob($this->invoice))->handle(new IrnService(), new UblPayloadBuilder());
    }

    private function nrsAnswers(int $validate = 200, int $sign = 200): void
    {
        Http::fake([
            '*/validate' => Http::response($validate < 300 ? ['ok' => true] : ['message' => 'Buyer TIN is invalid'], $validate),
            '*/sign'     => Http::response($sign < 300 ? ['csid' => 'CSID-1', 'qrCode' => 'QR-1'] : ['message' => 'Signing refused'], $sign),
        ]);
    }

    // ── What is sent ─────────────────────────────────────────────────────────

    public function test_payload_carries_the_sellers_and_buyers_real_details(): void
    {
        $irn     = (new IrnService())->generate($this->invoice);
        $payload = (new UblPayloadBuilder())->build($this->invoice->fresh(), $irn);

        $seller = $payload['AccountingSupplierParty']['Party'];
        $buyer  = $payload['AccountingCustomerParty']['Party'];

        $this->assertSame('Acme Ltd', $seller['PartyName'][0]['Name']);
        $this->assertSame('Acme Ltd', $seller['PartyLegalEntity'][0]['RegistrationName']);
        $this->assertSame('1234567890', $seller['PartyTaxScheme'][0]['CompanyID']);
        $this->assertSame('9876543210', $buyer['PartyTaxScheme'][0]['CompanyID']);
    }

    public function test_irn_uses_the_company_tin_and_keeps_lowercase_invoice_numbers(): void
    {
        $this->assertSame('1234567890-INV-2026-0001-20260115', (new IrnService())->generate($this->invoice));
    }

    public function test_an_invoice_cannot_get_an_irn_without_a_company_tin(): void
    {
        $this->tenant->update(['tin' => null]);

        $this->expectException(\DomainException::class);

        (new IrnService())->generate($this->invoice->fresh());
    }

    public function test_totals_agree_when_withholding_tax_applies(): void
    {
        $payload = (new UblPayloadBuilder())->build($this->invoice->fresh(), 'IRN');
        $totals  = $payload['LegalMonetaryTotal'];

        $this->assertEquals(5000, $totals['PrepaidAmount']);
        $this->assertEquals($totals['TaxInclusiveAmount'] - $totals['PrepaidAmount'], $totals['PayableAmount']);
    }

    // ── The pipeline ─────────────────────────────────────────────────────────

    public function test_a_clean_run_signs_the_invoice_and_logs_both_calls(): void
    {
        $this->nrsAnswers();

        $this->runJob();

        $submission = InvoiceFirsSubmission::firstOrFail();
        $this->assertSame('signed', $submission->status);
        $this->assertSame('CSID-1', $submission->csid);
        $this->assertSame('signed', $this->invoice->fresh()->firs_status);
        $this->assertSame(2, FirsApiLog::count());
    }

    public function test_a_retry_after_an_interrupted_attempt_completes(): void
    {
        InvoiceFirsSubmission::create(['invoice_id' => $this->invoice->id, 'tenant_id' => $this->tenant->id,
            'status' => 'validating', 'irn' => '1234567890-INV-2026-0001-20260115', 'attempts' => 1]);
        $this->nrsAnswers();

        $this->runJob();

        $this->assertSame('signed', InvoiceFirsSubmission::firstOrFail()->status);
        $this->assertSame(2, InvoiceFirsSubmission::firstOrFail()->attempts);
    }

    public function test_a_rejection_fails_at_once_keeps_the_reason_and_is_logged(): void
    {
        $this->nrsAnswers(validate: 422);

        $this->runJob();

        $submission = InvoiceFirsSubmission::firstOrFail();
        $this->assertSame('failed', $submission->status);
        $this->assertStringContainsString('Buyer TIN is invalid', $submission->firs_response['error']);
        $this->assertStringContainsString('HTTP 422', $submission->firs_response['error']);
        $this->assertSame('failed', $this->invoice->fresh()->firs_status);
        $this->assertSame(1, FirsApiLog::where('response_status', 422)->count(), 'the rejection must be in the log');
        Http::assertSentCount(1); // a 4xx is not sent again
    }

    public function test_an_nrs_outage_is_retried_and_left_for_the_queue_to_try_again(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Service unavailable'], 503)]);

        try {
            $this->runJob();
            $this->fail('An outage should be thrown so the queue retries later.');
        } catch (\RuntimeException $e) {
            $this->assertSame(503, $e->getCode());
        }

        Http::assertSentCount(2);
        $this->assertSame(1, FirsApiLog::where('response_status', 503)->count(), 'the final answer is logged once');
        $this->assertNotSame('failed', $this->invoice->fresh()->firs_status, 'not final: the queue will try again');
    }

    public function test_a_company_without_a_tin_fails_with_a_clear_reason_and_calls_nobody(): void
    {
        Http::fake();
        $this->tenant->update(['tin' => null]);

        $this->runJob();

        $this->assertStringContainsString('Tax Identification Number', InvoiceFirsSubmission::firstOrFail()->firs_response['error']);
        Http::assertNothingSent();
    }

    public function test_deactivated_credentials_fail_the_invoice_without_retrying(): void
    {
        Http::fake();
        TenantFirsCredential::query()->update(['is_active' => false]);

        $this->runJob();

        $this->assertSame('failed', $this->invoice->fresh()->firs_status);
        Http::assertNothingSent();
    }

    // ── Who can submit what ──────────────────────────────────────────────────

    public function test_every_issued_status_can_be_submitted_and_others_cannot(): void
    {
        Queue::fake();

        foreach (['sent', 'partial', 'overdue', 'paid'] as $status) {
            $invoice = $this->makeInvoice($this->tenant, $this->customer, $this->admin, "INV-{$status}", $status);
            $this->actingAs($this->admin)->post(route('invoices.submit-firs', $invoice))->assertSessionHas('success');
            app()->forgetInstance('currentTenant');
        }
        Queue::assertPushed(ProcessFirsInvoiceJob::class, 4);

        $draft = $this->makeInvoice($this->tenant, $this->customer, $this->admin, 'INV-draft', 'draft');
        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $draft))->assertSessionHas('error');
        app()->forgetInstance('currentTenant');

        $void = $this->makeInvoice($this->tenant, $this->customer, $this->admin, 'INV-void', 'void');
        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $void))->assertForbidden(); // the policy refuses voided invoices
        app()->forgetInstance('currentTenant');

        Queue::assertPushed(ProcessFirsInvoiceJob::class, 4); // still four
    }

    public function test_submitting_without_a_company_tin_is_refused_with_advice(): void
    {
        Queue::fake();
        $this->tenant->update(['tin' => null]);

        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $this->invoice))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'TIN'));

        Queue::assertNothingPushed();
    }

    public function test_staff_and_other_companies_cannot_submit_and_the_plan_must_allow_it(): void
    {
        Queue::fake();

        $this->actingAs($this->makeUser($this->tenant, 'staff'))->post(route('invoices.submit-firs', $this->invoice))->assertRedirect(route('staff.dashboard')); // staff are turned away from invoice routes
        app()->forgetInstance('currentTenant');

        $other = $this->makeUser($this->makeTenant(true, '1111111111'), 'admin');
        $this->actingAs($other)->post(route('invoices.submit-firs', $this->invoice))->assertForbidden();
        app()->forgetInstance('currentTenant');

        $noPlan = $this->makeTenant(false, '2222222222');
        $noPlanAdmin = $this->makeUser($noPlan, 'admin');
        $noPlanInvoice = $this->makeInvoice($noPlan, Customer::create(['tenant_id' => $noPlan->id, 'name' => 'B', 'is_company' => true, 'is_active' => true]), $noPlanAdmin, 'INV-NP');
        $this->actingAs($noPlanAdmin)->post(route('invoices.submit-firs', $noPlanInvoice))->assertRedirect(route('billing'));

        Queue::assertNothingPushed();
    }

    // ── What the user sees ───────────────────────────────────────────────────

    private function submission(string $status, array $extra = []): void
    {
        InvoiceFirsSubmission::create(array_merge([
            'invoice_id' => $this->invoice->id, 'tenant_id' => $this->tenant->id, 'status' => $status, 'attempts' => 1,
        ], $extra));
        $this->invoice->forceFill(['firs_status' => $status])->save();
    }

    public function test_a_signed_invoice_shows_reference_signature_and_qr_code(): void
    {
        $this->submission('signed', ['irn' => 'INV20260001-ABC123-20260115', 'csid' => 'CSID-XYZ', 'qr_code_data' => 'QR-PAYLOAD']);

        $this->actingAs($this->admin)->get(route('invoices.show', $this->invoice))
            ->assertOk()
            ->assertSee('INV20260001-ABC123-20260115')
            ->assertSee('CSID-XYZ')
            ->assertSee('data:image/svg+xml;base64', false);
    }

    public function test_a_ready_made_qr_image_is_used_as_is_and_a_missing_one_is_skipped(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgo=';
        $a = new InvoiceFirsSubmission(['qr_code_data' => $png]);
        $this->assertSame($png, $a->qrImageSrc());
        $this->assertNull((new InvoiceFirsSubmission(['qr_code_data' => '']))->qrImageSrc());
        $this->assertNull((new InvoiceFirsSubmission())->qrImageSrc());
    }

    public function test_a_failed_invoice_shows_the_reason(): void
    {
        $this->submission('failed', ['firs_response' => ['error' => 'Buyer TIN is invalid']]);

        $this->actingAs($this->admin)->get(route('invoices.show', $this->invoice))
            ->assertOk()->assertSee('NRS submission failed')->assertSee('Buyer TIN is invalid');
    }

    public function test_an_unsubmitted_invoice_shows_no_nrs_panel(): void
    {
        $this->actingAs($this->admin)->get(route('invoices.show', $this->invoice))
            ->assertOk()->assertDontSee('NRS submission failed')->assertDontSee('Signed by NRS');
    }

    public function test_failure_reason_falls_back_to_a_plain_message(): void
    {
        $this->assertNull((new InvoiceFirsSubmission(['status' => 'signed']))->failureReason());
        $this->assertStringContainsString('try again', (new InvoiceFirsSubmission(['status' => 'failed']))->failureReason());
    }

    public function test_another_company_cannot_view_the_nrs_details(): void
    {
        $this->submission('signed', ['irn' => 'SECRET-IRN', 'csid' => 'C', 'qr_code_data' => 'Q']);
        $other = $this->makeUser($this->makeTenant(true, '5555555555'), 'admin');

        $this->actingAs($other)->get(route('invoices.show', $this->invoice))->assertForbidden();
    }

    public function test_the_pdf_view_carries_the_reference_when_signed(): void
    {
        $this->submission('signed', ['irn' => 'PDF-IRN-1', 'csid' => 'PDF-CSID', 'qr_code_data' => 'Q']);
        $invoice = $this->invoice->fresh(['customer', 'items', 'payments', 'tenant']);

        $html = view('invoices.pdf', ['invoice' => $invoice, 'accent' => '#000000', 'accentText' => '#ffffff'])->render();
        $this->assertStringContainsString('PDF-IRN-1', $html);
        $this->assertStringContainsString('PDF-CSID', $html);
    }

    // ── Locking, double clicks, B2C ──────────────────────────────────────────

    public function test_a_signed_invoice_cannot_be_edited_voided_or_deleted(): void
    {
        $this->submission('signed', ['irn' => 'X', 'csid' => 'C', 'qr_code_data' => 'Q']);

        $this->actingAs($this->admin)->get(route('invoices.edit', $this->invoice))->assertRedirect(route('invoices.show', $this->invoice));
        $this->actingAs($this->admin)->post(route('invoices.void', $this->invoice))->assertSessionHas('error');
        $this->actingAs($this->admin)->delete(route('invoices.destroy', $this->invoice))->assertSessionHas('error');
        $this->actingAs($this->admin)->put(route('invoices.update', $this->invoice), [
            'customer_id' => $this->customer->id, 'invoice_date' => '2026-01-15', 'due_date' => '2026-02-15',
            'items' => [['description' => 'Changed', 'quantity' => 1, 'unit_price' => 5]],
        ])->assertSessionHas('error');
        $this->assertSame('Work', $this->invoice->items()->first()->description);

        $this->assertSame('sent', $this->invoice->fresh()->status);
        $this->assertNull(Invoice::withoutGlobalScope('tenant')->find($this->invoice->id)->deleted_at ?? null);
    }

    public function test_an_unsubmitted_or_failed_invoice_can_still_be_edited_or_voided(): void
    {
        $this->submission('failed', ['firs_response' => ['error' => 'x']]);

        $this->actingAs($this->admin)->get(route('invoices.edit', $this->invoice))->assertOk();
        $this->actingAs($this->admin)->post(route('invoices.void', $this->invoice))->assertSessionHas('success');
    }

    public function test_a_double_click_queues_only_one_submission(): void
    {
        Queue::fake();

        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $this->invoice))->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $this->invoice))->assertSessionHas('error');

        Queue::assertPushed(ProcessFirsInvoiceJob::class, 1);
    }

    public function test_a_lost_submission_can_be_resent_after_a_while(): void
    {
        Queue::fake();
        $this->invoice->forceFill(['firs_status' => 'pending'])->save();
        Invoice::withoutGlobalScope('tenant')->whereKey($this->invoice->id)->update(['updated_at' => now()->subMinutes(30)]);

        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $this->invoice))->assertSessionHas('success');

        Queue::assertPushed(ProcessFirsInvoiceJob::class, 1);
    }

    public function test_a_buyer_without_a_tin_makes_a_consumer_invoice_and_one_with_a_tin_does_not(): void
    {
        Queue::fake();

        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $this->invoice));
        $this->assertFalse((bool) $this->invoice->fresh()->is_b2c);

        $this->customer->update(['tin' => null]);
        $this->invoice->forceFill(['firs_status' => 'failed'])->save();
        $this->actingAs($this->admin)->post(route('invoices.submit-firs', $this->invoice));
        $this->assertTrue((bool) $this->invoice->fresh()->is_b2c);
    }

    // ── Credentials ──────────────────────────────────────────────────────────

    private function creds(array $over = []): array
    {
        return array_merge(['environment' => 'sandbox', 'current_password' => 'x'], $over);
    }

    public function test_only_the_admin_can_change_credentials_and_only_with_their_password(): void
    {
        $this->admin->update(['password' => bcrypt('Correct-1!')]);
        $accountant = $this->makeUser($this->tenant, 'accountant');

        $this->actingAs($accountant)->post(route('settings.firs.store'), $this->creds(['current_password' => 'x', 'service_id' => 'HACK']));
        $this->assertSame('SVC', TenantFirsCredential::where('tenant_id', $this->tenant->id)->first()->service_id);

        $this->actingAs($this->admin)->post(route('settings.firs.store'), $this->creds(['service_id' => 'NEW']))
            ->assertSessionHasErrors('current_password');
        $this->assertSame('SVC', TenantFirsCredential::where('tenant_id', $this->tenant->id)->first()->service_id);

        $this->actingAs($this->admin)->post(route('settings.firs.store'), $this->creds(['current_password' => 'Correct-1!', 'service_id' => 'NEW']))
            ->assertSessionDoesntHaveErrors();
        $this->assertSame('NEW', TenantFirsCredential::where('tenant_id', $this->tenant->id)->first()->service_id);
    }

    public function test_blank_fields_keep_the_saved_keys_and_the_change_is_audited_without_secrets(): void
    {
        $this->admin->update(['password' => bcrypt('Correct-1!')]);
        $cred = TenantFirsCredential::where('tenant_id', $this->tenant->id)->first();
        $cred->update(['public_key' => 'PUB', 'certificate' => 'CERT']);

        $this->actingAs($this->admin)->post(route('settings.firs.store'), $this->creds([
            'current_password' => 'Correct-1!', 'environment' => 'production', 'api_key' => 'ROTATED',
        ]))->assertSessionDoesntHaveErrors();

        $cred = $cred->fresh();
        $this->assertSame('ROTATED', $cred->api_key);
        $this->assertSame('secret', $cred->secret_key);
        $this->assertSame('PUB', $cred->public_key);
        $this->assertSame('CERT', $cred->certificate);
        $this->assertSame('production', $cred->environment);

        $log = \App\Models\AuditLog::where('event', 'firs_credentials_updated')->firstOrFail();
        $this->assertSame(['api_key'], $log->new_values['fields_replaced']);
        $this->assertStringNotContainsString('ROTATED', json_encode($log->getAttributes()));
    }

    public function test_each_company_uses_the_address_for_its_environment(): void
    {
        config(['services.firs.sandbox_url' => 'https://sandbox.nrs.test', 'services.firs.production_url' => 'https://live.nrs.test', 'services.firs.base_url' => 'https://legacy.nrs.test']);
        $c = new TenantFirsCredential();

        $c->environment = 'sandbox';
        $this->assertSame('https://sandbox.nrs.test', $c->baseUrl());
        $c->environment = 'production';
        $this->assertSame('https://live.nrs.test', $c->baseUrl());
        $c->environment = null;
        $this->assertSame('https://legacy.nrs.test', $c->baseUrl());

        config(['services.firs.production_url' => null]);
        $c->environment = 'production';
        $this->expectException(\RuntimeException::class);
        $c->baseUrl();
    }
}
