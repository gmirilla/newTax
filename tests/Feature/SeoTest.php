<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Storefront;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function shop(bool $enabled, string $slug = 'acme'): Tenant
    {
        $plan = Plan::create(['slug' => 'p-' . uniqid(), 'name' => 'P', 'price_monthly' => 0, 'is_active' => true, 'limits' => ['storefront' => true]]);
        $tenant = Tenant::create([
            'name' => 'Acme Ltd', 'slug' => $slug, 'email' => uniqid() . '@test.ng', 'tax_category' => 'small',
            'annual_turnover' => 1, 'currency' => 'NGN', 'is_active' => true, 'plan_id' => $plan->id,
            'subscription_status' => 'active', 'subscription_expires_at' => now()->addYear(),
        ]);
        Storefront::create(['tenant_id' => $tenant->id, 'is_enabled' => $enabled, 'description' => 'Fresh bread daily']);

        return $tenant;
    }

    public function test_robots_txt_points_to_the_sitemap_and_hides_private_areas(): void
    {
        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: ' . route('sitemap'), false)
            ->assertSee('Disallow: /dashboard', false)
            ->assertSee('Disallow: /invoice/', false);
    }

    public function test_sitemap_lists_marketing_pages_and_only_live_shops(): void
    {
        $this->shop(true, 'live-shop');
        $this->shop(false, 'closed-shop');

        $res = $this->get('/sitemap.xml')->assertOk();
        $res->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $res->assertSee(route('marketing.pricing'), false)
            ->assertSee(route('storefront.index', 'live-shop'), false)
            ->assertDontSee('closed-shop', false)
            ->assertDontSee('/dashboard', false);
    }

    public function test_marketing_pages_are_indexable_with_social_tags_and_structured_data(): void
    {
        $res = $this->get(route('marketing.faq'))->assertOk();
        $res->assertHeaderMissing('X-Robots-Tag');
        $res->assertSee('property="og:image"', false)->assertSee('twitter:card', false)
            ->assertSee('"@type":"FAQPage"', false)->assertSee('"@type":"Organization"', false);
    }

    public function test_private_pages_are_marked_noindex(): void
    {
        $this->get(route('login'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_shop_front_is_indexable_but_cart_is_not(): void
    {
        $t = $this->shop(true);

        $index = $this->get(route('storefront.index', $t->slug))->assertOk();
        $index->assertHeaderMissing('X-Robots-Tag')->assertSee('Fresh bread daily', false)->assertSee('rel="canonical"', false);

        $this->get(route('storefront.cart', $t->slug))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('content="noindex, nofollow"', false);
    }

    public function test_a_switched_off_shop_is_not_indexable(): void
    {
        $t = $this->shop(false);

        $this->get(route('storefront.index', $t->slug))->assertStatus(503)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_guide_pages_render_indexable_with_article_data(): void
    {
        foreach (['marketing.guides', 'marketing.guide.vat', 'marketing.guide.wht', 'marketing.guide.paye'] as $name) {
            $res = $this->get(route($name))->assertOk();
            $res->assertHeaderMissing('X-Robots-Tag')->assertSee('rel="canonical"', false);
        }

        $this->get(route('marketing.guide.vat'))->assertSee('"@type":"Article"', false)->assertSee('7.5%', false)->assertSee('21st', false);
    }

    public function test_paye_calculator_uses_the_payroll_engine_bands(): void
    {
        $html = $this->get(route('marketing.guide.paye'))->assertOk()->getContent();
        $html = html_entity_decode($html);

        foreach (\App\Services\PayeService::TAX_BANDS as $band) {
            $this->assertStringContainsString('rate\u0022:' . $band['rate'], $html);
        }
        $this->assertStringContainsString('₦800,000', $html);
    }

    public function test_guides_are_in_the_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertSee(route('marketing.guide.paye'), false)->assertSee(route('marketing.guide.vat'), false)
            ->assertSee(route('marketing.guide.wht'), false);
    }
}
