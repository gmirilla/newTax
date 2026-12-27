<?php

namespace App\Support;

/** Turns what a shopper typed into safe LIKE patterns, one per word. Every word must match something. */
class SearchTerms
{
    private const MAX_WORDS = 6;

    /** @return list<string> */
    public static function patterns(?string $q): array
    {
        return array_map(self::pattern(...), self::words($q));
    }

    /** @return list<string> */
    public static function words(?string $q): array
    {
        $words = preg_split('/\s+/u', trim(mb_substr((string) $q, 0, 80)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_map(self::singular(...), $words))), 0, self::MAX_WORDS);
    }

    public static function pattern(string $text): string
    {
        return '%' . addcslashes($text, '\\%_') . '%';
    }

    /** "cakes" should find "cake". Dropping the s is enough because patterns match inside words. */
    private static function singular(string $word): string
    {
        return mb_strlen($word) > 3 && preg_match('/[^s]s$/iu', $word) ? mb_substr($word, 0, -1) : $word;
    }
}
