<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Models\StorefrontOrder;
use App\Models\StorefrontService;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Quick look, trust details, state + category pages, saved shops, owner preview and the review page. */
class ShopDirectoryTrustTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plan = Plan::create(['name' => 'Business', 'slug' => 'business', 'price_monthly' => 25000,
            'limits' => ['storefront' => true, 'inventory' => true], 'is_active' => true, 'is_public' => true]);
    }

    private function shop(array $storefront = [], array $services = ['Haircut' => 3000, 'Braiding' => 9000, 'Home visit' => null], string $role = 'admin', ?Plan $plan = null): array
    {
        $n = ++$this->n;
        $t = Tenant::create(['name' => "Company {$n}", 'slug' => "shop-{$n}", 'email' => "owner{$n}@example.test", 'phone' => '08011112222', 'tax_category' => 'small',
            'annual_turnover' => 1_000_000, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => ($plan ?? $this->plan)->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear()]);
        $u = User::forceCreate(['tenant_id' => $t->id, 'name' => 'Owner', 'email' => "user{$n}@example.test", 'password' => bcrypt('password'),
            'role' => $role, 'is_active' => true, 'email_verified_at' => now(), 'module_access' => null]);
        $s = Storefront::withoutGlobalScope('tenant')->create($storefront + [
            'tenant_id' => $t->id, 'is_enabled' => true, 'whatsapp_number' => '+2348012345678',
            'description' => 'We cut, braid and style hair at home or in our salon.', 'pickup_enabled' => true, 'pickup_address' => '1 Secret Close',
            'directory_opt_in' => true, 'directory_status' => 'approved', 'directory_name' => "Listing {$n}", 'directory_category' => 'beauty',
            'directory_city' => 'Ikeja', 'directory_state' => 'Lagos', 'directory_approved_at' => now(), 'directory_listed_since' => '2026-03-10 09:00:00',
            'directory_terms_accepted_at' => now(), 'directory_items_from' => now()->subDay(),
        ]);
        foreach ($services as $name => $price) {
            StorefrontService::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => $name, 'price' => $price ?? 0,
                'price_on_request' => $price === null, 'is_published' => true]);
        }
        app()->forgetInstance('currentTenant');

        return [$t, $u, $s->refresh()];
    }

    private function orders(Tenant $t, User $u, int $count, string $sale = 'confirmed', ?string $email = null): void
    {
        for ($i = 0; $i < $count; $i++) {
            $ref = 'O' . ++$this->n;
            $so = SalesOrder::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'order_number' => $ref, 'sale_date' => now(), 'status' => $sale, 'payment_method' => 'cash', 'created_by' => $u->id]);
            StorefrontOrder::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'order_number' => $ref, 'customer_name' => 'C', 'customer_email' => $email ?? "c{$this->n}@example.test",
                'customer_phone' => '080', 'status' => 'accepted', 'sales_order_id' => $so->id]);
        }
    }

    private function superadmin(): User
    {
        $t = Tenant::create(['name' => 'Platform', 'slug' => 'platform', 'email' => 'p@example.test', 'tax_category' => 'small', 'annual_turnover' => 0, 'currency' => 'NGN', 'is_active' => true]);

        return User::forceCreate(['tenant_id' => $t->id, 'name' => 'Root', 'email' => 'root@example.test', 'password' => bcrypt('password'),
            'role' => 'admin', 'is_superadmin' => true, 'is_active' => true, 'email_verified_at' => now()]);
    }

    // ── Quick look ───────────────────────────────────────────────────────────

    public function test_quick_look_works_as_a_page_and_as_a_panel(): void
    {
        [$t, , $s] = $this->shop(['delivery_enabled' => true, 'delivery_states' => ['Lagos', 'Ogun']]);

        $this->get(route('directory.show', $s->id))->assertOk()->assertHeader('X-Robots-Tag')
            ->assertSee('<html', false)->assertSee('We cut, braid and style')->assertSee('Haircut')->assertSee('₦3,000')->assertSee('Contact for price')
            ->assertSee('Delivers to Lagos and Ogun')->assertSee('Listing checked by our team')->assertSee('Listed since March 2026')
            ->assertSee('https://wa.me/?text=', false)->assertSee(route('storefront.index', $t->slug));
        $this->get(route('directory.show', ['storefront' => $s->id, 'panel' => 1]))->assertOk()->assertDontSee('<html', false)->assertSee('Haircut');
    }

    public function test_quick_look_404s_unless_the_listing_is_public(): void
    {
        foreach ([['directory_status' => 'pending'], ['directory_status' => 'suspended'], ['directory_opt_in' => false], ['is_enabled' => false]] as $state) {
            [, , $s] = $this->shop($state);
            $this->get(route('directory.show', $s->id))->assertNotFound();
        }
        $this->get('/directory/999999')->assertNotFound();
        $this->get('/directory/99999999999999999999999')->assertNotFound();
    }

    public function test_quick_look_keeps_private_details_and_held_items_out(): void
    {
        [$t, , $s] = $this->shop(['directory_show_whatsapp' => false]);
        StorefrontService::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => 'Tramadol tablets', 'price' => 5, 'is_published' => true]);

        $this->get(route('directory.show', $s->id))->assertOk()
            ->assertDontSee($t->email)->assertDontSee('08011112222')->assertDontSee('1 Secret Close')->assertDontSee('2348012345678')->assertDontSee('Tramadol')
            ->assertSee('Pickup available in Ikeja');

        $s->update(['directory_show_phone' => true, 'directory_show_address' => true]);
        $this->get(route('directory.show', $s->id))->assertSee('08011112222')->assertSee('1 Secret Close');
    }

    public function test_quick_look_escapes_what_owners_type(): void
    {
        [, , $s] = $this->shop(['description' => str_repeat('x', 40) . '<script>alert(1)</script>', 'directory_name' => 'A"><img src=x>']);
        $this->get(route('directory.show', ['storefront' => $s->id, 'panel' => 1]))
            ->assertDontSee('<script>alert(1)', false)->assertDontSee('"><img src=x>', false);
    }

    // ── Trust details ────────────────────────────────────────────────────────

    public function test_order_badge_needs_the_owners_permission_and_twenty_real_orders(): void
    {
        [$t, $u, $s] = $this->shop();
        $this->orders($t, $u, 19);
        $this->orders($t, $u, 5, 'confirmed', 'same@example.test');  // one customer, one day: counts once
        $see = fn () => $this->get(route('directory.show', $s->id));

        $see()->assertDontSee('orders completed');
        $s->update(['directory_show_orders' => true]);
        $see()->assertSee('20+ orders completed');
        $this->get(route('directory.index'))->assertSee('20+ orders completed');
    }

    public function test_unconfirmed_and_cancelled_sales_do_not_count(): void
    {
        [$t, $u, $s] = $this->shop(['directory_show_orders' => true]);
        $this->orders($t, $u, 19);
        $this->orders($t, $u, 5, 'draft');
        $this->orders($t, $u, 5, 'cancelled');

        $this->get(route('directory.show', $s->id))->assertDontSee('orders completed');
    }

    public function test_listed_since_survives_a_re_review_but_not_leaving_the_directory(): void
    {
        Mail::fake();
        [, $u, $s] = $this->shop(['directory_status' => 'pending']);
        $root = $this->superadmin();

        $this->actingAs($root)->post(route('superadmin.directory.approve', $s->id));
        $this->assertSame('2026-03-10', $s->refresh()->directory_listed_since->toDateString());

        app()->forgetInstance('currentTenant');
        $this->actingAs($u)->post(route('storefront.directory.update'), ['directory_opt_in' => 0])->assertSessionHasNoErrors();
        $this->assertNull($s->refresh()->directory_listed_since);

        $s->update(['directory_opt_in' => true, 'directory_status' => 'pending']);
        app()->forgetInstance('currentTenant');
        $this->actingAs($root)->post(route('superadmin.directory.approve', $s->id));
        $this->assertTrue($s->refresh()->directory_listed_since->isToday());
    }

    public function test_editing_a_listing_does_not_make_it_newest(): void
    {
        $this->shop(['directory_name' => 'Old but edited', 'directory_listed_since' => now()->subYear(), 'directory_approved_at' => now()]);
        $this->shop(['directory_name' => 'Really new', 'directory_listed_since' => now()->subDay(), 'directory_approved_at' => now()->subDay()]);

        $this->assertSame(['Really new', 'Old but edited'],
            collect($this->get(route('directory.index', ['sort' => 'newest']))->viewData('cards'))->pluck('name')->all());
    }

    public function test_migration_fills_listed_since_from_the_approval_and_can_run_twice(): void
    {
        [, , $listed] = $this->shop(['directory_listed_since' => null, 'directory_approved_at' => '2026-05-01 08:00:00']);
        [, , $left]   = $this->shop(['directory_listed_since' => null, 'directory_opt_in' => false]);
        $migration = require database_path('migrations/2026_12_28_100000_add_trust_details_to_shop_directory.php');
        $migration->up();
        $migration->up();

        $this->assertSame('2026-05-01', $listed->refresh()->directory_listed_since->toDateString());
        $this->assertNull($left->refresh()->directory_listed_since);
    }

    // ── State + category pages ───────────────────────────────────────────────

    public function test_place_page_lists_one_category_in_one_state(): void
    {
        foreach (range(1, 3) as $i) { $this->shop(); }
        $this->shop(['directory_state' => 'Kano', 'directory_name' => 'Kano Beauty']);
        $this->shop(['directory_category' => 'food', 'directory_name' => 'Lagos Food']);
        $url = route('directory.place', ['lagos', 'beauty']);

        $this->get($url)->assertOk()->assertSee('Beauty &amp; Personal Care shops in Lagos', false)->assertSee('content="index, follow"', false)
            ->assertHeaderMissing('X-Robots-Tag')->assertDontSee('Kano Beauty')->assertDontSee('Lagos Food')
            ->assertSee(route('directory.state', 'lagos'))->assertSee(route('directory.category', 'beauty'));
        $this->get(route('directory.state', 'lagos'))->assertSee($url)->assertSee(route('directory.place', ['lagos', 'food']));
        $this->get(route('directory.category', 'beauty'))->assertSee($url)->assertSee(route('directory.place', ['kano', 'beauty']));
        $this->get(route('sitemap'))->assertSee($url)->assertDontSee(route('directory.place', ['kano', 'beauty']));
    }

    public function test_thin_place_page_is_not_indexed_and_unknown_ones_404(): void
    {
        foreach (range(1, 2) as $i) { $this->shop(); }

        $this->get(route('directory.place', ['lagos', 'beauty']))->assertOk()->assertSee('content="noindex, follow"', false);
        $this->get(route('sitemap'))->assertDontSee('state/lagos/beauty');
        $this->get('/directory/state/lagos/nonsense')->assertNotFound();
        $this->get('/directory/state/atlantis/beauty')->assertNotFound();
    }

    // ── Saved shops ──────────────────────────────────────────────────────────

    public function test_saved_shops_come_back_in_order_without_unlisted_ones(): void
    {
        [, , $a] = $this->shop(['directory_name' => 'First Shop']);
        [, , $b] = $this->shop(['directory_name' => 'Second Shop']);
        [, , $c] = $this->shop(['directory_name' => 'Gone Shop', 'directory_status' => 'suspended']);

        $this->get(route('directory.saved'))->assertOk()->assertSee('kept on this device only')->assertHeader('X-Robots-Tag');
        $this->get(route('directory.saved', ['panel' => 1, 'ids' => "{$b->id},{$c->id},{$a->id}"]))->assertOk()
            ->assertSeeInOrder(['1 saved shop is not listed', 'Second Shop', 'First Shop'])->assertDontSee('Gone Shop');
        $this->get(route('directory.saved', ['panel' => 1, 'ids' => '']))->assertOk()->assertSee('Nothing saved yet');
    }

    public function test_saved_shops_rejects_anything_but_a_list_of_ids(): void
    {
        foreach (['1;drop', '1,,2', 'abc', '99999999999'] as $bad) {
            $this->getJson(route('directory.saved', ['panel' => 1, 'ids' => $bad]))->assertStatus(422);
        }
        $this->get(route('directory.saved', ['panel' => 1, 'ids' => '9999999999']))->assertOk();
    }

    // ── Owner preview and tips ───────────────────────────────────────────────

    public function test_owner_sees_unsaved_changes_in_the_preview_and_nothing_is_saved(): void
    {
        [, $u, $s] = $this->shop(['directory_status' => 'none', 'directory_opt_in' => false, 'directory_items_from' => null]);
        $url = fn (array $q) => route('storefront.directory.preview', $q);

        $this->actingAs($u)->get($url(['directory_name' => 'Brand New <b>Name</b>', 'directory_show_phone' => 1, 'directory_category' => 'food', 'directory_state' => 'Mars']))
            ->assertOk()->assertSee('Brand New Name')->assertSee('08011112222')->assertSee('Food &amp; Beverages in Ikeja, Lagos', false)->assertSee('From ₦3,000');
        $this->actingAs($u)->get($url(['directory_show_items' => 0]))->assertDontSee('From ₦3,000');
        $this->actingAs($u)->get($url(['directory_name' => ['x'], 'directory_category' => ['y']]))->assertOk();

        $this->assertSame($s->directory_name, $s->refresh()->directory_name);
        $this->assertSame('none', $s->directory_status);
    }

    public function test_preview_works_before_a_storefront_exists(): void
    {
        [, $u, $s] = $this->shop([], []);
        $s->delete();
        $this->actingAs($u)->get(route('storefront.directory.preview'))->assertOk()->assertSee('Company 1');
        $this->assertDatabaseCount('storefronts', 0);
    }

    public function test_preview_never_shows_another_companys_items(): void
    {
        [, $u] = $this->shop([], ['Mine' => 10]);
        $this->shop([], ['Theirs' => 5, 'T2' => 6, 'T3' => 7]);
        $this->actingAs($u)->get(route('storefront.directory.preview'))->assertSee('From ₦10')->assertDontSee('₦5');
    }

    public function test_preview_is_refused_to_staff_guests_and_plans_without_a_storefront(): void
    {
        $this->get(route('storefront.directory.preview'))->assertRedirect(route('login'));

        [, $staff] = $this->shop([], [], 'staff');
        $this->actingAs($staff)->get(route('storefront.directory.preview'))->assertRedirect();

        $free = Plan::create(['name' => 'Free', 'slug' => 'free', 'price_monthly' => 0, 'limits' => ['storefront' => false], 'is_active' => true, 'is_public' => true]);
        [, $u] = $this->shop([], [], 'admin', $free);
        $this->actingAs($u)->get(route('storefront.directory.preview'))->assertRedirect();
    }

    public function test_settings_page_offers_the_preview_and_tips_and_saves_the_order_choice(): void
    {
        [, $u, $s] = $this->shop();
        $this->actingAs($u)->get(route('storefront.settings'))->assertOk()
            ->assertSee(route('storefront.directory.preview'))->assertSee('Add photos to 3 services.')->assertSee('Upload your logo.')
            ->assertSee(route('directory.show', $s->id));

        $form = ['directory_opt_in' => 1, 'directory_name' => $s->directory_name, 'directory_category' => 'beauty', 'directory_state' => 'Lagos', 'directory_city' => 'Ikeja'];
        app()->forgetInstance('currentTenant');
        $this->actingAs($u)->post(route('storefront.directory.update'), $form + ['directory_show_orders' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($s->refresh()->directory_show_orders);
        $this->assertSame('approved', $s->directory_status, 'showing orders is not a change that needs review');
    }

    // ── Review page ──────────────────────────────────────────────────────────

    public function test_moderator_reviews_a_pending_shop_as_shoppers_will_see_it(): void
    {
        [$t, , $s] = $this->shop(['directory_status' => 'pending', 'directory_items_from' => null, 'directory_name' => 'Queue Shop']);
        StorefrontService::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => 'Codeine syrup', 'description' => 'Strong stuff', 'price' => 5, 'is_published' => true]);
        AuditLog::record('directory_listing_rejected', $s, [], ['note' => 'Blurry photos'], 'directory', $t->id);
        $root = $this->superadmin();

        $this->actingAs($root)->get(route('superadmin.directory.index'))->assertSee(route('superadmin.directory.review', $s->id));
        $this->actingAs($root)->get(route('superadmin.directory.review', $s->id))->assertOk()
            ->assertSeeInOrder(['Codeine syrup', 'Strong stuff', 'Haircut'])->assertSee('Blurry photos')->assertSee('Approve')->assertSee($t->email);
        $this->actingAs($root)->get(route('superadmin.directory.preview', $s->id))->assertOk()
            ->assertSee('Queue Shop')->assertSee('Haircut')->assertSee('inert', false)->assertDontSee('Codeine')->assertDontSee('1 Secret Close');
    }

    public function test_only_superadmin_can_open_the_review_pages(): void
    {
        [, $u, $s] = $this->shop(['directory_status' => 'pending']);
        foreach (['review', 'preview'] as $page) {
            $this->actingAs($u)->get(route("superadmin.directory.$page", $s->id))->assertStatus(403);
        }
        $this->actingAs($this->superadmin())->get(route('superadmin.directory.review', 999999))->assertNotFound();
    }

    public function test_our_own_frames_are_allowed_by_the_content_policy(): void
    {
        $this->assertContains("'self'", config('csp.directives.frame-src'));
    }
}
