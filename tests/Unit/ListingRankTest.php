<?php

namespace Tests\Unit;

use App\Models\DirectoryReview;
use App\Support\ListingRank;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListingRankTest extends TestCase
{
    private function band(array $over = []): int
    {
        return ListingRank::band($over + ['items' => 10, 'with_photo' => 10, 'logo' => true, 'tagline' => true, 'description' => 120, 'delivery' => true,
            'active_days' => 1, 'listed_days' => 100, 'rating' => null, 'reviews' => 0]);
    }

    public function test_complete_and_active_shops_rank_above_bare_ones(): void
    {
        $bare = ['with_photo' => 0, 'logo' => false, 'tagline' => false, 'description' => 40, 'delivery' => false, 'active_days' => null, 'items' => 3];

        $this->assertSame(ListingRank::HIGH, $this->band());
        $this->assertSame(ListingRank::HIGH, $this->band(['with_photo' => 0]));
        $this->assertSame(ListingRank::NORMAL, $this->band(['with_photo' => 0, 'active_days' => 46]));
        $this->assertSame(ListingRank::LOW, $this->band($bare));
        $this->assertSame(ListingRank::LOW, $this->band(['items' => 0] + $bare));
    }

    public function test_new_shops_start_high_for_thirty_days(): void
    {
        $bare = ['with_photo' => 0, 'logo' => false, 'tagline' => false, 'description' => 40, 'delivery' => false, 'active_days' => null, 'items' => 3];
        $this->assertSame(ListingRank::HIGH, $this->band(['listed_days' => 29] + $bare));
        $this->assertSame(ListingRank::LOW, $this->band(['listed_days' => 30] + $bare));
    }

    public function test_poor_ratings_need_five_reviews_to_count(): void
    {
        $this->assertSame(ListingRank::HIGH, $this->band(['rating' => 1.0, 'reviews' => 4]));
        $this->assertSame(ListingRank::LOW, $this->band(['rating' => 2.4, 'reviews' => 5]));
        $this->assertSame(ListingRank::HIGH, $this->band(['rating' => 2.5, 'reviews' => 5]));
        $this->assertSame(ListingRank::LOW, $this->band(['rating' => 1.0, 'reviews' => 5, 'listed_days' => 3]));
    }

    #[DataProvider('names')]
    public function test_public_names_never_show_a_full_name_or_contact(string $typed, string $shown): void
    {
        $this->assertSame($shown, DirectoryReview::publicName($typed));
    }

    public static function names(): array
    {
        return [['Ada Obi', 'Ada O.'], ['  chinedu  eze okafor ', 'chinedu O.'], ['Ada', 'Ada'], ['', 'A customer'], ['08012345678', 'A customer'],
            ['ada@example.test', 'A customer'], ['Ṣadé Àkàndé', 'Ṣadé À.'], ['Ada 0801', 'Ada']];
    }
}
