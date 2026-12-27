<?php

namespace Tests\Unit;

use App\Support\DirectoryFilters;
use App\Support\DirectoryScreen;
use App\Support\SearchTerms;
use Tests\TestCase;

class DirectoryScreenTest extends TestCase
{
    public function test_watched_terms_match_whole_words_in_any_case_and_plural(): void
    {
        $this->assertSame('pistol', DirectoryScreen::match('Brand new PISTOLS for sale'));
        $this->assertSame('fake certificate', DirectoryScreen::match('fake-certificate printing'));
        $this->assertSame('tramadol', DirectoryScreen::match("Pain relief\nTramadol 225mg"));
    }

    public function test_ordinary_goods_are_not_caught(): void
    {
        foreach (['Glue gun', 'Spray gun', 'Certificate frame', 'Human hair wig', 'Weed killer', 'Trifle', 'Passport photograph', 'Ivorycoast fabric', '', null] as $text) {
            $this->assertNull(DirectoryScreen::match($text), (string) $text);
        }
    }

    public function test_search_words_are_singular_unique_limited_and_escaped(): void
    {
        $this->assertSame(['cake', 'glass', 'bus'], SearchTerms::words('  cakes glass cakes bus '));
        $this->assertCount(6, SearchTerms::words('a b c d e f g h'));
        $this->assertSame([], SearchTerms::words(null));
        $this->assertSame(['%50\\%%'], SearchTerms::patterns('50%'));
    }

    private function filters(array $f = []): array
    {
        return $f + ['q' => '', 'state' => null, 'category' => null, 'delivers' => null, 'pickup' => false, 'type' => null];
    }

    public function test_chips_remove_only_their_own_filter(): void
    {
        $chips = (new DirectoryFilters($this->filters(['q' => 'cake', 'delivers' => 'Lagos', 'pickup' => true]), 'items'))->chips();
        $byLabel = collect($chips)->keyBy('label');

        $this->assertEqualsCanonicalizing(['"cake"', 'Delivers to Lagos', 'Pickup available'], $byLabel->keys()->all());
        $url = $byLabel['Delivers to Lagos']['url'];
        $this->assertStringContainsString('q=cake', $url);
        $this->assertStringContainsString('view=items', $url);
        $this->assertStringNotContainsString('delivers', $url);
    }

    public function test_no_filters_means_no_chips_and_a_clean_link(): void
    {
        $f = new DirectoryFilters($this->filters());
        $this->assertFalse($f->any());
        $this->assertSame([], $f->chips());
        $this->assertSame(route('directory.index'), $f->url());
    }

    public function test_a_sort_only_one_view_has_is_dropped_when_switching(): void
    {
        $this->assertStringNotContainsString('sort', (new DirectoryFilters($this->filters(), 'items', 'price'))->url(['view' => 'shops']));
        $this->assertStringNotContainsString('sort', (new DirectoryFilters($this->filters(), 'shops', 'name'))->url(['view' => 'items']));
        $this->assertStringContainsString('sort=newest', (new DirectoryFilters($this->filters(), 'items', 'newest'))->url(['view' => 'shops']));
    }
}
