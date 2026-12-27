<?php

namespace App\Http\Controllers;

use App\Models\StorefrontProduct;
use App\Models\StorefrontService;
use App\Models\Tenant;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            // Account and tool areas: nothing here is meant for search results.
            'Disallow: /dashboard',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /password',
            'Disallow: /invoice/',
            'Disallow: /quote/',
            'Disallow: /invites/',
            'Disallow: /billing',
            'Disallow: /settings',
            'Disallow: /superadmin',
            'Disallow: /*/cart',
            'Disallow: /*/checkout',
            'Disallow: /*/order/',
            'Disallow: /directory/*/report',
            '',
            'Sitemap: ' . route('sitemap'),
        ];

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(): Response
    {
        $urls = [];

        foreach (['home', 'marketing.features', 'marketing.pricing', 'marketing.sell-online', 'marketing.accountants', 'marketing.about', 'marketing.faq', 'marketing.tax-rules', 'marketing.contact', 'marketing.guides', 'marketing.guide.paye', 'marketing.guide.vat', 'marketing.guide.wht', 'marketing.privacy', 'marketing.terms'] as $name) {
            $urls[] = ['loc' => route($name), 'priority' => $name === 'home' ? '1.0' : '0.7'];
        }

        if (app(\App\Services\DirectoryService::class)->liveCount() > 0) {
            $urls[] = ['loc' => route('directory.index'), 'priority' => '0.6'];

            // Landing pages only once they have enough listings to be worth indexing.
            $directory = app(\App\Services\DirectoryService::class);
            $min = (int) config('directory.landing_min_listings');
            foreach ($directory->counts('state') as $state => $n) {
                if ($n >= $min) {
                    $urls[] = ['loc' => route('directory.state', $directory->stateSlug($state)), 'priority' => '0.5'];
                }
            }
            foreach ($directory->counts('category') as $key => $n) {
                if ($n >= $min) {
                    $urls[] = ['loc' => route('directory.category', $key), 'priority' => '0.5'];
                }
            }
            foreach ($directory->pairs($min) as $pair) {
                $urls[] = ['loc' => route('directory.place', [$directory->stateSlug($pair['state']), $pair['category']]), 'priority' => '0.4'];
            }
        }

        // Public shops that are switched on, plus their published products and services.
        $tenants = Tenant::query()
            ->where('is_active', true)
            ->whereHas('storefront', fn ($q) => $q->where('is_enabled', true))
            ->get()
            ->filter(fn (Tenant $t) => $t->planAllows('storefront'));

        foreach ($tenants as $tenant) {
            $urls[] = ['loc' => route('storefront.index', $tenant->slug), 'priority' => '0.5'];

            StorefrontProduct::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)->where('is_published', true)->get(['id', 'updated_at'])
                ->each(function ($p) use (&$urls, $tenant) {
                    $urls[] = ['loc' => route('storefront.product', [$tenant->slug, $p->id]), 'lastmod' => $p->updated_at, 'priority' => '0.4'];
                });

            StorefrontService::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)->where('is_published', true)->get(['id', 'updated_at'])
                ->each(function ($s) use (&$urls, $tenant) {
                    $urls[] = ['loc' => route('storefront.service', [$tenant->slug, $s->id]), 'lastmod' => $s->updated_at, 'priority' => '0.4'];
                });
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>' . e($u['loc']) . '</loc>';
            if (!empty($u['lastmod'])) {
                $xml .= '<lastmod>' . $u['lastmod']->toAtomString() . '</lastmod>';
            }
            $xml .= '<priority>' . $u['priority'] . '</priority></url>' . "\n";
        }
        $xml .= '</urlset>' . "\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
