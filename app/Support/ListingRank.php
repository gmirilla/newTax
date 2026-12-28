<?php

namespace App\Support;

/**
 * Which of three groups a shop is in when nothing else separates the results. Shops take turns
 * inside a group, so this rewards a useful listing without fixing anyone at the top. Clicks are
 * deliberately not used: they are easy to fake and keep whoever is already first in first place.
 */
class ListingRank
{
    public const LOW = 0;
    public const NORMAL = 1;
    public const HIGH = 2;

    /** @param array{items:int,with_photo:int,logo:bool,tagline:bool,description:int,delivery:bool,active_days:?int,listed_days:?int,rating:?float,reviews:int} $f */
    public static function band(array $f): int
    {
        if ($f['reviews'] >= 5 && $f['rating'] !== null && $f['rating'] < 2.5) {
            return self::LOW;
        }
        // New shops start in the top group, or they would never be seen.
        if ($f['listed_days'] !== null && $f['listed_days'] < 30) {
            return self::HIGH;
        }

        $photos = $f['items'] > 0 ? $f['with_photo'] / $f['items'] : 0;
        $score  = match (true) { $photos >= .8 => 3, $photos >= .5 => 2, $photos > 0 => 1, default => 0 }
            + ($f['logo'] ? 1 : 0)
            + ($f['tagline'] ? 1 : 0)
            + ($f['description'] >= 120 ? 1 : 0)
            + ($f['items'] >= 6 ? 1 : 0)
            + ($f['delivery'] ? 1 : 0)
            + ($f['active_days'] !== null && $f['active_days'] <= 45 ? 2 : 0);

        return match (true) { $score >= 7 => self::HIGH, $score >= 4 => self::NORMAL, default => self::LOW };
    }
}
