<?php

namespace Tests\Feature;

use App\Mail\NewStorefrontOrder;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryLocation;
use App\Models\Plan;
use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Models\StorefrontCategory;
use App\Models\StorefrontOrder;
use App\Models\StorefrontProduct;
use App\Models\StorefrontProductImage;
use App\Models\StorefrontService;
use App\Models\StorefrontServiceImage;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BookkeepingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontModuleTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User   $admin;
    private User   $staff;
    private Plan   $plan;
    private InventoryItem $item;
    private StorefrontProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plan = Plan::create([
            'name'          => 'Business',
            'slug'          => 'business',
            'price_monthly' => 25000,
            'limits'        => ['inventory' => true, 'storefront' => true],
            'is_active'     => true,
            'is_public'     => true,
        ]);

        $this->tenant = Tenant::create([
            'name'                    => 'Test Trading Co',
            'slug'                    => 'test-trading-co',
            'email'                   => 'shop@testtrading.ng',
            'tax_category'            => 'small',
            'annual_turnover'         => 10_000_000,
            'currency'                => 'NGN',
            'is_active'               => true,
            'plan_id'                 => $this->plan->id,
            'subscription_status'     => 'active',
            'subscription_expires_at' => now()->addYear(),
        ]);

        $this->admin = User::forceCreate([
            'tenant_id'         => $this->tenant->id,
            'name'              => 'Admin User',
            'email'             => 'admin@testtrading.ng',
            'password'          => bcrypt('password'),
            'role'              => 'admin',
            'is_active'         => true,
            'email_verified_at' => now(),
        ]);

        $this->staff = User::forceCreate([
            'tenant_id'         => $this->tenant->id,
            'name'              => 'Staff User',
            'email'             => 'staff@testtrading.ng',
            'password'          => bcrypt('password'),
            'role'              => 'staff',
            'is_active'         => true,
            'email_verified_at' => now(),
            'module_access'     => [],
        ]);

        app(BookkeepingService::class)->provisionDefaultAccounts($this->tenant);

        Storefront::withoutGlobalScope('tenant')->create([
            'tenant_id'       => $this->tenant->id,
            'is_enabled'      => true,
            'whatsapp_number' => '+2348012345678',
        ]);

        $this->item = InventoryItem::withoutGlobalScope('tenant')->create([
            'tenant_id'     => $this->tenant->id,
            'name'          => 'Bag of Rice (50kg)',
            'sku'           => 'RICE-50',
            'item_type'     => 'product',
            'unit'          => 'bag',
            'selling_price' => 45000,
            'cost_price'    => 38000,
            'avg_cost'      => 38000,
            'current_stock' => 100,
            'is_active'     => true,
            'created_by'    => $this->admin->id,
        ]);

        $this->product = StorefrontProduct::withoutGlobalScope('tenant')->create([
            'tenant_id'         => $this->tenant->id,
            'inventory_item_id' => $this->item->id,
            'is_published'      => true,
        ]);

        $location = InventoryLocation::withoutGlobalScope('tenant')->create([
            'tenant_id'  => $this->tenant->id,
            'name'       => 'Main Store',
            'code'       => 'MAIN',
            'is_default' => true,
            'is_active'  => true,
        ]);

        // The stock-availability check reads live StockMovement balances per
        // location (InventoryItem::stockAtLocation), not the current_stock
        // column directly — seed an opening movement so confirm() sees stock.
        StockMovement::create([
            'tenant_id'       => $this->tenant->id,
            'item_id'         => $this->item->id,
            'location_id'     => $location->id,
            'type'            => 'opening',
            'quantity'        => 100,
            'unit_cost'       => 38000,
            'running_balance' => 100,
            'notes'           => 'Opening stock',
            'created_by'      => $this->admin->id,
        ]);
    }

    // ── Scenario 1: Public catalog visibility ─────────────────────────────────

    public function test_public_shop_shows_published_products(): void
    {
        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertOk()
            ->assertSee('Bag of Rice');
    }

    public function test_public_shop_shows_unavailable_page_when_storefront_disabled(): void
    {
        $this->tenant->storefront->update(['is_enabled' => false]);

        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertStatus(503)
            ->assertViewIs('storefront.unavailable')
            ->assertSee('Store Temporarily Unavailable');
    }

    public function test_public_shop_shows_unavailable_page_when_plan_lacks_storefront(): void
    {
        $freePlan = Plan::create([
            'name' => 'Free', 'slug' => 'free', 'price_monthly' => 0,
            'limits' => ['storefront' => false], 'is_active' => true, 'is_public' => true,
        ]);
        $this->tenant->update(['plan_id' => $freePlan->id]);

        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertStatus(503)
            ->assertViewIs('storefront.unavailable');
    }

    public function test_public_shop_returns_a_real_404_for_an_unknown_slug(): void
    {
        $this->get(route('storefront.index', 'no-such-shop'))
            ->assertNotFound();
    }

    public function test_public_shop_shows_unavailable_page_when_tenant_is_inactive(): void
    {
        $this->tenant->update(['is_active' => false]);

        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertStatus(503)
            ->assertViewIs('storefront.unavailable');
    }

    public function test_order_status_shows_unavailable_page_instead_of_a_bare_404_when_storefront_lapses(): void
    {
        $this->tenant->storefront->update(['is_enabled' => false]);

        $this->get(route('storefront.order.status', [$this->tenant->slug, 'some-order-token']))
            ->assertStatus(503)
            ->assertViewIs('storefront.unavailable');
    }

    public function test_public_shop_only_shows_this_tenants_products(): void
    {
        $otherTenant = Tenant::create([
            'name' => 'Other Shop', 'slug' => 'other-shop', 'email' => 'other@shop.ng',
            'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $this->plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        Storefront::withoutGlobalScope('tenant')->create(['tenant_id' => $otherTenant->id, 'is_enabled' => true]);

        $response = $this->get(route('storefront.index', $otherTenant->slug));

        $response->assertOk();
        $response->assertDontSee('Bag of Rice');
    }

    // ── Scenario 2: Guest checkout (web channel) ──────────────────────────────

    public function test_guest_can_add_to_cart_and_checkout(): void
    {
        Mail::fake();

        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type'     => 'product',
            'id'       => $this->product->id,
            'quantity' => 2,
        ])->assertRedirect();

        $response = $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'    => 'Jane Customer',
            'customer_email'   => 'jane@example.com',
            'customer_phone'   => '08011112222',
            'delivery_method'  => 'delivery',
            'delivery_address' => '10 Test Street, Lagos',
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->first();

        $this->assertNotNull($order);
        $response->assertRedirect(route('storefront.order.status', ['tenant' => $this->tenant->slug, 'token' => $order->token]));

        $this->assertEquals(StorefrontOrder::STATUS_PENDING, $order->status);
        $this->assertEquals(StorefrontOrder::CHANNEL_WEB, $order->channel);
        $this->assertEquals('Jane Customer', $order->customer_name);
        $this->assertEquals(1, $order->items()->count());
        $this->assertEquals(90000, (float) $order->subtotal); // 2 x 45000
        $this->assertEquals(96750, (float) $order->total_amount); // + 7.5% VAT

        Mail::assertQueued(NewStorefrontOrder::class);
    }

    public function test_checkout_fails_with_empty_cart(): void
    {
        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'  => 'Jane Customer',
            'customer_email' => 'jane@example.com',
            'customer_phone' => '08011112222',
        ])->assertRedirect(route('storefront.cart', $this->tenant->slug));

        $this->assertDatabaseCount('storefront_orders', 0);
    }

    // ── Scenario 3: WhatsApp channel ──────────────────────────────────────────

    public function test_whatsapp_checkout_creates_order_and_redirects_to_wa_link(): void
    {
        Mail::fake();

        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type'     => 'product',
            'id'       => $this->product->id,
            'quantity' => 1,
        ]);

        $response = $this->post(route('storefront.checkout.whatsapp', $this->tenant->slug), [
            'customer_name'    => 'Wa Customer',
            'customer_email'   => 'wa@example.com',
            'customer_phone'   => '08033334444',
            'delivery_method'  => 'delivery',
            'delivery_address' => '5 Wa Street, Lagos',
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->first();

        $this->assertEquals(StorefrontOrder::CHANNEL_WHATSAPP, $order->channel);
        $response->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/2348012345678', $response->headers->get('Location'));
    }

    // ── Scenario 4: Accept → bridges into existing Sales Order pipeline ───────

    public function test_admin_accepting_order_creates_customer_and_draft_sales_order(): void
    {
        $order = $this->makePendingOrder();

        $response = $this->actingAs($this->admin)
            ->post(route('storefront.orders.accept', $order));

        $order->refresh();
        $this->assertEquals(StorefrontOrder::STATUS_ACCEPTED, $order->status);
        $this->assertNotNull($order->sales_order_id);

        $salesOrder = SalesOrder::withoutGlobalScope('tenant')->find($order->sales_order_id);
        $this->assertNotNull($salesOrder);
        $this->assertEquals(SalesOrder::STATUS_DRAFT, $salesOrder->status);
        $this->assertEquals(1, $salesOrder->items()->count());

        $customer = Customer::withoutGlobalScope('tenant')
            ->where('tenant_id', $this->tenant->id)
            ->where('email', $order->customer_email)
            ->first();
        $this->assertNotNull($customer);

        $response->assertRedirect(route('inventory.sales.show', $salesOrder));
    }

    public function test_accepting_order_twice_is_rejected(): void
    {
        $order = $this->makePendingOrder();

        $this->actingAs($this->admin)->post(route('storefront.orders.accept', $order));
        $this->actingAs($this->admin)
            ->post(route('storefront.orders.accept', $order))
            ->assertRedirect();

        // Only one sales order should ever be created for this storefront order.
        $this->assertEquals(1, SalesOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_admin_can_reject_order(): void
    {
        $order = $this->makePendingOrder();

        $this->actingAs($this->admin)
            ->post(route('storefront.orders.reject', $order), ['rejection_reason' => 'Out of stock'])
            ->assertRedirect();

        $order->refresh();
        $this->assertEquals(StorefrontOrder::STATUS_REJECTED, $order->status);
        $this->assertEquals('Out of stock', $order->rejection_reason);
        $this->assertNull($order->sales_order_id);
        $this->assertDatabaseCount('sales_orders', 0);
    }

    // ── Scenario 5: Access control ────────────────────────────────────────────

    public function test_staff_without_storefront_access_is_denied(): void
    {
        $this->actingAs($this->staff)
            ->get(route('storefront.orders.index'))
            ->assertRedirect(route('staff.dashboard'));
    }

    public function test_accountant_can_view_storefront_orders(): void
    {
        // Storefront admin routes sit behind role:admin,accountant (same as
        // Inventory/Maintenance) — staff can never reach them regardless of
        // module_access. Accountants pass the role gate and default to all
        // modules on, so they're the right role to exercise canAccess() here.
        $accountant = User::forceCreate([
            'tenant_id'         => $this->tenant->id,
            'name'              => 'Accountant User',
            'email'             => 'accountant@testtrading.ng',
            'password'          => bcrypt('password'),
            'role'              => 'accountant',
            'is_active'         => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($accountant)
            ->get(route('storefront.orders.index'))
            ->assertOk();
    }

    public function test_tenant_on_plan_without_storefront_is_redirected_from_admin_routes(): void
    {
        $freePlan = Plan::create([
            'name' => 'Free', 'slug' => 'free-2', 'price_monthly' => 0,
            'limits' => ['storefront' => false], 'is_active' => true, 'is_public' => true,
        ]);
        $this->tenant->update(['plan_id' => $freePlan->id]);

        $this->actingAs($this->admin)
            ->get(route('storefront.orders.index'))
            ->assertRedirect(route('billing'));
    }

    public function test_admin_cannot_action_another_tenants_order(): void
    {
        $otherTenant = Tenant::create([
            'name' => 'Other Shop', 'slug' => 'other-shop-2', 'email' => 'other2@shop.ng',
            'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $this->plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->create([
            'tenant_id'        => $otherTenant->id,
            'order_number'     => 'WEB-000001',
            'customer_name'    => 'Someone',
            'customer_email'   => 'someone@example.com',
            'customer_phone'   => '08000000000',
            'status'           => StorefrontOrder::STATUS_PENDING,
            'channel'          => StorefrontOrder::CHANNEL_WEB,
        ]);

        $this->actingAs($this->admin)
            ->post(route('storefront.orders.accept', $order))
            ->assertForbidden();
    }

    // ── Scenario 6: Categories ─────────────────────────────────────────────────

    public function test_admin_category_and_service_index_pages_render(): void
    {
        $this->actingAs($this->admin)->get(route('storefront.categories.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('storefront.services.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('storefront.products.index'))->assertOk();
    }

    public function test_admin_can_create_update_and_delete_category(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.categories.store'), ['name' => 'Groceries'])
            ->assertRedirect();

        $category = StorefrontCategory::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertEquals('Groceries', $category->name);

        $this->actingAs($this->admin)
            ->put(route('storefront.categories.update', $category), ['name' => 'Food & Groceries', 'is_active' => true])
            ->assertRedirect();
        $this->assertEquals('Food & Groceries', $category->fresh()->name);

        $this->product->update(['storefront_category_id' => $category->id]);

        $this->actingAs($this->admin)
            ->delete(route('storefront.categories.destroy', $category))
            ->assertRedirect();

        $this->assertDatabaseMissing('storefront_categories', ['id' => $category->id]);
        // Deleting a category uncategorizes its products rather than deleting them.
        $this->assertNotNull($this->product->fresh());
        $this->assertNull($this->product->fresh()->storefront_category_id);
    }

    // ── Scenario 7: Services ───────────────────────────────────────────────────

    public function test_admin_can_create_publish_and_unpublish_a_service(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.services.store'), [
                'name'  => 'Home Cleaning',
                'price' => 15000,
            ])->assertRedirect();

        $service = StorefrontService::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertFalse($service->is_published);

        $this->actingAs($this->admin)
            ->post(route('storefront.services.publish', $service))
            ->assertRedirect();
        $this->assertTrue($service->fresh()->is_published);

        $this->get(route('storefront.service', ['tenant' => $this->tenant->slug, 'storefrontService' => $service->id]))
            ->assertOk()
            ->assertSee('Home Cleaning');

        $this->actingAs($this->admin)
            ->post(route('storefront.services.unpublish', $service))
            ->assertRedirect();
        $this->assertFalse($service->fresh()->is_published);
    }

    public function test_public_catalog_shows_products_and_services_filtered_by_category(): void
    {
        $groceries = StorefrontCategory::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'Groceries']);
        $services  = StorefrontCategory::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'Services']);

        $this->product->update(['storefront_category_id' => $groceries->id]);

        $service = StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'               => $this->tenant->id,
            'storefront_category_id'  => $services->id,
            'name'                    => 'Home Cleaning',
            'price'                   => 15000,
            'is_published'            => true,
        ]);

        $response = $this->get(route('storefront.index', $this->tenant->slug));
        $response->assertOk()->assertSee('Bag of Rice')->assertSee('Home Cleaning');

        $groceriesOnly = $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'category' => $groceries->id]));
        $groceriesOnly->assertOk()->assertSee('Bag of Rice')->assertDontSee('Home Cleaning');

        $servicesOnly = $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'category' => $services->id]));
        $servicesOnly->assertOk()->assertSee('Home Cleaning')->assertDontSee('Bag of Rice');
    }

    // ── Scenario 8: Mixed cart (product + service) ─────────────────────────────

    public function test_cart_can_hold_a_product_and_a_service_and_checkout_creates_mixed_order(): void
    {
        Mail::fake();

        $service = StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'     => $this->tenant->id,
            'name'          => 'Delivery',
            'price'         => 2000,
            'is_published'  => true,
        ]);

        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ])->assertRedirect();

        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'service', 'id' => $service->id, 'quantity' => 1,
        ])->assertRedirect();

        $this->get(route('storefront.cart', $this->tenant->slug))
            ->assertOk()->assertSee('Bag of Rice')->assertSee('Delivery');

        $this->get(route('storefront.checkout', $this->tenant->slug))
            ->assertOk()->assertSee('Bag of Rice')->assertSee('Delivery');

        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'    => 'Mixed Cart Customer',
            'customer_email'   => 'mixed@example.com',
            'customer_phone'   => '08099998888',
            'delivery_method'  => 'delivery',
            'delivery_address' => '1 Mixed Street, Lagos',
        ])->assertRedirect();

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertEquals(2, $order->items()->count());

        $itemLine    = $order->items()->whereNotNull('inventory_item_id')->first();
        $serviceLine = $order->items()->whereNotNull('storefront_service_id')->first();

        $this->assertNotNull($itemLine);
        $this->assertNotNull($serviceLine);
        $this->assertEquals($this->item->id, $itemLine->inventory_item_id);
        $this->assertEquals($service->id, $serviceLine->storefront_service_id);
        $this->assertEquals(45000 + 2000, (float) $order->subtotal);
    }

    // ── Scenario 9: Accept + confirm a mixed order through the Sales Order pipeline ──

    public function test_accepting_and_confirming_a_mixed_order_only_moves_stock_for_the_item_line(): void
    {
        $service = StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'     => $this->tenant->id,
            'name'          => 'Delivery',
            'price'         => 2000,
            'is_published'  => true,
        ]);

        $order = $this->makeMixedPendingOrder($service);

        $this->actingAs($this->admin)
            ->post(route('storefront.orders.accept', $order))
            ->assertRedirect();

        $order->refresh();
        $salesOrder = SalesOrder::withoutGlobalScope('tenant')->findOrFail($order->sales_order_id);
        $this->assertEquals(2, $salesOrder->items()->count());

        $itemLine    = $salesOrder->items()->whereNotNull('item_id')->first();
        $serviceLine = $salesOrder->items()->whereNull('item_id')->first();
        $this->assertNotNull($itemLine);
        $this->assertNotNull($serviceLine);
        $this->assertEquals('Delivery', $serviceLine->description);

        $stockBefore = (float) $this->item->fresh()->current_stock;

        $this->actingAs($this->admin)
            ->post(route('inventory.sales.confirm', $salesOrder))
            ->assertRedirect(route('inventory.sales.show', $salesOrder));

        $salesOrder->refresh();
        $this->assertEquals(SalesOrder::STATUS_CONFIRMED, $salesOrder->status);

        // Stock only moved for the item line — the service line carries no inventory_item_id.
        $this->assertEquals($stockBefore - 2, (float) $this->item->fresh()->current_stock);
        $this->assertEquals(1, StockMovement::where('tenant_id', $this->tenant->id)
            ->withoutGlobalScope('tenant')->where('reference_id', $salesOrder->id)->count());

        $invoice = $salesOrder->invoice;
        $this->assertNotNull($invoice);
        $this->assertEquals(2, $invoice->items()->count());
    }

    public function test_confirming_and_cancelling_an_all_service_order_does_not_touch_stock(): void
    {
        $service = StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'     => $this->tenant->id,
            'name'          => 'Consultation',
            'price'         => 5000,
            'is_published'  => true,
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->create([
            'tenant_id'     => $this->tenant->id,
            'order_number'  => 'WEB-' . now()->format('Ym') . '-0002',
            'customer_name' => 'Jane Customer',
            'customer_email'=> 'jane2@example.com',
            'customer_phone'=> '08011112222',
            'status'        => StorefrontOrder::STATUS_PENDING,
            'channel'       => StorefrontOrder::CHANNEL_WEB,
            'subtotal'      => 5000,
            'vat_amount'    => 375,
            'total_amount'  => 5375,
        ]);
        $order->items()->create([
            'storefront_service_id' => $service->id,
            'description'           => $service->name,
            'quantity'              => 1,
            'unit_price'            => 5000,
            'vat_amount'            => 375,
            'subtotal'              => 5000,
            'total'                 => 5375,
        ]);

        $this->actingAs($this->admin)->post(route('storefront.orders.accept', $order))->assertRedirect();

        $salesOrder = SalesOrder::withoutGlobalScope('tenant')->findOrFail($order->fresh()->sales_order_id);

        $this->actingAs($this->admin)
            ->post(route('inventory.sales.confirm', $salesOrder))
            ->assertRedirect(route('inventory.sales.show', $salesOrder));

        $this->assertEquals(0, StockMovement::where('tenant_id', $this->tenant->id)
            ->withoutGlobalScope('tenant')->where('reference_id', $salesOrder->id)->count());

        $this->actingAs($this->admin)
            ->post(route('inventory.sales.cancel', $salesOrder->fresh()))
            ->assertRedirect();

        $this->assertEquals(SalesOrder::STATUS_CANCELLED, $salesOrder->fresh()->status);
    }

    // ── Scenario 10: Storefront VAT toggle (store-level and item-level) ───────

    public function test_store_level_vat_off_removes_vat_from_checkout(): void
    {
        $this->tenant->storefront->update(['vat_applicable' => false]);

        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ]);

        $response = $this->get(route('storefront.checkout', $this->tenant->slug));
        $response->assertOk()->assertDontSee('VAT (7.5%)');

        Mail::fake();
        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'    => 'No VAT Customer',
            'customer_email'   => 'novat@example.com',
            'customer_phone'   => '08011110000',
            'delivery_method'  => 'delivery',
            'delivery_address' => '2 No VAT Street, Lagos',
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertEquals(0.0, (float) $order->vat_amount);
        $this->assertEquals(45000.0, (float) $order->total_amount);
        $this->assertFalse((bool) $order->items->first()->vat_applicable);
    }

    public function test_item_level_vat_off_only_affects_that_item_in_a_mixed_cart(): void
    {
        // Store-level VAT stays on (default); only the service is exempt.
        $service = StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'      => $this->tenant->id,
            'name'           => 'Basic Foodstuff Delivery',
            'price'          => 2000,
            'is_published'   => true,
            'vat_applicable' => false,
        ]);

        Mail::fake();

        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ]);
        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'service', 'id' => $service->id, 'quantity' => 1,
        ]);

        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'    => 'Mixed VAT Customer',
            'customer_email'   => 'mixedvat@example.com',
            'customer_phone'   => '08011110001',
            'delivery_method'  => 'delivery',
            'delivery_address' => '3 Mixed VAT Street, Lagos',
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();

        // Only the product's VAT (45,000 * 7.5%) — the exempt service contributes 0.
        $this->assertEquals(3375.0, (float) $order->vat_amount);

        $itemLine    = $order->items()->whereNotNull('inventory_item_id')->first();
        $serviceLine = $order->items()->whereNotNull('storefront_service_id')->first();
        $this->assertTrue((bool) $itemLine->vat_applicable);
        $this->assertFalse((bool) $serviceLine->vat_applicable);
    }

    public function test_admin_can_toggle_store_level_vat_via_settings_form(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.settings.update'), [
                'is_enabled'       => '1',
                'vat_applicable'   => '0',
                'pickup_enabled'   => '0',
                'delivery_enabled' => '1',
            ])
            ->assertRedirect();

        $this->assertFalse((bool) $this->tenant->storefront->fresh()->vat_applicable);
    }

    public function test_admin_can_mark_a_product_vat_exempt(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('storefront.products.update', $this->product), [
                'vat_applicable' => '0',
            ])
            ->assertRedirect();

        $this->assertFalse((bool) $this->product->fresh()->vat_applicable);
    }

    public function test_admin_can_mark_a_service_vat_exempt_on_create(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.services.store'), [
                'name'           => 'Exempt Service',
                'price'          => 5000,
                'vat_applicable' => '0',
            ])
            ->assertRedirect();

        $service = StorefrontService::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertFalse((bool) $service->vat_applicable);
    }

    public function test_accepting_and_confirming_an_all_exempt_order_posts_no_vat(): void
    {
        $this->product->update(['vat_applicable' => false]);

        Mail::fake();
        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ]);
        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'    => 'Exempt Customer',
            'customer_email'   => 'exempt@example.com',
            'customer_phone'   => '08011110002',
            'delivery_method'  => 'delivery',
            'delivery_address' => '4 Exempt Street, Lagos',
        ]);

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();

        $this->actingAs($this->admin)->post(route('storefront.orders.accept', $order))->assertRedirect();

        $salesOrder = SalesOrder::withoutGlobalScope('tenant')->findOrFail($order->fresh()->sales_order_id);
        $this->assertFalse((bool) $salesOrder->items()->first()->vat_applicable);

        $this->actingAs($this->admin)
            ->post(route('inventory.sales.confirm', $salesOrder))
            ->assertRedirect(route('inventory.sales.show', $salesOrder));

        $salesOrder->refresh();
        $this->assertEquals(0.0, (float) $salesOrder->vat_amount);
        $this->assertEquals(0.0, (float) $salesOrder->invoice->vat_amount);
    }

    public function test_public_views_hide_vat_labels_for_exempt_product(): void
    {
        $this->product->update(['vat_applicable' => false]);

        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertOk()->assertDontSee('+ VAT');

        $this->get(route('storefront.product', ['tenant' => $this->tenant->slug, 'storefrontProduct' => $this->product->id]))
            ->assertOk()->assertDontSee('+ VAT')->assertDontSee('incl. VAT');
    }

    // ── Scenario 11: Storefront catalog pagination ─────────────────────────────

    public function test_catalog_paginates_products_independently_of_services(): void
    {
        // $this->product already exists (1) — create 24 more so there are 25
        // published products total, one over the 24-per-page limit.
        for ($i = 0; $i < 24; $i++) {
            $item = InventoryItem::withoutGlobalScope('tenant')->create([
                'tenant_id'     => $this->tenant->id,
                'name'          => "Extra Item {$i}",
                'sku'           => "EXTRA-{$i}",
                'item_type'     => 'product',
                'unit'          => 'unit',
                'selling_price' => 1000,
                'cost_price'    => 800,
                'avg_cost'      => 800,
                'current_stock' => 10,
                'is_active'     => true,
                'created_by'    => $this->admin->id,
            ]);
            StorefrontProduct::withoutGlobalScope('tenant')->create([
                'tenant_id'         => $this->tenant->id,
                'inventory_item_id' => $item->id,
                'is_published'      => true,
                'sort_order'        => $i + 1,
            ]);
        }

        $page1 = $this->get(route('storefront.index', $this->tenant->slug));
        $page1->assertOk();
        $this->assertCount(24, $page1->viewData('products'));
        $this->assertEquals(25, $page1->viewData('products')->total());

        $page2 = $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'products_page' => 2]));
        $page2->assertOk();
        $this->assertCount(1, $page2->viewData('products'));

        // Paging products must not disturb the (independent) services paginator.
        $this->assertEquals(1, $page2->viewData('services')->currentPage());
    }

    public function test_category_tabs_are_unaffected_by_pagination_or_active_filter(): void
    {
        $catA = StorefrontCategory::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'Category A']);
        $catB = StorefrontCategory::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'Category B']);

        $this->product->update(['storefront_category_id' => $catA->id]);

        // Fill page 1 with Category A items so Category B's only match falls to page 2.
        for ($i = 0; $i < 24; $i++) {
            $item = InventoryItem::withoutGlobalScope('tenant')->create([
                'tenant_id'     => $this->tenant->id,
                'name'          => "Cat A Item {$i}",
                'sku'           => "CATA-{$i}",
                'item_type'     => 'product',
                'unit'          => 'unit',
                'selling_price' => 1000,
                'cost_price'    => 800,
                'avg_cost'      => 800,
                'current_stock' => 10,
                'is_active'     => true,
                'created_by'    => $this->admin->id,
            ]);
            StorefrontProduct::withoutGlobalScope('tenant')->create([
                'tenant_id'              => $this->tenant->id,
                'inventory_item_id'      => $item->id,
                'is_published'           => true,
                'storefront_category_id' => $catA->id,
                'sort_order'             => $i + 1,
            ]);
        }

        $itemB = InventoryItem::withoutGlobalScope('tenant')->create([
            'tenant_id'     => $this->tenant->id,
            'name'          => 'Cat B Item',
            'sku'           => 'CATB-1',
            'item_type'     => 'product',
            'unit'          => 'unit',
            'selling_price' => 1000,
            'cost_price'    => 800,
            'avg_cost'      => 800,
            'current_stock' => 10,
            'is_active'     => true,
            'created_by'    => $this->admin->id,
        ]);
        StorefrontProduct::withoutGlobalScope('tenant')->create([
            'tenant_id'              => $this->tenant->id,
            'inventory_item_id'      => $itemB->id,
            'is_published'           => true,
            'storefront_category_id' => $catB->id,
            'sort_order'             => 999,
        ]);

        // Viewing page 1 (Category B's item is on page 2) still shows both tabs.
        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertOk()->assertSee('Category A')->assertSee('Category B');

        // Filtering to Category A must not collapse the tab bar down to just Category A.
        $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'category' => $catA->id]))
            ->assertOk()->assertSee('Category A')->assertSee('Category B');
    }

    // ── Scenario 12: Storefront image cap + multi-select upload ───────────────

    private function seedProductImages(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            StorefrontProductImage::withoutGlobalScope('tenant')->create([
                'tenant_id'             => $this->tenant->id,
                'storefront_product_id' => $this->product->id,
                'image_path'            => "storefront/{$this->tenant->id}/{$this->product->id}/existing-{$i}.jpg",
                'sort_order'            => $i,
            ]);
        }
    }

    public function test_uploading_product_images_under_the_cap_adds_all_of_them(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin)
            ->post(route('storefront.products.images.upload', $this->product), [
                'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Added 2 photos.');

        $this->assertEquals(2, $this->product->images()->count());
    }

    public function test_uploading_a_batch_over_the_cap_adds_only_what_fits(): void
    {
        Storage::fake('public');
        $this->seedProductImages(3);

        $this->actingAs($this->admin)
            ->post(route('storefront.products.images.upload', $this->product), [
                'images' => [
                    UploadedFile::fake()->image('a.jpg'),
                    UploadedFile::fake()->image('b.jpg'),
                    UploadedFile::fake()->image('c.jpg'),
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Added 1 photo. 2 were not added — you\'ve reached the 4-photo limit.');

        $this->assertEquals(4, $this->product->images()->count());
    }

    public function test_uploading_when_already_at_the_cap_adds_nothing(): void
    {
        Storage::fake('public');
        $this->seedProductImages(4);

        $this->actingAs($this->admin)
            ->post(route('storefront.products.images.upload', $this->product), [
                'images' => [UploadedFile::fake()->image('a.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertEquals(4, $this->product->images()->count());
    }

    public function test_deleting_an_image_below_the_cap_reenables_uploading(): void
    {
        Storage::fake('public');
        $this->seedProductImages(4);
        $image = $this->product->images()->first();

        $this->actingAs($this->admin)
            ->delete(route('storefront.products.images.delete', $image))
            ->assertRedirect();

        $this->assertEquals(3, $this->product->images()->count());

        $this->actingAs($this->admin)
            ->post(route('storefront.products.images.upload', $this->product), [
                'images' => [UploadedFile::fake()->image('a.jpg')],
            ])
            ->assertSessionHas('success', 'Added 1 photo.');

        $this->assertEquals(4, $this->product->images()->count());
    }

    public function test_admin_product_view_hides_upload_form_at_the_cap(): void
    {
        $this->seedProductImages(4);

        $this->actingAs($this->admin)
            ->get(route('storefront.products.index'))
            ->assertOk()
            ->assertSee('Maximum of 4 photos reached')
            ->assertDontSee('name="images[]"', false);
    }

    public function test_service_image_upload_batch_over_the_cap_adds_only_what_fits(): void
    {
        Storage::fake('public');

        $service = StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'    => $this->tenant->id,
            'name'         => 'Delivery',
            'price'        => 2000,
            'is_published' => true,
        ]);

        for ($i = 0; $i < 3; $i++) {
            StorefrontServiceImage::withoutGlobalScope('tenant')->create([
                'tenant_id'             => $this->tenant->id,
                'storefront_service_id' => $service->id,
                'image_path'            => "storefront/{$this->tenant->id}/services/{$service->id}/existing-{$i}.jpg",
                'sort_order'            => $i,
            ]);
        }

        $this->actingAs($this->admin)
            ->post(route('storefront.services.images.upload', $service), [
                'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Added 1 photo. 1 was not added — you\'ve reached the 4-photo limit.');

        $this->assertEquals(4, $service->images()->count());

        $this->actingAs($this->admin)
            ->get(route('storefront.services.index'))
            ->assertOk()
            ->assertSee('Maximum of 4 photos reached');
    }

    // ── Scenario 13: Storefront search ─────────────────────────────────────────

    public function test_search_matches_products_by_name(): void
    {
        $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'q' => 'Rice']))
            ->assertOk()->assertSee('Bag of Rice');

        $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'q' => 'Nonexistent']))
            ->assertOk()->assertDontSee('Bag of Rice')->assertSee('No results for');
    }

    public function test_search_matches_services_by_name(): void
    {
        StorefrontService::withoutGlobalScope('tenant')->create([
            'tenant_id'    => $this->tenant->id,
            'name'         => 'Home Cleaning',
            'price'        => 15000,
            'is_published' => true,
        ]);

        $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'q' => 'Cleaning']))
            ->assertOk()->assertSee('Home Cleaning')->assertDontSee('Bag of Rice');
    }

    public function test_search_combines_with_the_active_category_filter(): void
    {
        $category = StorefrontCategory::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'Groceries']);
        $this->product->update(['storefront_category_id' => $category->id]);

        $other = StorefrontCategory::withoutGlobalScope('tenant')->create(['tenant_id' => $this->tenant->id, 'name' => 'Other']);

        // Searching "Rice" while filtered to a *different* category finds nothing.
        $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'category' => $other->id, 'q' => 'Rice']))
            ->assertOk()->assertDontSee('Bag of Rice');

        // Searching "Rice" filtered to its own category finds it.
        $this->get(route('storefront.index', ['tenant' => $this->tenant->slug, 'category' => $category->id, 'q' => 'Rice']))
            ->assertOk()->assertSee('Bag of Rice');
    }

    // ── Scenario 14: Delivery options & service-area notice ───────────────────

    public function test_admin_can_update_delivery_options_via_settings_form(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.settings.update'), [
                'is_enabled'       => '1',
                'pickup_enabled'   => '1',
                'delivery_enabled' => '1',
                'pickup_address'   => '12 Allen Avenue, Ikeja',
                'delivery_states'  => ['Lagos', 'Ogun'],
            ])
            ->assertRedirect();

        $storefront = $this->tenant->storefront->fresh();
        $this->assertTrue($storefront->pickup_enabled);
        $this->assertTrue($storefront->delivery_enabled);
        $this->assertEquals('12 Allen Avenue, Ikeja', $storefront->pickup_address);
        $this->assertEquals(['Lagos', 'Ogun'], $storefront->delivery_states);
    }

    public function test_pickup_without_an_address_gets_a_plain_error_message(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.settings.update'), ['pickup_enabled' => 1, 'delivery_enabled' => 0, 'pickup_address' => ''])
            ->assertSessionHasErrors(['pickup_address' => 'Enter the pickup address, or untick "Offer pickup".']);
    }

    public function test_settings_update_is_rejected_when_both_delivery_options_are_disabled(): void
    {
        $this->actingAs($this->admin)
            ->post(route('storefront.settings.update'), [
                'is_enabled'       => '1',
                'pickup_enabled'   => '0',
                'delivery_enabled' => '0',
            ])
            ->assertSessionHasErrors('delivery_enabled');

        // Untouched — still the defaults from setUp's Storefront::create().
        $this->assertTrue((bool) $this->tenant->storefront->fresh()->delivery_enabled);
    }

    public function test_checkout_requires_delivery_method_when_both_options_are_enabled(): void
    {
        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ]);

        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'  => 'No Method Customer',
            'customer_email' => 'nomethod@example.com',
            'customer_phone' => '08011119999',
        ])->assertSessionHasErrors('delivery_method');

        $this->assertDatabaseCount('storefront_orders', 0);
    }

    public function test_checkout_auto_assigns_delivery_method_when_only_one_option_is_enabled(): void
    {
        $this->tenant->storefront->update(['pickup_enabled' => false, 'delivery_enabled' => true]);

        Mail::fake();
        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ]);

        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'    => 'Delivery Only Customer',
            'customer_email'   => 'deliveryonly@example.com',
            'customer_phone'   => '08011118888',
            'delivery_address' => '7 Delivery Only Street, Lagos',
        ])->assertRedirect();

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertEquals(StorefrontOrder::DELIVERY_METHOD_DELIVERY, $order->delivery_method);
    }

    public function test_checkout_succeeds_without_an_address_when_method_is_pickup_only(): void
    {
        $this->tenant->storefront->update(['pickup_enabled' => true, 'delivery_enabled' => false]);

        Mail::fake();
        $this->post(route('storefront.cart.add', $this->tenant->slug), [
            'type' => 'product', 'id' => $this->product->id, 'quantity' => 1,
        ]);

        $this->post(route('storefront.checkout.submit', $this->tenant->slug), [
            'customer_name'  => 'Pickup Only Customer',
            'customer_email' => 'pickuponly@example.com',
            'customer_phone' => '08011117777',
        ])->assertRedirect();

        $order = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->firstOrFail();
        $this->assertEquals(StorefrontOrder::DELIVERY_METHOD_PICKUP, $order->delivery_method);
        $this->assertNull($order->delivery_address);
    }

    public function test_public_shop_shows_delivery_notice_when_configured(): void
    {
        $this->tenant->storefront->update([
            'delivery_states' => ['Lagos', 'Ogun', 'Oyo'],
            'pickup_address'  => '12 Allen Avenue, Ikeja',
        ]);

        $this->get(route('storefront.index', $this->tenant->slug))
            ->assertOk()
            ->assertSee('Delivery to: Lagos, Ogun, Oyo')
            ->assertSee('Pickup available at: 12 Allen Avenue, Ikeja');
    }

    public function test_admin_order_show_displays_the_chosen_delivery_method(): void
    {
        $order = $this->makePendingOrder();
        $order->update(['delivery_method' => StorefrontOrder::DELIVERY_METHOD_PICKUP]);

        $this->actingAs($this->admin)
            ->get(route('storefront.orders.show', $order))
            ->assertOk()
            ->assertSee('Pickup');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function makeMixedPendingOrder(StorefrontService $service): StorefrontOrder
    {
        $order = StorefrontOrder::withoutGlobalScope('tenant')->create([
            'tenant_id'        => $this->tenant->id,
            'order_number'     => 'WEB-' . now()->format('Ym') . '-0003',
            'customer_name'    => 'Mixed Customer',
            'customer_email'   => 'mixed2@example.com',
            'customer_phone'   => '08011112222',
            'status'           => StorefrontOrder::STATUS_PENDING,
            'channel'          => StorefrontOrder::CHANNEL_WEB,
            'subtotal'         => 47000,
            'vat_amount'       => 3525,
            'total_amount'     => 50525,
        ]);

        $order->items()->create([
            'inventory_item_id' => $this->item->id,
            'description'       => $this->item->name,
            'quantity'          => 2,
            'unit_price'        => 45000,
            'vat_amount'        => 6750,
            'subtotal'          => 90000,
            'total'             => 96750,
        ]);

        $order->items()->create([
            'storefront_service_id' => $service->id,
            'description'           => $service->name,
            'quantity'              => 1,
            'unit_price'            => 2000,
            'vat_amount'            => 150,
            'subtotal'              => 2000,
            'total'                 => 2150,
        ]);

        return $order;
    }

    private function makePendingOrder(): StorefrontOrder
    {
        $order = StorefrontOrder::withoutGlobalScope('tenant')->create([
            'tenant_id'        => $this->tenant->id,
            'order_number'     => 'WEB-' . now()->format('Ym') . '-0001',
            'customer_name'    => 'Jane Customer',
            'customer_email'   => 'jane@example.com',
            'customer_phone'   => '08011112222',
            'delivery_address' => '10 Test Street, Lagos',
            'status'           => StorefrontOrder::STATUS_PENDING,
            'channel'          => StorefrontOrder::CHANNEL_WEB,
            'subtotal'         => 90000,
            'vat_amount'       => 6750,
            'total_amount'     => 96750,
        ]);

        $order->items()->create([
            'inventory_item_id' => $this->item->id,
            'description'       => $this->item->name,
            'quantity'          => 2,
            'unit_price'        => 45000,
            'vat_amount'        => 6750,
            'subtotal'          => 90000,
            'total'             => 96750,
        ]);

        return $order;
    }
}
