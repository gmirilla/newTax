<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Strips customer data and secrets from error text before it leaves the app. */
class Redactor
{
    public static function clean(?string $message): string
    {
        // Only the first line: PostgreSQL DETAIL lines and SQL text carry row values.
        $line = trim(strtok((string) $message, "\n") ?: '');
        $line = preg_replace('/\s*\((Connection|SQL):.*$/i', '', $line);

        $line = preg_replace([
            '/"[^"]*"/',
            "/'[^']*'/",
            '/[\w.+-]+@[\w-]+\.[\w.-]+/',
            '/\b(Bearer\s+|sk_|pk_)[\w|.-]+/i',
            '/\b[A-Za-z0-9_-]{32,}\b/',
            '/\d{5,}/',
        ], ['"…"', "'…'", '[email]', '[secret]', '[secret]', '[number]'], $line);

        return Str::limit($line, 200);
    }
}
