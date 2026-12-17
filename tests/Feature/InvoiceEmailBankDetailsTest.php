<?php

namespace Tests\Feature;

use App\Mail\InvoiceEmail;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookkeepingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceEmailBankDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->makeTenant();
        $customer = Customer::create([
            'tenant_id' => $this->tenant->id, 'name' => 'Buyer', 'email' => 'buyer@test.ng',
            'is_company' => true, 'is_active' => true,
        ]);
        $admin = User::forceCreate([
            'tenant_id' => $this->tenant->id, 'name' => 'Admin', 'email' => 'owner@test.ng',
            'password' => bcrypt('password'), 'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->invoice = Invoice::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $customer->id, 'created_by' => $admin->id,
            'invoice_number' => 'INV-EM-1', 'invoice_date' => now(), 'due_date' => now()->addDays(7),
            'status' => 'sent', 'subtotal' => 1000, 'vat_amount' => 0, 'wht_amount' => 0, 'discount_amount' => 0,
            'total_amount' => 1000, 'amount_paid' => 0, 'balance_due' => 1000,
        ]);
    }

    private function makeTenant(): Tenant
    {
        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => []]);

        $tenant = Tenant::create([
            'name' => 'Shop Co', 'slug' => 'shop-' . uniqid(), 'email' => uniqid() . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        app(BookkeepingService::class)->provisionDefaultAccounts($tenant);

        return $tenant;
    }

    private function bank(Tenant $tenant, string $number, array $extra = []): BankAccount
    {
        return BankAccount::withoutGlobalScope('tenant')->create($extra + [
            'tenant_id' => $tenant->id, 'gl_account_id' => Account::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)->where('code', '1002')->value('id'),
            'name' => 'Account ' . $number, 'bank_name' => 'Bank ' . $number,
            'account_number' => $number, 'is_active' => true,
        ]);
    }

    private function html(): string
    {
        return (new InvoiceEmail($this->invoice->fresh()))->render();
    }

    public function test_email_shows_the_default_bank_account(): void
    {
        $this->bank($this->tenant, '1111111111');
        $this->bank($this->tenant, '2222222222', ['is_default' => true]);

        $this->assertStringContainsString('2222222222', $this->html());
        $this->assertStringNotContainsString('1111111111', $this->html());
    }

    public function test_the_account_chosen_on_the_invoice_wins(): void
    {
        $this->bank($this->tenant, '2222222222', ['is_default' => true]);
        $chosen = $this->bank($this->tenant, '3333333333');
        $this->invoice->update(['bank_account_id' => $chosen->id]);

        $this->assertStringContainsString('3333333333', $this->html());
        $this->assertStringContainsString('Bank 3333333333', $this->html());
    }

    public function test_other_companies_inactive_and_numberless_accounts_are_never_shown(): void
    {
        $this->bank($this->makeTenant(), '4444444444', ['is_default' => true]);
        $this->bank($this->tenant, '5555555555', ['is_active' => false]);
        $this->bank($this->tenant, '6666666666', ['account_number' => null]);

        $html = $this->html();

        foreach (['4444444444', '5555555555', '6666666666'] as $number) {
            $this->assertStringNotContainsString($number, $html);
        }
        $this->assertStringNotContainsString('Account Number:', $html);
        $this->assertStringContainsString('INV-EM-1', $html); // the rest of the email is unaffected
    }

    public function test_the_email_builds_with_its_pdf_attachment(): void
    {
        $mail = new InvoiceEmail($this->invoice->fresh());

        $attachments = $mail->attachments();

        $this->assertCount(1, $attachments);
        $this->assertSame('Invoice-INV-EM-1.pdf', $attachments[0]->as);
        $this->assertNotEmpty($mail->render());
    }
}
