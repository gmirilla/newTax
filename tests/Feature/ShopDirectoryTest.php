<?php

namespace Tests\Feature;

use App\Mail\DirectoryListingDecision;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Storefront;
use App\Models\StorefrontService;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DirectoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ShopDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plan = Plan::create([
            'name' => 'Business', 'slug' => 'business', 'price_monthly' => 25000,
            'limits' => ['storefront' => true], 'is_active' => true, 'is_public' => true,
        ]);
    }

    /** A shop with a complete, approved listing and three published services. */
    private function shop(array $storefront = [], array $tenant = [], int $items = 3, string $role = 'admin'): array
    {
        $this->n++;
        $t = Tenant::create($tenant + [
            'name' => "Shop {$this->n} Ltd", 'slug' => "shop-{$this->n}", 'email' => "owner{$this->n}@example.test",
            'phone' => '08011112222', 'tax_category' => 'small', 'annual_turnover' => 1_000_000, 'currency' => 'NGN',
            'is_active' => true, 'plan_id' => $this->plan->id, 'subscription_status' => 'active',
            'subscription_expires_at' => now()->addYear(),
        ]);
        $u = User::forceCreate([
            'tenant_id' => $t->id, 'name' => 'Owner', 'email' => "user{$this->n}@example.test", 'password' => bcrypt('password'),
            'role' => $role, 'is_active' => true, 'email_verified_at' => now(), 'module_access' => $role === 'staff' ? [] : null,
        ]);
        $s = Storefront::withoutGlobalScope('tenant')->create($storefront + [
            'tenant_id' => $t->id, 'is_enabled' => true, 'whatsapp_number' => '+2348012345678',
            'description' => 'We sell quality goods and services to customers across the city every day.',
            'pickup_enabled' => true, 'pickup_address' => '12 Market Road',
            'directory_opt_in' => true, 'directory_status' => 'approved', 'directory_name' => "Listing {$this->n}",
            'directory_category' => 'food', 'directory_city' => 'Ikeja', 'directory_state' => 'Lagos',
            'directory_approved_at' => now(), 'directory_submitted_at' => now(),
        ]);
        for ($i = 1; $i <= $items; $i++) {
            StorefrontService::withoutGlobalScope('tenant')->create([
                'tenant_id' => $t->id, 'name' => "Service $i", 'price' => 1000, 'is_published' => true,
            ]);
        }
        app()->forgetInstance('currentTenant');

        return [$t, $u, $s];
    }

    private function form(array $over = []): array
    {
        return $over + [
            'directory_opt_in' => 1, 'directory_name' => 'Mama Put Kitchen', 'directory_category' => 'food',
            'directory_state' => 'Lagos', 'directory_city' => 'Yaba', 'accept_terms' => 1,
        ];
    }

    private function names($response): array
    {
        return collect($response->viewData('cards'))->pluck('name')->all();
    }

    // ── Public listing / visibility ───────────────────────────────────────────

    public function test_public_directory_lists_approved_shops(): void
    {
        [, , $s] = $this->shop();
        $this->get(route('directory.index'))->assertOk()->assertSee($s->directory_name);
    }

    public function test_visibility_matrix_hides_ineligible_shops(): void
    {
        $this->shop(['directory_name' => 'Visible One']);
        $this->shop(['directory_status' => 'pending', 'directory_name' => 'Pending One']);
        $this->shop(['directory_status' => 'suspended', 'directory_name' => 'Suspended One']);
        $this->shop(['directory_opt_in' => false, 'directory_name' => 'OptedOut One']);
        $this->shop(['is_enabled' => false, 'directory_name' => 'ShopOff One']);
        $this->shop(['directory_name' => 'Inactive One'], ['is_active' => false]);
        $this->shop(['directory_name' => 'Expired One'], ['subscription_expires_at' => now()->subDays(30)]);
        $this->shop(['directory_name' => 'FewItems One'], [], 2);
        $free = Plan::create(['name' => 'Free', 'slug' => 'free', 'price_monthly' => 0, 'limits' => ['storefront' => false], 'is_active' => true, 'is_public' => true]);
        $this->shop(['directory_name' => 'FreePlan One'], ['plan_id' => $free->id]);
        $this->shop(['directory_name' => 'Grace One'], ['subscription_expires_at' => now()->subDays(3), 'subscription_status' => 'suspended']);

        $names = $this->names($this->get(route('directory.index')));

        sort($names);
        $this->assertSame(['Grace One', 'Visible One'], $names);
    }

    public function test_item_threshold_boundary_two_vs_three(): void
    {
        $this->shop(['directory_name' => 'Two Items'], [], 2);
        $this->shop(['directory_name' => 'Three Items'], [], 3);

        $this->assertSame(['Three Items'], $this->names($this->get(route('directory.index'))));
    }

    public function test_unpublished_and_deleted_services_do_not_count(): void
    {
        [$t] = $this->shop(['directory_name' => 'Edge Shop'], [], 3);
        StorefrontService::withoutGlobalScope('tenant')->where('tenant_id', $t->id)->first()->update(['is_published' => false]);

        $this->assertSame([], $this->names($this->get(route('directory.index'))));
    }

    public function test_cards_leak_nothing_beyond_the_whitelist(): void
    {
        [$t] = $this->shop(['directory_show_phone' => false, 'directory_show_address' => false]);
        $html = $this->get(route('directory.index'))->getContent();

        $this->assertStringNotContainsString($t->email, $html);
        $this->assertStringNotContainsString('08011112222', $html);
        $this->assertStringNotContainsString('12 Market Road', $html);
        $this->assertStringContainsString('wa.me/2348012345678', $html);
    }

    public function test_phone_and_address_show_only_when_owner_opts_in(): void
    {
        $this->shop(['directory_show_phone' => true, 'directory_show_address' => true]);
        $this->get(route('directory.index'))->assertSee('08011112222')->assertSee('12 Market Road');
    }

    public function test_whatsapp_can_be_hidden(): void
    {
        $this->shop(['directory_show_whatsapp' => false]);
        $this->get(route('directory.index'))->assertDontSee('wa.me');
    }

    public function test_search_filters_by_text_state_and_category(): void
    {
        $this->shop(['directory_name' => 'Bola Bakery', 'directory_keywords' => 'cakes, bread']);
        $this->shop(['directory_name' => 'Abuja Gadgets', 'directory_state' => 'FCT', 'directory_city' => 'Wuse', 'directory_category' => 'electronics']);

        $this->assertSame(['Bola Bakery'], $this->names($this->get(route('directory.index', ['q' => 'BREAD']))));
        $this->assertSame(['Abuja Gadgets'], $this->names($this->get(route('directory.index', ['state' => 'FCT']))));
        $this->assertSame(['Abuja Gadgets'], $this->names($this->get(route('directory.index', ['category' => 'electronics']))));
        $this->assertSame(['Abuja Gadgets'], $this->names($this->get(route('directory.index', ['q' => 'Gadgets']))));
    }

    public function test_search_wildcards_are_literal(): void
    {
        $this->shop(['directory_name' => 'Plain Shop']);

        $this->assertSame([], $this->names($this->get(route('directory.index', ['q' => '%']))));
        $this->assertSame([], $this->names($this->get(route('directory.index', ['q' => '_']))));
    }

    public function test_filtered_pages_are_noindex_and_plain_page_is_indexable(): void
    {
        $this->shop();
        $this->get(route('directory.index'))->assertSee('content="index, follow"', false)->assertHeaderMissing('X-Robots-Tag');
        $this->get(route('directory.index', ['q' => 'x']))->assertSee('content="noindex, follow"', false);
    }

    public function test_sitemap_lists_directory_only_when_there_are_listings(): void
    {
        $this->get(route('sitemap'))->assertDontSee(route('directory.index'));
        $this->shop();
        $this->get(route('sitemap'))->assertSee(route('directory.index'));
    }

    public function test_home_page_and_navbar_link_to_the_directory(): void
    {
        $html = $this->get(route('home'))->assertOk()->assertSee('Get found by new customers')->getContent();

        $this->assertGreaterThanOrEqual(3, substr_count($html, route('directory.index')));
        $this->get(route('marketing.pricing'))->assertSee('Shop Directory');
    }

    // ── State / category landing pages ───────────────────────────────────────

    public function test_state_page_lists_only_that_state_and_is_indexable_when_thick(): void
    {
        foreach (range(1, 3) as $i) { $this->shop(['directory_state' => 'Lagos']); }
        [, , $abuja] = $this->shop(['directory_state' => 'FCT', 'directory_city' => 'Garki']);

        $r = $this->get(route('directory.state', 'lagos'))->assertOk()
            ->assertSee('Online shops and services in Lagos')->assertSee('content="index, follow"', false);
        $this->assertCount(3, $this->names($r));
        $this->assertNotContains($abuja->directory_name, $this->names($r));
    }

    public function test_thin_state_page_is_noindex_and_missing_from_sitemap(): void
    {
        foreach (range(1, 2) as $i) { $this->shop(['directory_state' => 'Lagos']); }

        $this->get(route('directory.state', 'lagos'))->assertOk()->assertSee('content="noindex, follow"', false);
        $this->get(route('sitemap'))->assertDontSee(route('directory.state', 'lagos'));

        $this->shop(['directory_state' => 'Lagos']);
        $this->get(route('sitemap'))->assertSee(route('directory.state', 'lagos'));
    }

    public function test_multi_word_state_slug_and_unknown_slug(): void
    {
        $this->shop(['directory_state' => 'Akwa Ibom']);
        $this->get(route('directory.state', 'akwa-ibom'))->assertOk()->assertSee('Akwa Ibom');
        $this->get('/directory/state/atlantis')->assertNotFound();
        $this->get('/directory/state/AKWA-IBOM')->assertNotFound();
    }

    public function test_category_page_filters_and_sitemap_boundary(): void
    {
        foreach (range(1, 3) as $i) { $this->shop(['directory_category' => 'fashion']); }
        $this->shop(['directory_category' => 'food']);

        $r = $this->get(route('directory.category', 'fashion'))->assertOk()
            ->assertSee('Fashion &amp; Clothing shops in Nigeria', false)->assertSee('content="index, follow"', false);
        $this->assertCount(3, $this->names($r));

        $this->get(route('directory.category', 'food'))->assertSee('content="noindex, follow"', false);
        $this->get(route('sitemap'))->assertSee(route('directory.category', 'fashion'))
            ->assertDontSee(route('directory.category', 'food'));
        $this->get('/directory/category/nonsense')->assertNotFound();
    }

    public function test_landing_pages_hide_ineligible_shops_and_second_page_is_noindex(): void
    {
        foreach (range(1, 13) as $i) { $this->shop(['directory_state' => 'Lagos']); }
        $this->shop(['directory_state' => 'Lagos', 'directory_status' => 'suspended']);

        $this->assertSame(13, $this->get(route('directory.state', 'lagos'))->viewData('listings')->total());
        $this->get(route('directory.state', ['slug' => 'lagos', 'page' => 2]))->assertSee('content="noindex, follow"', false);
    }

    public function test_directory_links_to_populated_landing_pages_only(): void
    {
        $this->shop(['directory_state' => 'Lagos', 'directory_category' => 'food']);
        $this->get(route('directory.index'))
            ->assertSee(route('directory.state', 'lagos'))->assertSee(route('directory.category', 'food'))
            ->assertDontSee(route('directory.state', 'kano'))->assertDontSee(route('directory.category', 'fashion'));
    }

    // ── Badge on the shop's own pages ────────────────────────────────────────

    public function test_live_shop_shows_directory_badge_linking_back(): void
    {
        [$t] = $this->shop(['directory_state' => 'Lagos']);

        $this->get(route('storefront.index', $t->slug))->assertOk()
            ->assertSee('Listed in the AccountTaxNG Shop Directory')
            ->assertSee(route('directory.index'))->assertSee(route('directory.state', 'lagos'));
    }

    public function test_badge_is_hidden_unless_listing_is_publicly_visible(): void
    {
        foreach (['pending', 'rejected', 'suspended', 'none'] as $status) {
            [$t] = $this->shop(['directory_status' => $status]);
            $this->get(route('storefront.index', $t->slug))->assertOk()->assertDontSee('Listed in the AccountTaxNG Shop Directory');
        }

        [$t] = $this->shop(['directory_opt_in' => false]);
        $this->get(route('storefront.index', $t->slug))->assertDontSee('Listed in the AccountTaxNG Shop Directory');

        [$t] = $this->shop([], [], 2);   // below the item threshold
        $this->get(route('storefront.index', $t->slug))->assertDontSee('Listed in the AccountTaxNG Shop Directory');
    }

    public function test_badge_disappears_when_a_listing_is_suspended(): void
    {
        [$t, , $s] = $this->shop();
        $this->get(route('storefront.index', $t->slug))->assertSee('Listed in the AccountTaxNG Shop Directory');

        $s->forceFill(['directory_status' => 'suspended'])->save();
        app()->forgetInstance('currentTenant');
        $this->get(route('storefront.index', $t->slug))->assertDontSee('Listed in the AccountTaxNG Shop Directory');
    }

    // ── Eligibility ──────────────────────────────────────────────────────────

    public function test_description_length_boundary_39_vs_40(): void
    {
        [$t, , $s] = $this->shop();
        $svc = app(DirectoryService::class);

        $s->description = str_repeat('a', 39);
        $this->assertArrayHasKey('description', $svc->missing($t, $s));
        $s->description = str_repeat('a', 40);
        $this->assertArrayNotHasKey('description', $svc->missing($t, $s));
    }

    public function test_missing_lists_every_gap(): void
    {
        [$t, , $s] = $this->shop([], [], 0);
        $s->forceFill(['directory_name' => null, 'directory_category' => null, 'directory_city' => null, 'whatsapp_number' => null, 'is_enabled' => false]);

        $this->assertEqualsCanonicalizing(
            ['storefront', 'directory_name', 'directory_location', 'directory_category', 'contact', 'items'],
            array_keys(app(DirectoryService::class)->missing($t, $s))
        );
    }

    // ── Owner flow ───────────────────────────────────────────────────────────

    public function test_opt_in_submits_listing_for_review(): void
    {
        [, $u, $s] = $this->shop(['directory_opt_in' => false, 'directory_status' => 'none', 'directory_name' => null, 'directory_category' => null, 'directory_city' => null, 'directory_state' => null]);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form())->assertSessionHasNoErrors();

        $s->refresh();
        $this->assertTrue($s->directory_opt_in);
        $this->assertSame('pending', $s->directory_status);
        $this->assertNotNull($s->directory_terms_accepted_at);
        $this->assertNotNull($s->directory_submitted_at);
        $this->assertSame([], $this->names($this->get(route('directory.index'))), 'pending shops are never public');
        $this->assertDatabaseHas('audit_logs', ['event' => 'directory_listing_updated']);
    }

    public function test_incomplete_shop_cannot_be_submitted_and_is_not_left_opted_in(): void
    {
        [, $u, $s] = $this->shop(['directory_opt_in' => false, 'directory_status' => 'none'], [], 1);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form())->assertSessionHasErrors('directory');

        $s->refresh();
        $this->assertFalse($s->directory_opt_in);
        $this->assertSame('none', $s->directory_status);
        $this->assertSame('Mama Put Kitchen', $s->directory_name, 'draft is kept');
    }

    public function test_terms_are_required_the_first_time(): void
    {
        [, $u] = $this->shop(['directory_opt_in' => false, 'directory_status' => 'none']);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form(['accept_terms' => 0]))->assertSessionHasErrors('directory');
    }

    public function test_material_edit_on_live_listing_returns_it_to_review(): void
    {
        [, $u, $s] = $this->shop(['directory_terms_accepted_at' => now()]);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form(['directory_name' => 'Brand New Name']));

        $this->assertSame('pending', $s->refresh()->directory_status);
        $this->assertSame([], $this->names($this->get(route('directory.index'))));
    }

    public function test_non_material_edit_keeps_listing_live(): void
    {
        [, $u, $s] = $this->shop(['directory_terms_accepted_at' => now(), 'directory_name' => 'Same Name', 'directory_category' => 'food']);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form([
            'directory_name' => 'Same Name', 'directory_city' => 'Surulere', 'directory_show_phone' => 1,
        ]));

        $this->assertSame('approved', $s->refresh()->directory_status);
        $this->assertSame('Surulere', $s->directory_city);
    }

    public function test_changing_shop_description_on_live_listing_returns_it_to_review(): void
    {
        [, $u, $s] = $this->shop(['directory_terms_accepted_at' => now()]);

        $this->actingAs($u)->post(route('storefront.settings.update'), [
            'is_enabled' => 1, 'vat_applicable' => 1, 'pickup_enabled' => 1, 'delivery_enabled' => 1,
            'pickup_address' => '12 Market Road', 'whatsapp_number' => '+2348012345678',
            'description' => 'A completely different description of the shop for review purposes.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('pending', $s->refresh()->directory_status);
    }

    public function test_opt_out_removes_listing_immediately(): void
    {
        [, $u, $s] = $this->shop();

        $this->actingAs($u)->post(route('storefront.directory.update'), ['directory_opt_in' => 0]);

        $this->assertFalse($s->refresh()->directory_opt_in);
        $this->assertSame('none', $s->directory_status);
        $this->assertSame([], $this->names($this->get(route('directory.index'))));
    }

    public function test_suspended_shop_cannot_resubmit_by_opting_out_and_in(): void
    {
        [, $u, $s] = $this->shop(['directory_status' => 'suspended', 'directory_terms_accepted_at' => now()]);

        $this->actingAs($u)->post(route('storefront.directory.update'), ['directory_opt_in' => 0]);
        $this->assertSame('suspended', $s->refresh()->directory_status);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form())->assertSessionHasErrors('directory');
        $this->assertSame('suspended', $s->refresh()->directory_status);
    }

    public function test_staff_cannot_change_directory_settings(): void
    {
        [, $u, $s] = $this->shop([], [], 3, 'staff');

        $this->actingAs($u)->post(route('storefront.directory.update'), ['directory_opt_in' => 0])->assertRedirect();
        $this->assertTrue($s->refresh()->directory_opt_in);
    }

    public function test_directory_settings_blocked_without_storefront_plan(): void
    {
        $free = Plan::create(['name' => 'Free', 'slug' => 'free', 'price_monthly' => 0, 'limits' => ['storefront' => false], 'is_active' => true, 'is_public' => true]);
        [, $u, $s] = $this->shop(['directory_opt_in' => false, 'directory_status' => 'none'], ['plan_id' => $free->id]);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form())->assertRedirect();
        $this->assertFalse($s->refresh()->directory_opt_in);
    }

    public function test_settings_page_shows_directory_card(): void
    {
        [, $u] = $this->shop();
        $this->actingAs($u)->get(route('storefront.settings'))->assertOk()->assertSee('Shop Directory');
    }

    public function test_html_in_text_fields_is_stripped(): void
    {
        [, $u, $s] = $this->shop(['directory_opt_in' => false, 'directory_status' => 'none']);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form(['directory_name' => '<script>alert(1)</script>Safe Shop']));

        $this->assertStringNotContainsString('<script>', $s->refresh()->directory_name);
    }

    // ── Reports ──────────────────────────────────────────────────────────────

    private function report(int $id, string $ip, array $over = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('directory.report.store', $id), $over + ['reason' => 'scam', 'details' => 'Took my money']);
    }

    public function test_report_form_is_shown_for_a_live_listing_and_card_links_to_it(): void
    {
        [, , $s] = $this->shop();

        $this->get(route('directory.index'))->assertSee(route('directory.report', $s->id));
        $this->get(route('directory.report', $s->id))->assertOk()->assertSee('Report this listing')->assertSee('noindex', false);
    }

    public function test_report_page_404s_for_listings_that_are_not_public(): void
    {
        [, , $pending] = $this->shop(['directory_status' => 'pending']);
        [, , $suspended] = $this->shop(['directory_status' => 'suspended']);

        $this->get(route('directory.report', $pending->id))->assertNotFound();
        $this->post(route('directory.report.store', $suspended->id), ['reason' => 'scam'])->assertNotFound();
    }

    public function test_a_report_is_stored_without_the_reporters_ip(): void
    {
        [, , $s] = $this->shop();

        $this->report($s->id, '10.0.0.1')->assertRedirect(route('directory.index'))->assertSessionHas('success');

        $row = \App\Models\DirectoryReport::firstOrFail();
        $this->assertSame('scam', $row->reason);
        $this->assertSame('open', $row->status);
        $this->assertStringNotContainsString('10.0.0.1', json_encode($row->getAttributes()));
        $this->assertSame('approved', $s->refresh()->directory_status, 'one report does not hide a listing');
    }

    public function test_the_same_person_counts_once(): void
    {
        [, , $s] = $this->shop();

        $this->report($s->id, '10.0.0.1');
        $this->report($s->id, '10.0.0.1');
        $this->report($s->id, '10.0.0.1');

        $this->assertSame(1, \App\Models\DirectoryReport::count());
        $this->assertSame('approved', $s->refresh()->directory_status);
    }

    public function test_three_different_reporters_suspend_the_listing_and_notify_the_owner(): void
    {
        Mail::fake();
        [$t, , $s] = $this->shop();

        $this->report($s->id, '10.0.0.1');
        $this->report($s->id, '10.0.0.2');
        $this->assertSame('approved', $s->refresh()->directory_status, 'two reports is below the threshold');
        $this->report($s->id, '10.0.0.3');

        $this->assertSame('suspended', $s->refresh()->directory_status);
        $this->assertSame([], $this->names($this->get(route('directory.index'))));
        Mail::assertSent(DirectoryListingDecision::class, fn ($m) => $m->hasTo($t->email) && $m->event === 'directory_listing_suspended');

        $log = AuditLog::where('event', 'directory_listing_auto_suspended')->firstOrFail();
        $this->assertNull($log->tenant_id, 'not visible in the shop owner\'s activity log');
        $this->assertNull($log->ip_address);
    }

    public function test_report_validation_and_honeypot(): void
    {
        [, , $s] = $this->shop();

        $this->report($s->id, '10.0.0.1', ['reason' => 'nonsense'])->assertSessionHasErrors('reason');
        $this->report($s->id, '10.0.0.1', ['website' => 'http://spam.test'])->assertSessionHasErrors('website');
        $this->assertSame(0, \App\Models\DirectoryReport::count());
    }

    public function test_moderator_sees_open_reports_and_reinstating_dismisses_them(): void
    {
        Mail::fake();
        [, , $s] = $this->shop();
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
            $this->report($s->id, $ip);
        }
        $admin = $this->superadmin();

        $this->actingAs($admin)->get(route('superadmin.directory.index', ['tab' => 'suspended']))
            ->assertOk()->assertSee('3 open reports')->assertSee('Took my money');

        $this->actingAs($admin)->post(route('superadmin.directory.reinstate', $s->id));
        $this->assertSame(3, \App\Models\DirectoryReport::where('status', 'dismissed')->count());

        // Dismissed reports do not count towards the next suspension.
        $this->report($s->id, '10.0.0.4');
        $this->assertSame('approved', $s->refresh()->directory_status);
    }

    public function test_robots_txt_hides_the_report_pages(): void
    {
        $this->get(route('robots'))->assertSee('Disallow: /directory/*/report');
    }

    // ── Moderation ───────────────────────────────────────────────────────────

    private function superadmin(): User
    {
        $t = Tenant::create([
            'name' => 'Platform', 'slug' => 'platform', 'email' => 'p@example.test', 'tax_category' => 'small',
            'annual_turnover' => 0, 'currency' => 'NGN', 'is_active' => true,
        ]);

        return User::forceCreate([
            'tenant_id' => $t->id, 'name' => 'Root', 'email' => 'root@example.test', 'password' => bcrypt('password'),
            'role' => 'admin', 'is_active' => true, 'is_superadmin' => true, 'email_verified_at' => now(),
        ]);
    }

    public function test_only_superadmin_can_moderate(): void
    {
        [, $u, $s] = $this->shop(['directory_status' => 'pending']);

        $this->actingAs($u)->get(route('superadmin.directory.index'))->assertStatus(403);
        $this->actingAs($u)->post(route('superadmin.directory.approve', $s->id))->assertStatus(403);
        $this->assertSame('pending', $s->refresh()->directory_status);
    }

    public function test_superadmin_sees_queue(): void
    {
        $this->shop(['directory_status' => 'pending', 'directory_name' => 'Queue Shop']);
        $this->actingAs($this->superadmin())->get(route('superadmin.directory.index'))->assertOk()->assertSee('Queue Shop');
    }

    public function test_approve_publishes_audits_and_emails(): void
    {
        Mail::fake();
        [$t, , $s] = $this->shop(['directory_status' => 'pending', 'directory_approved_at' => null]);
        $admin = $this->superadmin();

        $this->actingAs($admin)->post(route('superadmin.directory.approve', $s->id))->assertSessionHasNoErrors();

        $s->refresh();
        $this->assertSame('approved', $s->directory_status);
        $this->assertNotNull($s->directory_approved_at);
        $this->assertSame($admin->id, (int) $s->directory_reviewed_by);
        $this->assertCount(1, $this->names($this->get(route('directory.index'))));
        $this->assertDatabaseHas('audit_logs', ['event' => 'directory_listing_approved', 'tenant_id' => $t->id]);
        Mail::assertSent(DirectoryListingDecision::class, fn ($m) => $m->hasTo($t->email) && $m->event === 'directory_listing_approved');
    }

    public function test_reject_requires_a_reason_and_notifies(): void
    {
        Mail::fake();
        [$t, , $s] = $this->shop(['directory_status' => 'pending']);
        $admin = $this->superadmin();

        $this->actingAs($admin)->post(route('superadmin.directory.reject', $s->id), [])->assertSessionHasErrors('note');
        $this->assertSame('pending', $s->refresh()->directory_status);

        $this->actingAs($admin)->post(route('superadmin.directory.reject', $s->id), ['note' => 'Please add real photos.']);
        $this->assertSame('rejected', $s->refresh()->directory_status);
        $this->assertSame('Please add real photos.', $s->directory_review_note);
        Mail::assertSent(DirectoryListingDecision::class, fn ($m) => $m->event === 'directory_listing_rejected' && $m->note === 'Please add real photos.');
    }

    public function test_rejected_shop_can_fix_and_resubmit(): void
    {
        [, $u, $s] = $this->shop(['directory_status' => 'rejected', 'directory_terms_accepted_at' => now()]);

        $this->actingAs($u)->post(route('storefront.directory.update'), $this->form());

        $this->assertSame('pending', $s->refresh()->directory_status);
    }

    public function test_suspend_hides_listing_and_reinstate_restores_it(): void
    {
        Mail::fake();
        [, , $s] = $this->shop();
        $admin = $this->superadmin();

        $this->actingAs($admin)->post(route('superadmin.directory.suspend', $s->id), ['note' => 'Complaint received'])->assertSessionHasNoErrors();
        $this->assertSame([], $this->names($this->get(route('directory.index'))));
        Mail::assertSent(DirectoryListingDecision::class, fn ($m) => $m->event === 'directory_listing_suspended');

        $this->actingAs($admin)->post(route('superadmin.directory.reinstate', $s->id));
        $this->assertSame('approved', $s->refresh()->directory_status);
        $this->assertCount(1, $this->names($this->get(route('directory.index'))));
    }

    public function test_invalid_transitions_are_refused(): void
    {
        [, , $live] = $this->shop();
        [, , $pending] = $this->shop(['directory_status' => 'pending']);
        $admin = $this->superadmin();

        $this->actingAs($admin)->post(route('superadmin.directory.approve', $live->id))->assertStatus(422);
        $this->actingAs($admin)->post(route('superadmin.directory.suspend', $pending->id), ['note' => 'x'])->assertStatus(422);
        $this->actingAs($admin)->post(route('superadmin.directory.reinstate', $live->id))->assertStatus(422);
    }
}
