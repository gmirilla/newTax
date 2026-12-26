<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Receives Content-Security-Policy violation reports. Unauthenticated by nature (the browser sends them),
 * so it keeps only a whitelist of fields, truncates them, and strips anything that could carry a secret:
 * query strings, and the path of the reporting page beyond its first segment (reset and share tokens live in paths).
 */
class CspReportController extends Controller
{
    private const MAX_BODY = 8192;

    public function __invoke(Request $request): Response
    {
        $raw = (string) $request->getContent();
        if ($raw === '' || strlen($raw) > self::MAX_BODY) {
            return response()->noContent();
        }

        $json   = json_decode($raw, true);
        $report = is_array($json) ? ($json['csp-report'] ?? $json) : null;
        if (! is_array($report)) {
            return response()->noContent();
        }

        $entry = self::sanitise($report);
        if ($entry !== null) {
            Log::channel('csp')->info('csp', $entry);
        }

        return response()->noContent();
    }

    /** @return array<string,string|int>|null null for reports not worth keeping (browser extensions, empty). */
    public static function sanitise(array $r): ?array
    {
        $field = fn (string $k) => isset($r[$k]) && is_scalar($r[$k]) ? mb_substr((string) $r[$k], 0, 300) : '';

        $blocked = self::cleanUri($field('blocked-uri') ?: $field('blockedURL'));
        $source  = self::cleanUri($field('source-file') ?: $field('sourceFile'));
        $page    = self::cleanUri($field('document-uri') ?: $field('documentURL'), true);

        foreach ([$blocked, $source] as $u) {
            if (preg_match('#^(chrome|moz|safari|edge)(-extension|-web-resource)?:#i', $u)) {
                return null;
            }
        }

        $directive = $field('effective-directive') ?: $field('violated-directive') ?: $field('effectiveDirective');
        if ($directive === '') {
            return null;
        }

        return [
            'directive' => $directive,
            'blocked'   => $blocked,
            'page'      => $page,
            'source'    => $source,
            'line'      => (int) ($r['line-number'] ?? $r['lineNumber'] ?? 0),
            'sample'    => mb_substr($field('script-sample') ?: $field('sample'), 0, 80),
        ];
    }

    /** Drops query/fragment; for the reporting page also keeps only the first path segment. */
    private static function cleanUri(string $uri, bool $firstSegmentOnly = false): string
    {
        if ($uri === '' || ! str_contains($uri, '/')) {
            return $uri;   // 'inline', 'eval', 'data', ...
        }

        $parts = parse_url($uri);
        if ($parts === false || ! isset($parts['host'])) {
            return mb_substr(strtok($uri, '?#') ?: '', 0, 200);
        }

        $path = $parts['path'] ?? '';
        if ($firstSegmentOnly) {
            $segments = array_values(array_filter(explode('/', $path), 'strlen'));
            $path = '/' . ($segments[0] ?? '') . (count($segments) > 1 ? '/…' : '');
        }

        return ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . $path;
    }
}
