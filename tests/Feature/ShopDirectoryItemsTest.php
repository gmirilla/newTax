<?php

namespace Tests\Feature;

use App\Mail\DirectoryItemsNotice;
use App\Models\AuditLog;
use App\Models\DirectoryReport;
use App\Models\InventoryItem;
use App\Models\Plan;
use App\Models\Storefront;
use App\Models\StorefrontProduct;
use App\Models\StorefrontProductImage;
use App\Models\StorefrontService;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ThumbnailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Products and services in the public Shop Directory. */
class ShopDirectoryItemsTest extends TestCase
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

    /** A live listing. $products and $services are name => price (null price = ask the shop). */
    private function shop(array $products, array $services = [], array $storefront = [], string $role = 'admin'): array
    {
        $n = ++$this->n;
        $t = Tenant::create(['name' => "Company {$n}", 'slug' => "shop-{$n}", 'email' => "owner{$n}@example.test", 'tax_category' => 'small',
            'annual_turnover' => 1_000_000, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $this->plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear()]);
        $u = User::forceCreate(['tenant_id' => $t->id, 'name' => 'Owner', 'email' => "user{$n}@example.test", 'password' => bcrypt('password'),
            'role' => $role, 'is_active' => true, 'email_verified_at' => now(), 'module_access' => $role === 'staff' ? [] : null]);
        $s = Storefront::withoutGlobalScope('tenant')->create($storefront + [
            'tenant_id' => $t->id, 'is_enabled' => true, 'whatsapp_number' => '+2348012345678', 'vat_applicable' => true,
            'description' => str_repeat('A good shop. ', 5), 'pickup_enabled' => true, 'pickup_address' => '1 Secret Close',
            'directory_opt_in' => true, 'directory_status' => 'approved', 'directory_name' => "Listing {$n}", 'directory_category' => 'food',
            'directory_city' => 'Ikeja', 'directory_state' => 'Lagos', 'directory_approved_at' => now(), 'directory_terms_accepted_at' => now(),
            'directory_items_from' => now()->subDay(),
        ]);
        foreach ($products as $name => $price) {
            $item = InventoryItem::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => $name, 'sku' => "S{$n}-" . md5($name),
                'unit' => 'pcs', 'selling_price' => $price, 'cost_price' => 77.77, 'avg_cost' => 77.77, 'current_stock' => 5, 'is_active' => true, 'created_by' => $u->id]);
            StorefrontProduct::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'inventory_item_id' => $item->id, 'is_published' => true]);
        }
        foreach ($services as $name => $price) {
            StorefrontService::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'name' => $name, 'price' => $price ?? 0,
                'price_on_request' => $price === null, 'is_published' => true]);
        }
        app()->forgetInstance('currentTenant');

        return [$t, $u, $s];
    }

    private function product(string $name): StorefrontProduct
    {
        $id = InventoryItem::withoutGlobalScope('tenant')->where('name', $name)->value('id');

        return StorefrontProduct::withoutGlobalScope('tenant')->where('inventory_item_id', $id)->firstOrFail();
    }

    private function items(array $query = []): array
    {
        app()->forgetInstance('currentTenant');

        return collect($this->get(route('directory.index', ['view' => 'items'] + $query))->assertOk()->viewData('itemCards'))->pluck('name')->sort()->values()->all();
    }

    private function shops(array $query = []): array
    {
        app()->forgetInstance('currentTenant');

        return collect($this->get(route('directory.index', $query))->assertOk()->viewData('cards'))->pluck('name')->sort()->values()->all();
    }

    private function superadmin(): User
    {
        $t = Tenant::create(['name' => 'Platform', 'slug' => 'platform', 'email' => 'p@example.test', 'tax_category' => 'small', 'annual_turnover' => 0, 'currency' => 'NGN', 'is_active' => true]);

        return User::forceCreate(['tenant_id' => $t->id, 'name' => 'Root', 'email' => 'root@example.test', 'password' => bcrypt('password'),
            'role' => 'admin', 'is_superadmin' => true, 'is_active' => true, 'email_verified_at' => now()]);
    }

    // ── Search ───────────────────────────────────────────────────────────────

    public function test_searching_a_product_finds_the_shop_and_says_why(): void
    {
        $this->shop(['Chocolate cake' => 8000, 'Bread' => 900, 'Meat pie' => 700], [], ['directory_name' => 'Bola Bakery']);
        $this->shop(['Phone case' => 2000, 'Charger' => 5000, 'Cable' => 1500], [], ['directory_name' => 'Gadget Hub']);

        $this->assertSame(['Bola Bakery'], $this->shops(['q' => 'chocolate cakes']));
        $this->get(route('directory.index', ['q' => 'chocolate cakes']))
            ->assertSeeInOrder(['dir-match', 'Chocolate cake', '₦8,000'], false)->assertSee('From ₦700');
    }

    public function test_item_results_match_services_places_and_every_word(): void
    {
        $this->shop(['Chocolate cake' => 8000, 'Bread' => 900], ['Cake delivery' => null], ['directory_city' => 'Yaba']);

        $this->assertSame(['Cake delivery', 'Chocolate cake'], $this->items(['q' => 'CAKE yaba']));
        $this->assertSame(['Chocolate cake'], $this->items(['q' => 'chocolate cake']));
        $this->assertSame([], $this->items(['q' => 'cake kano']));
        $this->assertSame([], $this->items(['q' => '%']));
        $this->assertSame(['Cake delivery'], $this->items(['type' => 'service']));
    }

    public function test_price_on_request_shows_no_price_and_sorts_last(): void
    {
        $this->shop(['Dear' => 9000, 'Cheap' => 100.5], ['Quote me' => null]);

        $r = $this->get(route('directory.index', ['view' => 'items', 'sort' => 'price']));
        $this->assertSame(['Cheap', 'Dear', 'Quote me'], collect($r->viewData('itemCards'))->pluck('name')->all());
        $r->assertSee('₦100.50')->assertSee('Contact for price')->assertDontSee('₦0');
    }

    public function test_vat_note_follows_the_shop_and_the_item(): void
    {
        $this->shop(['Taxed' => 100, 'B' => 1, 'C' => 1]);
        $this->shop(['Exempt shop item' => 100, 'E' => 1, 'F' => 1], [], ['vat_applicable' => false]);
        $this->product('Taxed')->update(['vat_applicable' => true]);
        $this->product('Exempt shop item')->update(['vat_applicable' => true]);

        $cards = collect($this->get(route('directory.index', ['view' => 'items']))->viewData('itemCards'))->keyBy('name');
        $this->assertTrue((bool) $cards['Taxed']['vat']);
        $this->assertFalse((bool) $cards['Exempt shop item']['vat']);
    }

    // ── What must never appear ───────────────────────────────────────────────

    public function test_only_public_items_of_public_shops_appear(): void
    {
        $this->shop(['Good' => 1, 'Unpublished' => 1, 'Inactive' => 1, 'Deleted' => 1, 'Extra' => 1]);
        $this->product('Unpublished')->update(['is_published' => false]);
        InventoryItem::withoutGlobalScope('tenant')->where('name', 'Inactive')->first()->update(['is_active' => false]);
        InventoryItem::withoutGlobalScope('tenant')->where('name', 'Deleted')->first()->delete();
        $this->shop(['Pending A' => 1, 'Pending B' => 1, 'Pending C' => 1], [], ['directory_status' => 'pending']);
        $this->shop(['Off A' => 1, 'Off B' => 1, 'Off C' => 1], [], ['directory_show_items' => false, 'directory_name' => 'Quiet Shop']);
        $this->shop(['Untold A' => 1, 'Untold B' => 1, 'Untold C' => 1], [], ['directory_items_from' => null]);
        $this->shop(['Soon A' => 1, 'Soon B' => 1, 'Soon C' => 1], [], ['directory_items_from' => now()->addDay()]);

        $this->assertSame(['Extra', 'Good'], $this->items());
        $this->assertSame([], $this->shops(['q' => 'Off A']), 'a hidden item must not be findable through its shop either');
        $this->assertContains('Quiet Shop', $this->shops(), 'the shop itself stays listed');
        $this->get(route('directory.index'))->assertDontSee('Off A')->assertDontSee('Soon A');
    }

    public function test_pages_leak_no_cost_email_or_pickup_address(): void
    {
        $this->shop(['A' => 10, 'B' => 20, 'C' => 30]);
        foreach ([[], ['view' => 'items']] as $q) {
            $this->get(route('directory.index', $q))->assertDontSee('77.77')->assertDontSee('owner1@example.test')->assertDontSee('1 Secret Close');
        }
    }

    // ── Filters, empty results ───────────────────────────────────────────────

    public function test_delivery_pickup_and_type_filters(): void
    {
        $this->shop(['A' => 1, 'B' => 1, 'C' => 1], [], ['directory_name' => 'Sends', 'delivery_enabled' => true, 'delivery_states' => ['Lagos', 'Kano'], 'pickup_enabled' => false]);
        $this->shop([], ['X' => 1, 'Y' => 1, 'Z' => 1], ['directory_name' => 'Collect', 'delivery_enabled' => false, 'delivery_states' => ['Kano']]);

        $this->assertSame(['Sends'], $this->shops(['delivers' => 'Kano']));
        $this->assertSame([], $this->shops(['delivers' => 'Ogun']));
        $this->assertSame(['Collect'], $this->shops(['pickup' => 1]));
        $this->assertSame(['Collect'], $this->shops(['type' => 'service']));
        $this->assertSame(['Collect', 'Sends'], $this->shops(['delivers' => 'Atlantis']), 'unknown values are ignored');
        $this->get(route('directory.index', ['delivers' => 'Kano']))->assertSee('Delivers in Kano and 1 more state')->assertSee('noindex, follow', false);
    }

    public function test_empty_result_suggests_the_filter_to_drop(): void
    {
        $this->shop(['Cake' => 1, 'B' => 1, 'C' => 1]);

        $r = $this->get(route('directory.index', ['q' => 'cake', 'state' => 'Kano']))->assertOk();
        $this->assertSame([['Shops in Kano', 1]], array_map(fn ($s) => [$s['label'], $s['count']], $r->viewData('suggestions')));
        $this->get(route('directory.index', ['q' => 'zzz']))->assertSee('see every shop');
    }

    public function test_daily_shuffle_pages_do_not_repeat_or_lose_shops(): void
    {
        foreach (range(1, 14) as $i) {
            $this->shop(["A$i" => 1, "B$i" => 1, "C$i" => 1]);
        }
        $all = array_merge($this->shops(), $this->shops(['page' => 2]));

        $this->assertCount(14, $all);
        $this->assertCount(14, array_unique($all));
    }

    public function test_bad_view_and_sort_are_rejected_not_an_error(): void
    {
        $this->get(route('directory.index', ['view' => 'evil', 'sort' => 'x;drop']))->assertSessionHasErrors(['view', 'sort']);
    }

    // ── Screening and moderation ─────────────────────────────────────────────

    public function test_watched_items_are_held_and_released_only_by_a_moderator(): void
    {
        [, $owner] = $this->shop(['Tramadol tablets' => 500, 'Bread' => 900, 'Milk' => 800]);
        $item = $this->product('Tramadol tablets');
        $this->assertSame('held', $item->directory_hold);
        $this->assertSame(['Bread', 'Milk'], $this->items());
        $this->actingAs($owner)->get(route('storefront.settings'))->assertSee('waiting for our team to check it');

        $this->actingAs($this->superadmin())->get(route('superadmin.directory.index', ['tab' => 'items']))->assertOk()->assertSee('Tramadol tablets');
        $this->post(route('superadmin.directory.items.clear', ['product', $item->id]))->assertSessionHas('success');

        $this->assertSame('cleared', $item->refresh()->directory_hold);
        $this->assertContains('Tramadol tablets', $this->items());
        $this->assertDatabaseHas('audit_logs', ['event' => 'directory_item_cleared']);
    }

    public function test_renaming_an_item_is_screened_but_cannot_undo_hiding(): void
    {
        $this->shop(['Toy' => 500, 'Bread' => 900, 'Milk' => 800]);
        $item = InventoryItem::withoutGlobalScope('tenant')->where('name', 'Toy')->first();
        $product = $this->product('Toy');

        $item->update(['name' => 'Real pistol']);
        $this->assertSame('held', $product->refresh()->directory_hold);
        $item->update(['name' => 'Toy car']);
        $this->assertNull($product->refresh()->directory_hold);

        $this->actingAs($this->superadmin())->post(route('superadmin.directory.items.hide', ['product', $product->id]), ['note' => 'Not allowed'])->assertSessionHasNoErrors();
        $item->update(['name' => 'Innocent']);
        $this->assertSame('hidden', $product->refresh()->directory_hold);
        $this->assertSame(['Bread', 'Milk'], $this->items());
    }

    public function test_hiding_needs_a_reason_and_shop_users_cannot_moderate(): void
    {
        [, $owner] = $this->shop(['A' => 1, 'B' => 1, 'C' => 1]);
        $id = $this->product('A')->id;

        $status = $this->actingAs($owner)->post(route('superadmin.directory.items.hide', ['product', $id]), ['note' => 'x'])->getStatusCode();
        $this->assertContains($status, [302, 403]);
        $this->actingAs($owner)->post(route('superadmin.directory.items.clear', ['product', $id]));
        $this->assertNull($this->product('A')->directory_hold);

        app()->forgetInstance('currentTenant');
        $this->actingAs($this->superadmin())->post(route('superadmin.directory.items.hide', ['product', $id]))->assertSessionHasErrors('note');
        $this->post('/superadmin/directory/items/tenant/1/hide', ['note' => 'x'])->assertNotFound();
    }

    public function test_reports_on_one_item_hide_that_item_and_not_the_shop(): void
    {
        [, , $s] = $this->shop(['Bad thing' => 1, 'B' => 1, 'C' => 1]);
        $p = $this->product('Bad thing');
        $send = fn ($ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(route('directory.report.store', $s->id), ['reason' => 'scam', 'item' => "product:{$p->id}"])->assertRedirect();

        $this->get(route('directory.report', ['storefront' => $s->id, 'item' => "product:{$p->id}"]))->assertOk()->assertSee('Report this item');
        $send('10.0.0.1'); $send('10.0.0.1'); $send('10.0.0.2');
        $this->assertSame(2, DirectoryReport::count());
        $this->assertNull($p->refresh()->directory_hold, 'two people is below the threshold');
        $send('10.0.0.3');

        $this->assertSame('held', $p->refresh()->directory_hold);
        $this->assertSame('approved', $s->refresh()->directory_status);
        InventoryItem::withoutGlobalScope('tenant')->where('name', 'Bad thing')->first()->update(['name' => 'Renamed']);
        $this->assertSame('held', $p->refresh()->directory_hold, 'renaming does not dodge reports');
        $this->artisan('directory:screen-items');
        $this->assertSame('held', $p->refresh()->directory_hold);
    }

    public function test_reporting_an_item_from_another_shop_or_nonsense_is_404(): void
    {
        [, , $a] = $this->shop(['A' => 1, 'B' => 1, 'C' => 1]);
        $this->shop(['Other' => 1, 'E' => 1, 'F' => 1]);

        foreach (['product:' . $this->product('Other')->id, 'user:1', 'product:abc', 'product'] as $item) {
            $this->get(route('directory.report', ['storefront' => $a->id, 'item' => $item]))->assertNotFound();
        }
    }

    // ── Owner notice and switch ──────────────────────────────────────────────

    public function test_existing_owners_are_told_once_before_items_appear(): void
    {
        Mail::fake();
        [$t, , $s] = $this->shop(['A' => 1, 'B' => 1, 'C' => 1], [], ['directory_items_from' => null]);
        $this->shop(['D' => 1, 'E' => 1, 'F' => 1], [], ['directory_items_from' => null, 'directory_show_items' => false]);

        $this->artisan('directory:announce-items')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertNull($s->refresh()->directory_items_from);

        $this->artisan('directory:announce-items --send')->assertSuccessful();
        $this->artisan('directory:announce-items --send')->assertSuccessful();
        Mail::assertSent(DirectoryItemsNotice::class, 1);
        Mail::assertSent(DirectoryItemsNotice::class, fn ($m) => $m->hasTo($t->email) && str_contains($m->render(), 'Show my products and services'));

        $this->assertSame([], $this->items());
        $this->travel(8)->days();
        $this->assertSame(['A', 'B', 'C'], $this->items());
    }

    public function test_owner_can_hide_and_show_items_without_a_new_review(): void
    {
        [, $u, $s] = $this->shop(['A' => 1, 'B' => 1, 'C' => 1]);
        $form = ['directory_opt_in' => 1, 'directory_name' => 'Listing 1', 'directory_category' => 'food', 'directory_state' => 'Lagos', 'directory_city' => 'Ikeja'];

        $this->actingAs($u)->post(route('storefront.directory.update'), $form + ['directory_show_items' => 0])->assertSessionHasNoErrors();
        $this->assertSame([], $this->items());
        $this->assertSame('approved', $s->refresh()->directory_status);

        $this->actingAs($u)->post(route('storefront.directory.update'), $form + ['directory_show_items' => 1]);
        $this->assertSame(['A', 'B', 'C'], $this->items());
    }

    // ── Thumbnails ───────────────────────────────────────────────────────────

    public function test_uploads_get_a_small_webp_that_is_used_and_deleted(): void
    {
        Storage::fake('public');
        [, $u] = $this->shop(['A' => 1, 'B' => 1, 'C' => 1]);
        $p = $this->product('A');

        $this->actingAs($u)->post(route('storefront.products.images.upload', $p->id), ['images' => [UploadedFile::fake()->image('big.jpg', 1600, 900)]])->assertSessionHas('success');

        $image = StorefrontProductImage::withoutGlobalScope('tenant')->firstOrFail();
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('public')->get($image->thumb_path));
        $this->assertSame([480, 480, IMAGETYPE_WEBP], [$w, $h, $type]);
        app()->forgetInstance('currentTenant');
        $this->get(route('directory.index'))->assertSee($image->thumb_path, false);

        $thumb = $image->thumb_path;
        $this->actingAs($u)->delete(route('storefront.products.images.delete', $image->id));
        Storage::disk('public')->assertMissing($thumb);
    }

    public function test_small_photos_are_not_enlarged_and_bad_files_are_skipped(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->put('x/small.png', UploadedFile::fake()->image('s.png', 100, 60)->getContent());
        $disk->put('x/broken.jpg', 'not a photo');

        $thumb = app(ThumbnailService::class)->make('x/small.png');
        $this->assertSame([60, 60], array_slice(getimagesizefromstring($disk->get($thumb)), 0, 2));
        $this->assertNull(app(ThumbnailService::class)->make('x/broken.jpg'));
        $this->assertNull(app(ThumbnailService::class)->make('x/missing.jpg'));
    }

    public function test_backfill_command_makes_missing_thumbnails(): void
    {
        Storage::fake('public');
        [$t] = $this->shop(['A' => 1, 'B' => 1, 'C' => 1]);
        Storage::disk('public')->put('old/a.jpg', UploadedFile::fake()->image('a.jpg', 900, 900)->getContent());
        $image = StorefrontProductImage::withoutGlobalScope('tenant')->create(['tenant_id' => $t->id, 'storefront_product_id' => $this->product('A')->id, 'image_path' => 'old/a.jpg', 'sort_order' => 0]);

        $this->artisan('storefront:make-thumbnails')->assertSuccessful();
        Storage::disk('public')->assertExists($image->refresh()->thumb_path);
    }
}
