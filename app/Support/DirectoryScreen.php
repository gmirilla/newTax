<?php

namespace App\Support;

/** Watch list for goods that need a person to look before they appear in the public directory. */
class DirectoryScreen
{
    /** The first watched term found as a whole word (plurals included), or null. */
    public static function match(?string $text): ?string
    {
        $text = self::normalise((string) $text);
        if ($text === '') {
            return null;
        }

        foreach ((array) config('directory.watch_terms') as $term) {
            $needle = preg_quote(self::normalise($term), '/');
            if ($needle !== '' && preg_match('/(?<![a-z0-9])' . $needle . '(?:s|es)?(?![a-z0-9])/', $text)) {
                return $term;
            }
        }

        return null;
    }

    private static function normalise(string $text): string
    {
        $text = \Illuminate\Support\Str::ascii(mb_strtolower(strip_tags($text)));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
