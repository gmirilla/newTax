<?php

namespace Tests\Feature;

use App\Mail\ReviewRequest;
use App\Models\AuditLog;
use App\Models\DirectoryFeature;
use App\Models\DirectoryReport;
use App\Models\DirectoryReview;
use App\Models\Plan;
use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Models\StorefrontOrder;
use App\Models\StorefrontService;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DirectoryFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Stats, ranking, automatic approval, reviews and sponsored places. */
class ShopDirectoryGrowthTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['paystack.secret_key' => 'sk_test_x']);
        $this->plan = Plan::create(['name' => 'Business', 'slug' => 'business', 'price_monthly' => 25000,
            'limits' => ['storefront' => true, 'inventory' => true], 'is_active' => true, 'is_public' => true]);
    }

    private function shop(array $storefront = [], array $services = ['Haircut' => 3000, 'Braiding' => 9000, 'Shave' => 1000], string $role = 'admin', ?Plan $plan = null): array
    {
        $n = ++$this->n;
        $t = Tenant::create(['name' => "Company {$n}", 'slug' => "shop-{$n}", 'email' => "owner{$n}@example.test", 'tax_category' => 'small',
            'annual_turnover' => 1_000_000, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => ($plan ?? $this->plan)->id,
            'subscription_status' => 'active', 'subscription_expires_at' => '2027-06-30 00:00:00']);
        $u = User::forceCreate(['tenant_id' => $t->id, 'name' => 'Owner', 'email' => "user{$n}@example.test", 'password' => bcrypt('password'),
            'role' => $role, 'is_active' => true, 'email_verified_at' => now()]);
        $s = Storefront::withoutGlobalScope('tenant')->create($storefront + [
            'tenant_id' => $t->id, 'is_enabled' => true, 'whatsapp_number' => '+2348012345678',
            'description' => 'We cut, braid and style hair at home or in our salon.', 'pickup_enabled' => true, 'pickup_address' => 'x',
            'directory_opt_in' => true, 'directory_status' => 'approved', 'directory_name' => "Listing {$n}", 'directory_category' => 'beauty',
            'directory_city' => 'Ikeja', 'directory_state' => 'Lagos', 'directory_approved_at' => now()->subDays(60), 'directory_listed_since' => now()->subDays(60),
            'directory_terms_accepted_at' => now(), 'directory_items_from' => now()->subDay(), 'directory_show_reviews' => true, 'directory_reviewed_by' => $u->id,
        ]);
        foreach ($services as $name => $price) {
            StorefrontService::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => $name, 'price' => $price, 'is_published' => true]);
        }
        app()->forgetInstance('currentTenant');

        return [$t, $u, $s->refresh()];
    }

    private function order(Tenant $t, User $u, array $over = [], string $sale = 'confirmed'): StorefrontOrder
    {
        $ref = 'O' . ++$this->n;
        $so  = SalesOrder::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'order_number' => $ref, 'sale_date' => now(), 'status' => $sale, 'payment_method' => 'cash', 'created_by' => $u->id]);

        return StorefrontOrder::withoutGlobalScope('tenant')->create($over + ['tenant_id' => $t->id, 'order_number' => $ref, 'customer_name' => 'Ada Obi',
            'customer_email' => "c{$this->n}@example.test", 'customer_phone' => '080', 'status' => 'accepted', 'sales_order_id' => $so->id]);
    }

    private function review(Storefront $s, StorefrontOrder $o, int $rating, string $status = 'published', string $body = 'Fine work'): DirectoryReview
    {
        return DirectoryReview::create(['storefront_id' => $s->id, 'storefront_order_id' => $o->id, 'customer_hash' => DirectoryReview::customerHash($o->customer_email),
            'author' => 'Ada O.', 'rating' => $rating, 'body' => $body, 'status' => $status, 'published_at' => $status === 'published' ? now() : null]);
    }

    private function superadmin(): User
    {
        $t = Tenant::create(['name' => 'Platform', 'slug' => 'platform', 'email' => 'p@example.test', 'tax_category' => 'small', 'annual_turnover' => 0, 'currency' => 'NGN', 'is_active' => true]);

        return User::forceCreate(['tenant_id' => $t->id, 'name' => 'Root', 'email' => 'root@example.test', 'password' => bcrypt('password'),
            'role' => 'admin', 'is_superadmin' => true, 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function as(User $u): static
    {
        app()->forgetInstance('currentTenant');

        return $this->actingAs($u->fresh());
    }

    private function stat(Storefront $s, string $kind): int
    {
        return (int) DB::table('directory_stats')->where('storefront_id', $s->id)->sum($kind);
    }

    // ── Stats ────────────────────────────────────────────────────────────────

    public function test_views_looks_and_clicks_add_up_in_one_row_a_day(): void
    {
        [, , $a] = $this->shop();
        [, , $b] = $this->shop();

        $this->get(route('directory.index'));
        $this->get(route('directory.index'));
        $this->get(route('directory.show', $a->id));
        $this->post(route('directory.hit'), ['shop' => $a->id, 'kind' => 'visits'])->assertNoContent();
        $this->post(route('directory.hit'), ['shop' => $a->id, 'kind' => 'whatsapp'])->assertNoContent();

        $this->assertSame([2, 1, 1, 1], [$this->stat($a, 'views'), $this->stat($a, 'looks'), $this->stat($a, 'visits'), $this->stat($a, 'whatsapp')]);
        $this->assertSame([2, 0], [$this->stat($b, 'views'), $this->stat($b, 'looks')]);
        $this->assertSame(1, DB::table('directory_stats')->where('storefront_id', $a->id)->count());
    }

    public function test_crawlers_owners_and_staff_of_the_platform_are_not_counted(): void
    {
        [, $u, $s] = $this->shop();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get(route('directory.show', $s->id));
        $this->withHeader('User-Agent', 'Mozilla/5.0');
        $this->as($u)->get(route('directory.show', $s->id));
        $this->as($this->superadmin())->get(route('directory.show', $s->id));
        $this->assertSame(0, $this->stat($s, 'looks'));

        [, $other] = $this->shop();
        $this->as($other)->get(route('directory.show', $s->id));
        $this->assertSame(1, $this->stat($s, 'looks'));
    }

    public function test_hits_are_checked(): void
    {
        [, , $hidden] = $this->shop(['directory_status' => 'suspended']);
        $this->postJson(route('directory.hit'), ['shop' => $hidden->id, 'kind' => 'visits'])->assertNoContent();
        $this->postJson(route('directory.hit'), ['shop' => 999999, 'kind' => 'visits'])->assertNoContent();
        $this->postJson(route('directory.hit'), ['shop' => $hidden->id, 'kind' => 'views'])->assertStatus(422);
        $this->postJson(route('directory.hit'), ['shop' => 'x', 'kind' => 'visits'])->assertStatus(422);
        $this->assertDatabaseCount('directory_stats', 0);
    }

    public function test_owner_sees_only_their_own_numbers(): void
    {
        [, $u, $s] = $this->shop();
        [, , $other] = $this->shop();
        DB::table('directory_stats')->insert([
            ['storefront_id' => $s->id, 'day' => now()->toDateString(), 'visits' => 7],
            ['storefront_id' => $s->id, 'day' => now()->subDays(29)->toDateString(), 'visits' => 10],
            ['storefront_id' => $s->id, 'day' => now()->subDays(30)->toDateString(), 'visits' => 100],
            ['storefront_id' => $other->id, 'day' => now()->toDateString(), 'visits' => 999],
        ]);

        $r = $this->as($u)->get(route('storefront.directory.results'))->assertOk()->assertDontSee('999');
        $this->assertSame(17, $r->viewData('stats')['totals']['visits']);
        $this->assertSame(100, $r->viewData('stats')['before']['visits']);
        $this->assertCount(30, $r->viewData('stats')['days']);
    }

    public function test_results_page_is_refused_to_staff_guests_and_plans_without_a_storefront(): void
    {
        $this->get(route('storefront.directory.results'))->assertRedirect(route('login'));
        [, $staff] = $this->shop([], [], 'staff');
        $this->as($staff)->get(route('storefront.directory.results'))->assertRedirect();
        $free = Plan::create(['name' => 'Free', 'slug' => 'free', 'price_monthly' => 0, 'limits' => ['storefront' => false], 'is_active' => true, 'is_public' => true]);
        [, $u] = $this->shop([], [], 'admin', $free);
        $this->as($u)->get(route('storefront.directory.results'))->assertRedirect();
    }

    // ── Ranking ──────────────────────────────────────────────────────────────

    private function names(array $q = []): array
    {
        return collect($this->get(route('directory.index', $q))->viewData('cards'))->pluck('name')->all();
    }

    public function test_match_beats_rank_and_rank_beats_rotation(): void
    {
        $this->shop(['directory_name' => 'Bare', 'directory_rank' => 0]);
        $this->shop(['directory_name' => 'Full', 'directory_rank' => 2]);
        $this->shop(['directory_name' => 'Middle', 'directory_rank' => 1]);
        $this->assertSame(['Full', 'Middle', 'Bare'], $this->names());

        $this->shop(['directory_name' => 'Wigs Palace', 'directory_rank' => 0]);
        $this->shop(['directory_name' => 'Sells it', 'directory_rank' => 0], ['Human hair wigs' => 5, 'b' => 1, 'c' => 1]);
        $this->assertSame(['Wigs Palace', 'Sells it'], $this->names(['q' => 'wigs']));
    }

    public function test_a_big_shop_cannot_fill_the_item_results(): void
    {
        $this->shop(['directory_name' => 'Big'], collect(range(1, 40))->mapWithKeys(fn ($i) => ["Thing $i" => $i])->all());
        $this->shop(['directory_name' => 'Small'], ['One' => 1, 'Two' => 2, 'Three' => 3]);

        $shops = collect($this->get(route('directory.index', ['view' => 'items']))->viewData('itemCards'))->pluck('shop');
        $this->assertSame(3, $shops->take(6)->filter(fn ($s) => $s === 'Small')->count());
        $this->get(route('directory.index', ['view' => 'items', 'q' => 'thing']))->assertOk();
    }

    public function test_nightly_command_regroups_shops_and_clears_old_records(): void
    {
        [, , $s] = $this->shop(['directory_rank' => 2]);
        $touched = $s->updated_at;
        DB::table('directory_stats')->insert([['storefront_id' => $s->id, 'day' => now()->subMonths(14)->toDateString()], ['storefront_id' => $s->id, 'day' => now()->toDateString()]]);

        $this->artisan('directory:refresh-ranking')->assertSuccessful();

        $this->assertSame(0, (int) $s->refresh()->directory_rank, 'no logo, photos, tagline or delivery');
        $this->assertEquals($touched, $s->updated_at);
        $this->assertDatabaseCount('directory_stats', 1);
    }

    // ── Automatic approval ───────────────────────────────────────────────────

    private function trusted(array $storefront = []): array
    {
        [$t, $u, $s] = $this->shop($storefront);
        foreach (range(1, 5) as $i) { $this->order($t, $u); }

        return [$t, $u, $s];
    }

    private function edit(User $u, Storefront $s, array $over = []): string
    {
        $this->as($u)->post(route('storefront.directory.update'), $over + ['directory_opt_in' => 1, 'directory_name' => $s->directory_name, 'directory_category' => 'beauty',
            'directory_state' => 'Lagos', 'directory_city' => 'Ikeja', 'directory_tagline' => 'Hair done well'])->assertSessionHasNoErrors();

        return $s->refresh()->directory_status;
    }

    public function test_a_trusted_shops_edit_stays_live_and_is_listed_for_a_later_check(): void
    {
        [, $u, $s] = $this->trusted();
        $this->assertSame('approved', $this->edit($u, $s));
        $this->assertNotNull($s->directory_auto_approved_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'directory_listing_auto_approved', 'auditable_id' => $s->id]);

        $root = $this->superadmin();
        $this->as($root)->get(route('superadmin.directory.index', ['tab' => 'auto']))->assertOk()->assertSee($s->directory_name)->assertSee('Edits to check (1)');
        $this->as($root)->post(route('superadmin.directory.checked', $s->id))->assertSessionHasNoErrors();
        $this->assertNull($s->refresh()->directory_auto_approved_at);
        $this->as($u)->post(route('superadmin.directory.checked', $s->id))->assertStatus(403);
    }

    public function test_the_description_follows_the_same_rule(): void
    {
        $form = ['is_enabled' => 1, 'pickup_enabled' => 1, 'pickup_address' => 'x', 'whatsapp_number' => '1', 'description' => 'A completely new description of our lovely salon.'];
        [, $u, $s] = $this->trusted();
        $this->as($u)->post(route('storefront.settings.update'), $form)->assertSessionHasNoErrors();
        $this->assertSame('approved', $s->refresh()->directory_status);
        $this->assertStringStartsWith('A completely new', $s->description);

        $this->as($u)->post(route('storefront.settings.update'), ['description' => 'We now sell tramadol and other things to anybody.'] + $form);
        $this->assertSame('pending', $s->refresh()->directory_status);
    }

    public function test_anything_doubtful_still_waits_for_a_person(): void
    {
        $cases = [
            'new name'     => [[], fn () => null, ['directory_name' => 'Somebody Else']],
            'new category' => [[], fn () => null, ['directory_category' => 'food']],
            'watched word' => [[], fn () => null, ['directory_tagline' => 'Codeine sold here']],
            'link'         => [[], fn () => null, ['directory_tagline' => 'See www.elsewhere.test']],
            'too new'      => [['directory_listed_since' => now()->subDays(29)], fn () => null, []],
            'never seen'   => [['directory_reviewed_by' => null], fn () => null, []],
            'open report'  => [[], fn ($t, $s) => DirectoryReport::create(['storefront_id' => $s->id, 'reason' => 'scam', 'reporter_hash' => 'h', 'status' => 'open']), []],
            'suspended before' => [[], fn ($t, $s) => AuditLog::record('directory_listing_auto_suspended', $s), []],
            'held item'    => [[], fn ($t) => StorefrontService::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => 'Tramadol', 'price' => 1, 'is_published' => true]), []],
            'cancelled sale' => [[], fn ($t) => SalesOrder::withoutGlobalScope('tenant')->where('tenant_id', $t->id)->first()->update(['status' => 'cancelled']), []],
        ];
        foreach ($cases as $why => [$storefront, $prepare, $edit]) {
            [$t, $u, $s] = $this->trusted($storefront);
            $prepare($t, $s);
            $this->assertSame('pending', $this->edit($u, $s, $edit), $why);
        }

        [, $u, $s] = $this->trusted();
        config(['directory.auto_approve.enabled' => false]);
        $this->assertSame('pending', $this->edit($u, $s), 'switched off');
    }

    public function test_a_first_listing_is_never_approved_automatically(): void
    {
        [, $u, $s] = $this->trusted(['directory_status' => 'none', 'directory_opt_in' => false]);
        $this->assertSame('pending', $this->edit($u, $s));
    }

    // ── Reviews ──────────────────────────────────────────────────────────────

    private function reviewUrl(Tenant $t, StorefrontOrder $o): string
    {
        return route('storefront.order.review', [$t->slug, $o->token]);
    }

    public function test_a_review_goes_from_customer_to_moderator_to_public(): void
    {
        [$t, $u, $s] = $this->shop();
        $o = $this->order($t, $u);
        $this->get($o->publicUrl())->assertOk()->assertSee('How was your order?')->assertSee('Ada O.');
        $this->post($this->reviewUrl($t, $o), ['rating' => 2, 'body' => 'Late <b>again</b>'])->assertSessionHasNoErrors();

        $review = DirectoryReview::firstOrFail();
        $this->assertSame(['pending', 'Late again', 'Ada O.'], [$review->status, $review->body, $review->author]);
        $this->get(route('directory.show', $s->id))->assertDontSee('Late again');

        $this->as($u)->post(route('superadmin.directory.reviews.publish', $review->id))->assertStatus(403);
        $root = $this->superadmin();
        $this->as($root)->get(route('superadmin.directory.index', ['tab' => 'reviews']))->assertOk()->assertSee('Late again');
        $this->as($root)->post(route('superadmin.directory.reviews.publish', $review->id))->assertSessionHasNoErrors();

        auth()->logout();
        $this->get(route('directory.show', $s->id))->assertSee('Late again')->assertDontSee('Ada Obi')->assertDontSee($o->customer_email);
        $this->get(route('directory.reviews', $s->id))->assertOk()->assertSee('Late again');
        $this->assertDatabaseHas('audit_logs', ['event' => 'directory_review_published', 'tenant_id' => $t->id]);
    }

    public function test_only_completed_orders_can_be_reviewed(): void
    {
        [$t, $u, $s] = $this->shop();
        $cases = [
            $this->order($t, $u, [], 'draft'), $this->order($t, $u, [], 'cancelled'),
            $this->order($t, $u, ['status' => 'pending']), $this->order($t, $u, ['sales_order_id' => null]),
            $this->order($t, $u, ['customer_email' => strtoupper($u->email)]), $this->order($t, $u, ['customer_email' => $t->email]),
        ];
        foreach ($cases as $o) {
            $this->get($o->publicUrl())->assertOk()->assertDontSee('How was your order?');
            $this->post($this->reviewUrl($t, $o), ['rating' => 5])->assertNotFound();
        }

        $old = $this->order($t, $u);
        DB::table('storefront_orders')->where('id', $old->id)->update(['created_at' => now()->subDays(181)]);
        $this->post($this->reviewUrl($t, $old), ['rating' => 5])->assertNotFound();
        $good = $this->order($t, $u);
        $s->update(['directory_show_reviews' => false]);
        $this->post($this->reviewUrl($t, $good), ['rating' => 5])->assertNotFound();
        $this->assertDatabaseCount('directory_reviews', 0);
    }

    public function test_review_rules_one_per_customer_valid_rating_right_shop(): void
    {
        [$t, $u]  = $this->shop();
        [$other]  = $this->shop();
        $first  = $this->order($t, $u, ['customer_email' => 'Same@example.test']);
        $second = $this->order($t, $u, ['customer_email' => 'same@example.test']);

        foreach ([0, 6, 'x', null] as $bad) {
            $this->post($this->reviewUrl($t, $first), ['rating' => $bad])->assertSessionHasErrors('rating');
        }
        $this->post($this->reviewUrl($other, $first), ['rating' => 5])->assertNotFound();
        $this->post($this->reviewUrl($t, $first), ['rating' => 5]);
        $this->post($this->reviewUrl($t, $second), ['rating' => 5])->assertSessionHas('error');
        $this->assertDatabaseCount('directory_reviews', 1);

        $this->delete(route('storefront.order.review.delete', [$t->slug, $first->token]))->assertSessionHas('success');
        $this->assertDatabaseCount('directory_reviews', 0);
    }

    public function test_rating_needs_three_reviews_and_the_owners_switch(): void
    {
        [$t, $u, $s] = $this->shop();
        foreach ([5, 4] as $r) { $this->review($s, $this->order($t, $u), $r); }
        $this->review($s, $this->order($t, $u), 1, 'pending');
        $this->get(route('directory.index'))->assertDontSee('out of 5 from');

        $this->review($s, $this->order($t, $u), 5);
        $this->get(route('directory.index'))->assertSee('4.7 out of 5 from 3 reviews');

        $s->update(['directory_show_reviews' => false]);
        $this->get(route('directory.show', $s->id))->assertDontSee('out of 5');
        $this->get(route('directory.reviews', $s->id))->assertNotFound();
    }

    public function test_owner_replies_but_cannot_touch_another_shops_reviews(): void
    {
        [$t, $u, $s] = $this->shop();
        [, $rival] = $this->shop();
        $review = $this->review($s, $this->order($t, $u), 2);
        $url = route('storefront.directory.reviews.reply', $review->id);

        $this->as($rival)->put($url, ['reply' => 'Ha'])->assertNotFound();
        $this->as($u)->put($url, ['reply' => 'Visit www.me.test'])->assertSessionHasErrors('reply');
        $this->as($u)->put($url, ['reply' => 'Sorry about that <i>Ada</i>'])->assertSessionHasNoErrors();
        $this->assertSame('Sorry about that Ada', $review->refresh()->reply);
        $this->get(route('directory.show', $s->id))->assertSee('Sorry about that Ada');

        $root = $this->superadmin();
        $this->as($root)->delete(route('superadmin.directory.reviews.reply', $review->id));
        $this->assertNull($review->refresh()->reply);
        $this->as($root)->post(route('superadmin.directory.reviews.hide', $review->id))->assertSessionHasErrors('note');
        $this->as($root)->post(route('superadmin.directory.reviews.hide', $review->id), ['note' => 'Private details']);
        $this->assertSame('hidden', $review->refresh()->status);
        $this->as($u)->put($url, ['reply' => 'Again'])->assertNotFound();
    }

    public function test_customers_are_asked_once_and_only_by_shops_that_want_reviews(): void
    {
        [$t, $u] = $this->shop();
        $asked = $this->order($t, $u, ['customer_email' => 'ada@example.test']);
        $this->order($t, $u, ['customer_email' => 'ADA@example.test']);
        $draft = $this->order($t, $u, [], 'draft');
        [$off, $ou] = $this->shop(['directory_show_reviews' => false]);
        $this->order($off, $ou);
        DB::table('sales_orders')->update(['updated_at' => now()->subDays(4)]);
        $fresh = $this->order($t, $u);

        $this->artisan('directory:ask-for-reviews')->assertSuccessful();
        $this->artisan('directory:ask-for-reviews')->assertSuccessful();

        Mail::assertQueued(ReviewRequest::class, 1);
        Mail::assertQueued(ReviewRequest::class, fn ($m) => $m->hasTo('ada@example.test') && str_contains($m->link, $asked->token) && str_contains($m->render(), 'Review your order'));
        $this->assertNull($draft->refresh()->review_asked_at);
        $this->assertNull($fresh->refresh()->review_asked_at);
    }

    // ── Sponsored places ─────────────────────────────────────────────────────

    private function running(Storefront $s): DirectoryFeature
    {
        return DirectoryFeature::create(['storefront_id' => $s->id, 'days' => 30, 'status' => 'granted', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5)]);
    }

    public function test_sponsored_shops_come_first_labelled_limited_and_not_repeated(): void
    {
        foreach (range(1, 3) as $i) { [, , $s] = $this->shop(['directory_rank' => 0]); $this->running($s); }
        $this->shop(['directory_rank' => 2, 'directory_name' => 'Organic']);
        [, , $kano] = $this->shop(['directory_state' => 'Kano', 'directory_name' => 'Kano Shop']);

        $r = $this->get(route('directory.index'))->assertSee('Sponsored');
        $paid = collect($r->viewData('sponsored'))->pluck('name');
        $rest = collect($r->viewData('cards'))->pluck('name');
        $this->assertCount(2, $paid);
        $this->assertCount(3, $rest);
        $this->assertEmpty($paid->intersect($rest));

        $this->assertCount(0, $this->get(route('directory.index', ['state' => 'Kano']))->viewData('sponsored'), 'must match the search');
        $this->assertCount(0, $this->get(route('directory.index', ['sort' => 'name']))->viewData('sponsored'));
        Storefront::withoutGlobalScope('tenant')->where('id', '!=', $kano->id)->update(['directory_status' => 'suspended']);
        $this->assertCount(0, $this->get(route('directory.index'))->viewData('sponsored'));
    }

    public function test_finished_future_and_unpaid_places_do_not_show(): void
    {
        foreach ([['status' => 'pending'], ['status' => 'mismatch'], ['ends_at' => now()->subMinute()], ['starts_at' => now()->addDay()]] as $change) {
            [, , $s] = $this->shop();
            $this->running($s)->update($change);
        }
        $this->assertCount(0, $this->get(route('directory.index'))->viewData('sponsored'));
    }

    private function buy(User $u): \Illuminate\Testing\TestResponse
    {
        return $this->as($u)->post(route('storefront.directory.feature'));
    }

    private function fakePaystack(array $charge = []): void
    {
        Http::fake([
            '*/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/x']]),
            '*/transaction/verify/*'   => fn ($r) => Http::response(['status' => true, 'data' => $charge + ['reference' => basename($r->url()), 'status' => 'success', 'amount' => 1500000, 'currency' => 'NGN']]),
        ]);
    }

    private function webhook(array $data): \Illuminate\Testing\TestResponse
    {
        $body = json_encode(['event' => 'charge.success', 'data' => $data + ['id' => random_int(1, PHP_INT_MAX), 'status' => 'success', 'currency' => 'NGN']]);

        return $this->call('POST', route('webhooks.paystack'), [], [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_x'), 'CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_paying_starts_the_place_once_and_leaves_the_subscription_alone(): void
    {
        config(['directory.feature.price' => 15000]);
        $this->fakePaystack();
        [$t, $u, $s] = $this->shop();
        $t->update(['paystack_customer_id' => 'CUS_1']);

        $this->buy($u)->assertRedirect('https://checkout.paystack.com/x');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'initialize') && $r['amount'] === 1500000 && ! isset($r['plan']));
        $f = DirectoryFeature::firstOrFail();
        $this->assertSame('pending', $f->status);

        // Webhook, return page and a second webhook, all for one payment, even naming the company and a plan.
        $charge = ['reference' => $f->reference, 'amount' => 1500000, 'customer' => ['customer_code' => 'CUS_1'], 'metadata' => ['tenant_id' => $t->id, 'plan_id' => $this->plan->id]];
        $this->webhook($charge)->assertOk();
        $ends = $f->refresh()->ends_at;
        $this->as($u)->get(route('storefront.directory.feature.callback', ['reference' => $f->reference]))->assertSessionHas('success');
        $this->webhook($charge)->assertOk();

        $this->assertSame('paid', $f->refresh()->status);
        $this->assertEquals($ends, $f->ends_at);
        $this->assertSame(30, (int) round($f->starts_at->diffInDays($f->ends_at)));
        $this->assertSame('2027-06-30', $t->refresh()->subscription_expires_at->toDateString());
        $this->assertDatabaseCount('subscription_payments', 0);
        $this->assertSame(1, AuditLog::where('event', 'directory_feature_paid')->count());
    }

    public function test_buying_again_adds_time_to_the_end(): void
    {
        [, $u, $s] = $this->shop();
        $first = $this->running($s);
        config(['directory.feature.price' => 15000]);
        $f = app(DirectoryFeatures::class)->start($s, $u);
        app(DirectoryFeatures::class)->settle(['reference' => $f->reference, 'status' => 'success', 'amount' => 1500000, 'currency' => 'NGN']);

        $this->assertEquals($first->refresh()->ends_at, $f->refresh()->starts_at);
        $this->assertEquals($first->ends_at->copy()->addDays(30), $f->ends_at);
    }

    public function test_wrong_amount_currency_or_failed_payment_gives_nothing(): void
    {
        config(['directory.feature.price' => 15000]);
        [, $u, $s] = $this->shop();
        $svc = app(DirectoryFeatures::class);
        foreach ([[['amount' => 1499999], 'mismatch'], [['currency' => 'USD'], 'mismatch'], [['status' => 'failed'], 'pending']] as [$change, $expect]) {
            $f = $svc->start($s, $u);
            $svc->settle($change + ['reference' => $f->reference, 'status' => 'success', 'amount' => 1500000, 'currency' => 'NGN']);
            $this->assertSame($expect, $f->refresh()->status);
            $this->assertNull($f->ends_at);
        }
        $this->assertNull($svc->settle(['reference' => 'NBF-UNKNOWN', 'status' => 'success', 'amount' => 1]));
        $this->webhook(['reference' => 'NBF-UNKNOWN', 'amount' => 1500000])->assertOk();
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_who_may_buy_and_when(): void
    {
        $this->fakePaystack();
        [, $u, $s] = $this->shop();
        $this->buy($u)->assertNotFound(); // no price set
        $this->as($u)->get(route('storefront.directory.results'))->assertDontSee('Sponsored place');

        config(['directory.feature.price' => 15000]);
        $this->as($u)->get(route('storefront.directory.results'))->assertSee('Pay ₦15,000 for 30 days');
        [, $accountant] = $this->shop([], ['a' => 1, 'b' => 1, 'c' => 1], 'accountant');
        $this->buy($accountant)->assertStatus(403);
        [, $hidden] = $this->shop(['directory_status' => 'pending']);
        $this->buy($hidden)->assertSessionHas('error');
        config(['directory.feature.max_active' => 0]);
        $this->buy($u)->assertSessionHas('error');
        $this->assertDatabaseCount('directory_features', 0);
    }

    public function test_someone_elses_payment_reference_does_nothing(): void
    {
        config(['directory.feature.price' => 15000]);
        $this->fakePaystack();
        [, $u, $s] = $this->shop();
        [, $other] = $this->shop();
        $f = app(DirectoryFeatures::class)->start($s, $u);

        $this->as($other)->get(route('storefront.directory.feature.callback', ['reference' => $f->reference]))->assertSessionHas('error');
        $this->assertSame('pending', $f->refresh()->status);
    }

    public function test_an_unopened_payment_page_leaves_nothing_behind(): void
    {
        config(['directory.feature.price' => 15000]);
        Http::fake(['*' => Http::response(['status' => false, 'message' => 'no'], 400)]);
        [, $u] = $this->shop();
        $this->buy($u)->assertSessionHas('error');
        $this->assertDatabaseCount('directory_features', 0);
    }

    public function test_superadmin_gives_and_ends_a_place(): void
    {
        [, $u, $s] = $this->shop();
        $this->as($u)->post(route('superadmin.directory.feature', $s->id), ['days' => 7])->assertStatus(403);
        $root = $this->superadmin();
        $this->as($root)->post(route('superadmin.directory.feature', $s->id), ['days' => 0])->assertSessionHasErrors('days');
        $this->as($root)->post(route('superadmin.directory.feature', $s->id), ['days' => 7])->assertSessionHas('success');
        $this->assertCount(1, $this->get(route('directory.index'))->viewData('sponsored'));
        $this->as($root)->get(route('superadmin.directory.review', $s->id))->assertOk()->assertSee('End now')->assertSee('Sponsored place given');
        $this->as($root)->get(route('superadmin.directory.index', ['tab' => 'sponsored']))->assertOk()->assertSee('Given free');
        $this->as($root)->delete(route('superadmin.directory.feature.end', $s->id));
        $this->assertCount(0, $this->get(route('directory.index'))->viewData('sponsored'));
    }

    public function test_migration_can_run_twice(): void
    {
        $m = require database_path('migrations/2026_12_29_100000_add_growth_features_to_shop_directory.php');
        $m->up();
        $this->assertDatabaseCount('directory_reviews', 0);
    }
}
