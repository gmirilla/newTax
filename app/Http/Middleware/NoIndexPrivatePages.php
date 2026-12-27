<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps everything that is not a public marketing or shop page out of search
 * engines (dashboards, login, invoice links, carts, order pages...). Sent as a
 * header so it also covers PDFs and pages that have no shared layout.
 */
class NoIndexPrivatePages
{
    /** Route names (or prefixes ending in *) that search engines may index. */
    private const INDEXABLE = [
        'home', 'marketing.*', 'directory.index', 'directory.state', 'directory.category', 'directory.place', 'storefront.index', 'storefront.product', 'storefront.service',
        'sitemap', 'robots',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $name = (string) $request->route()?->getName();

        foreach (self::INDEXABLE as $pattern) {
            if ($name === $pattern || (str_ends_with($pattern, '*') && str_starts_with($name, rtrim($pattern, '*')))) {
                // A shop that is switched off answers 503; never index that.
                if ($response->getStatusCode() >= 400) {
                    break;
                }

                return $response;
            }
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
