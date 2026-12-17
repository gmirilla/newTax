<?php

namespace Tests\Feature;

use App\Mail\QuoteEmail;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteEmailAttachmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_quote_email_builds_with_its_pdf_attachment(): void
    {
        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => []]);
        $tenant = Tenant::create([
            'name' => 'Quote Co', 'slug' => 'quote-' . uniqid(), 'email' => uniqid() . '@test.ng',
            'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        $customer = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Cust', 'email' => 'c@test.ng', 'is_company' => true, 'is_active' => true]);
        $admin = User::forceCreate([
            'tenant_id' => $tenant->id, 'name' => 'Admin', 'email' => uniqid() . '@test.ng',
            'password' => bcrypt('password'), 'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $quote = Quote::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'quote_number' => 'QUO-EM-1',
            'quote_date' => now(), 'expiry_date' => now()->addDays(30), 'status' => 'sent',
            'subtotal' => 1000, 'total_amount' => 1000, 'created_by' => $admin->id,
        ]);
        QuoteItem::create(['quote_id' => $quote->id, 'description' => 'Widget', 'quantity' => 1, 'unit_price' => 1000, 'subtotal' => 1000, 'total' => 1000]);

        $mail = new QuoteEmail($quote->fresh());

        $this->assertCount(1, $mail->attachments());
        $this->assertNotEmpty($mail->render());
    }
}
