<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Storefront;
use App\Models\StorefrontService;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServicePriceOnRequestTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $plan = Plan::create(['name' => 'Business', 'slug' => 'business', 'price_monthly' => 25000, 'limits' => ['storefront' => true], 'is_active' => true, 'is_public' => true]);
        $this->tenant = Tenant::create([
            'name' => 'Quote Co', 'slug' => 'quote-co', 'email' => 'q@example.test', 'tax_category' => 'small', 'annual_turnover' => 1,
            'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id, 'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        $this->admin = User::forceCreate([
            'tenant_id' => $this->tenant->id, 'name' => 'A', 'email' => 'a@example.test', 'password' => bcrypt('x'),
            'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(),
        ]);
        Storefront::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'is_enabled' => true, 'whatsapp_number' => '+2348012345678']);
    }

    private function service(array $over = []): StorefrontService
    {
        return StorefrontService::withoutGlobalScope('tenant')->create($over + [
            'tenant_id' => $this->tenant->id, 'name' => 'Custom Fitting', 'price' => 0, 'price_on_request' => true, 'is_published' => true, 'vat_applicable' => true,
        ]);
    }

    public function test_owner_can_create_price_on_request_service_and_price_is_forced_to_zero(): void
    {
        $this->actingAs($this->admin)->post(route('storefront.services.store'), [
            'name' => 'Bespoke Suit', 'price_on_request' => 1, 'price' => 99999, 'vat_applicable' => 1,
        ])->assertSessionHasNoErrors();

        $s = StorefrontService::withoutGlobalScope('tenant')->where('name', 'Bespoke Suit')->firstOrFail();
        $this->assertTrue($s->price_on_request);
        $this->assertSame('0.00', (string) $s->price);
    }

    public function test_price_is_still_required_when_not_on_request(): void
    {
        $this->actingAs($this->admin)->post(route('storefront.services.store'), ['name' => 'Cleaning', 'price_on_request' => 0])
            ->assertSessionHasErrors('price');
        $this->assertDatabaseMissing('storefront_services', ['name' => 'Cleaning']);
    }

    public function test_ordinary_priced_service_still_works(): void
    {
        $this->actingAs($this->admin)->post(route('storefront.services.store'), ['name' => 'Cleaning', 'price' => 5000, 'price_on_request' => 0])
            ->assertSessionHasNoErrors();
        $s = StorefrontService::withoutGlobalScope('tenant')->where('name', 'Cleaning')->firstOrFail();
        $this->assertFalse($s->price_on_request);
        $this->assertSame('5000.00', (string) $s->price);
    }

    public function test_price_on_request_needs_a_whatsapp_number(): void
    {
        Storefront::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->update(['whatsapp_number' => null]);

        $this->actingAs($this->admin)->post(route('storefront.services.store'), ['name' => 'Bespoke', 'price_on_request' => 1])
            ->assertSessionHasErrors('price_on_request');
        $this->assertDatabaseMissing('storefront_services', ['name' => 'Bespoke']);

        $s = $this->service(['is_published' => false]);
        $this->actingAs($this->admin)->post(route('storefront.services.publish', $s))->assertSessionHas('error');
        $this->assertFalse($s->refresh()->is_published);
    }

    public function test_switching_a_priced_service_to_on_request_zeroes_the_price(): void
    {
        $s = $this->service(['price_on_request' => false, 'price' => 7000]);

        $this->actingAs($this->admin)->put(route('storefront.services.update', $s), ['name' => 'Custom Fitting', 'price_on_request' => 1, 'vat_applicable' => 1])
            ->assertSessionHasNoErrors();

        $this->assertTrue($s->refresh()->price_on_request);
        $this->assertSame('0.00', (string) $s->price);
    }

    public function test_public_pages_show_contact_for_price_with_whatsapp_enquiry(): void
    {
        $s = $this->service();

        $this->get(route('storefront.index', $this->tenant->slug))->assertSee('Contact for price');
        $page = $this->get(route('storefront.service', [$this->tenant->slug, $s->id]))->assertOk()
            ->assertSee('Contact for price')->assertSee('Ask for a price on WhatsApp')
            ->assertDontSee('Add to Cart')->assertDontSee('₦0.00');
        $this->assertStringContainsString('wa.me/2348012345678', $page->getContent());
        $this->assertStringNotContainsString('"price"', $page->getContent(), 'no price in structured data');
    }

    public function test_service_cannot_be_added_to_cart_by_posting_directly(): void
    {
        $s = $this->service();

        $this->post(route('storefront.cart.add', $this->tenant->slug), ['type' => 'service', 'id' => $s->id, 'quantity' => 1])
            ->assertSessionHas('error');

        $this->get(route('storefront.cart', $this->tenant->slug))->assertDontSee('Custom Fitting');
    }

    public function test_cart_drops_a_service_that_became_price_on_request_after_being_added(): void
    {
        $s = $this->service(['price_on_request' => false, 'price' => 5000]);
        $this->post(route('storefront.cart.add', $this->tenant->slug), ['type' => 'service', 'id' => $s->id, 'quantity' => 1])
            ->assertSessionHas('success');

        $s->update(['price_on_request' => true, 'price' => 0]);

        $this->get(route('storefront.cart', $this->tenant->slug))->assertDontSee('Custom Fitting');
        $this->get(route('storefront.checkout', $this->tenant->slug))->assertRedirect(route('storefront.cart', $this->tenant->slug));
    }

    public function test_priced_service_can_still_be_added_to_cart(): void
    {
        $s = $this->service(['price_on_request' => false, 'price' => 5000, 'name' => 'Priced Job']);

        $this->post(route('storefront.cart.add', $this->tenant->slug), ['type' => 'service', 'id' => $s->id, 'quantity' => 2])->assertSessionHas('success');
        $this->get(route('storefront.cart', $this->tenant->slug))->assertSee('Priced Job');
    }

    public function test_other_tenants_cannot_edit_the_service(): void
    {
        $s = $this->service(['price_on_request' => false, 'price' => 5000]);
        $other = Tenant::create(['name' => 'Other', 'slug' => 'other', 'email' => 'o@example.test', 'tax_category' => 'small', 'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $this->tenant->plan_id, 'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear()]);
        $u = User::forceCreate(['tenant_id' => $other->id, 'name' => 'O', 'email' => 'ou@example.test', 'password' => bcrypt('x'), 'role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        app()->forgetInstance('currentTenant');

        $this->actingAs($u)->put(route('storefront.services.update', $s), ['name' => 'Hacked', 'price_on_request' => 1])->assertForbidden();
        $this->assertSame('Custom Fitting', $s->refresh()->name);
    }
}
