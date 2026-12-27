<?php

namespace Tests\Unit;

use App\Support\DirectoryFilters;
use App\Support\ListingTips;
use App\Support\OrderBadge;
use Tests\TestCase;

/** No database: badge wording, listing tips and landing page links. */
class DirectoryListingAdviceTest extends TestCase
{
    public function test_order_badge_boundaries(): void
    {
        $this->assertNull(OrderBadge::label(0));
        $this->assertNull(OrderBadge::label(19));
        $this->assertSame('20+ orders completed', OrderBadge::label(20));
        $this->assertSame('20+ orders completed', OrderBadge::label(49));
        $this->assertSame('1,000+ orders completed', OrderBadge::label(4999));
        $this->assertSame('5,000+ orders completed', OrderBadge::label(90000));
    }

    private function facts(array $over = []): array
    {
        return $over + ['items' => 5, 'products_without_photo' => 0, 'services_without_photo' => 0, 'show_items' => true, 'logo' => true,
            'tagline' => true, 'keywords' => true, 'description' => 120, 'orders' => 0, 'show_orders' => false];
    }

    private function tips(array $over): string
    {
        return implode(' ', array_column(ListingTips::for($this->facts($over)), 'text'));
    }

    public function test_a_complete_listing_gets_no_tips(): void
    {
        $this->assertSame([], ListingTips::for($this->facts()));
    }

    public function test_each_gap_gets_its_own_tip(): void
    {
        $this->assertStringContainsString('Add photos to 1 product.', $this->tips(['products_without_photo' => 1]));
        $this->assertStringContainsString('Add photos to 2 services.', $this->tips(['services_without_photo' => 2]));
        $this->assertStringContainsString('logo', $this->tips(['logo' => false]));
        $this->assertStringContainsString('tagline', $this->tips(['tagline' => false]));
        $this->assertStringContainsString('keywords', $this->tips(['keywords' => false]));
        $this->assertStringContainsString('description', $this->tips(['description' => 119]));
        $this->assertStringContainsString('Show your products', $this->tips(['show_items' => false]));
        $this->assertSame('', $this->tips(['show_items' => false, 'items' => 0]));
    }

    public function test_order_badge_is_only_suggested_once_earned_and_not_already_on(): void
    {
        $this->assertSame('', $this->tips(['orders' => 19]));
        $this->assertStringContainsString('20+ orders completed', $this->tips(['orders' => 20]));
        $this->assertSame('', $this->tips(['orders' => 20, 'show_orders' => true]));
    }

    public function test_links_use_the_clean_page_only_when_state_and_category_are_all_that_is_left(): void
    {
        $f = ['q' => '', 'state' => 'Akwa Ibom', 'category' => null, 'delivers' => null, 'pickup' => false, 'type' => null];

        $this->assertSame(route('directory.place', ['akwa-ibom', 'food']), (new DirectoryFilters($f))->page(['category' => 'food']));
        $this->assertSame(route('directory.category', 'food'), (new DirectoryFilters($f))->page(['category' => 'food', 'state' => null]));
        $this->assertSame(route('directory.index'), (new DirectoryFilters($f))->page(['state' => null]));
        $this->assertStringContainsString('pickup=1', (new DirectoryFilters(['pickup' => true] + $f))->page(['category' => 'food']));
        $this->assertStringContainsString('view=items', (new DirectoryFilters($f, 'items'))->page(['category' => 'food']));
    }
}
