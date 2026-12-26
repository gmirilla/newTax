<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser protections for every response. Headers already set by the web server are left alone.
 *
 * The Content-Security-Policy is report-only until the inline scripts it flags are cleaned up
 * (config/csp.php, security audit A06-005 / A08-001).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $defaults = [
            // Nobody else may put our pages in a frame (clickjacking).
            'X-Frame-Options'        => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy'        => 'strict-origin-when-cross-origin',
            'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];

        // Only over HTTPS, or a plain-http dev server would be pinned to https.
        if ($request->isSecure()) {
            $defaults['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if (config('csp.enabled') && $policy = $this->policy()) {
            $defaults[config('csp.enforce') ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only'] = $policy;
        }

        foreach ($defaults as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function policy(): string
    {
        $parts = [];
        foreach (config('csp.directives', []) as $directive => $sources) {
            $parts[] = trim($directive . ' ' . implode(' ', $sources));
        }
        if ($uri = config('csp.report_uri')) {
            $parts[] = 'report-uri ' . $uri;
        }

        return implode('; ', $parts);
    }
}
