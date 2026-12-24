<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Storefront;
use App\Models\StorefrontProduct;
use App\Models\StorefrontService;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Rules and queries for the public Shop Directory. See docs/directory-listing-plan.md.
 */
class DirectoryService
{
    /** Published products + services a shop currently offers. */
    public function publishedItemCount(Tenant $tenant): int
    {
        $products = StorefrontProduct::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)->where('is_published', true)->count();
        $services = StorefrontService::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)->where('is_published', true)->count();

        return $products + $services;
    }

    /**
     * What is still missing before a shop can be submitted. Empty means ready.
     *
     * @return array<string,string> field => message
     */
    public function missing(Tenant $tenant, Storefront $storefront): array
    {
        $missing = [];

        if (! $tenant->is_active || ! $tenant->planAllows('storefront')) {
            $missing['plan'] = 'Your plan must include the online storefront.';
        }
        if (! $storefront->is_enabled) {
            $missing['storefront'] = 'Turn your storefront on first.';
        }
        if (blank($storefront->directory_name)) {
            $missing['directory_name'] = 'Add a directory name.';
        }
        if (blank($storefront->directory_state) || blank($storefront->directory_city)) {
            $missing['directory_location'] = 'Choose a state and enter a city.';
        }
        if (! array_key_exists((string) $storefront->directory_category, config('directory.categories'))) {
            $missing['directory_category'] = 'Choose a business category.';
        }
        if (mb_strlen(trim((string) $storefront->description)) < config('directory.min_description')) {
            $missing['description'] = 'Write a shop description of at least ' . config('directory.min_description') . ' characters.';
        }
        if (blank($storefront->whatsapp_number)) {
            $missing['contact'] = 'Add a WhatsApp number so customers can reach you.';
        }
        if ($this->publishedItemCount($tenant) < config('directory.min_items')) {
            $missing['items'] = 'Publish at least ' . config('directory.min_items') . ' products or services.';
        }

        return $missing;
    }

    /** Plan ids whose features include the storefront. */
    private function storefrontPlanIds(): array
    {
        return Plan::query()->get()->filter(fn (Plan $p) => $p->allows('storefront'))->pluck('id')->all();
    }

    /**
     * Listings the public may see: approved, opted in, shop on, company active, and the plan
     * still allows the storefront. Mirrors Tenant::subscriptionActive().
     */
    public function visibleQuery(): Builder
    {
        $minItems = (int) config('directory.min_items');

        return Storefront::withoutGlobalScope('tenant')
            ->join('tenants', 'tenants.id', '=', 'storefronts.tenant_id')
            ->select('storefronts.*', 'tenants.slug as tenant_slug', 'tenants.phone as tenant_phone', 'tenants.address as tenant_address')
            ->where('storefronts.directory_opt_in', true)
            ->where('storefronts.directory_status', Storefront::DIR_APPROVED)
            ->where('storefronts.is_enabled', true)
            ->where('tenants.is_active', true)
            ->whereIn('tenants.plan_id', $this->storefrontPlanIds() ?: [0])
            ->where(function ($q) {
                $q->where(function ($q) {
                    $q->whereIn('tenants.subscription_status', ['active', 'cancelled', 'suspended'])
                      ->where(function ($q) {
                          $q->whereNull('tenants.subscription_expires_at')
                            ->orWhere('tenants.subscription_expires_at', '>', now()->subDays(7));
                      });
                })->orWhere(function ($q) {
                    $q->where('tenants.subscription_status', 'trialing')
                      ->where('tenants.trial_ends_at', '>', now());
                });
            })
            ->whereRaw(
                '((select count(*) from storefront_products sp where sp.tenant_id = storefronts.tenant_id and sp.is_published = ?)'
                . ' + (select count(*) from storefront_services ss where ss.tenant_id = storefronts.tenant_id and ss.is_published = ? and ss.deleted_at is null)) >= ?',
                [true, true, $minItems]
            );
    }

    public function search(?string $q, ?string $state, ?string $category, string $sort = 'newest'): LengthAwarePaginator
    {
        $query = $this->visibleQuery();

        if ($state && in_array($state, config('nigeria_states'), true)) {
            $query->where('storefronts.directory_state', $state);
        }
        if ($category && array_key_exists($category, config('directory.categories'))) {
            $query->where('storefronts.directory_category', $category);
        }

        $q = trim((string) $q);
        if ($q !== '') {
            $term = '%' . addcslashes(mb_substr($q, 0, 80), '\\%_') . '%';
            $categoryKeys = collect(config('directory.categories'))
                ->filter(fn ($label) => mb_stripos($label, $q) !== false)->keys()->all();

            $query->where(function ($w) use ($term, $categoryKeys) {
                $w->where('storefronts.directory_name', db_like(), $term)
                  ->orWhere('storefronts.directory_tagline', db_like(), $term)
                  ->orWhere('storefronts.directory_keywords', db_like(), $term)
                  ->orWhere('storefronts.directory_city', db_like(), $term);
                if ($categoryKeys) {
                    $w->orWhereIn('storefronts.directory_category', $categoryKeys);
                }
            });
        }

        $sort === 'name'
            ? $query->orderBy('storefronts.directory_name')
            : $query->orderByDesc('storefronts.directory_approved_at')->orderByDesc('storefronts.id');

        return $query->paginate((int) config('directory.per_page'))->withQueryString();
    }

    // ── Landing pages (state / category) ─────────────────────────────────────

    public function stateSlug(string $state): string
    {
        return \Illuminate\Support\Str::slug($state);
    }

    public function stateFromSlug(string $slug): ?string
    {
        return collect(config('nigeria_states'))->first(fn ($s) => $this->stateSlug($s) === $slug);
    }

    /** Live listings per state or category, keyed by value. Only values with listings appear. */
    public function counts(string $by): array
    {
        $column = $by === 'state' ? 'directory_state' : 'directory_category';
        $valid  = $by === 'state' ? config('nigeria_states') : array_keys(config('directory.categories'));

        return $this->visibleQuery()->toBase()
            ->reorder()->select("storefronts.$column as k", \Illuminate\Support\Facades\DB::raw('count(*) as n'))
            ->groupBy("storefronts.$column")->get()
            ->filter(fn ($r) => in_array($r->k, $valid, true))
            ->mapWithKeys(fn ($r) => [$r->k => (int) $r->n])->all();
    }

    /**
     * Badge data for a shop's own pages, or null unless its listing is publicly visible right now
     * (so a suspended or lapsed shop never claims to be listed).
     */
    public function badgeFor(Tenant $tenant): ?array
    {
        $listing = $this->visibleQuery()->where('storefronts.tenant_id', $tenant->id)->first();
        if (! $listing) {
            return null;
        }

        return [
            'directory_url' => route('directory.index'),
            'state'         => $listing->directory_state,
            'state_url'     => route('directory.state', $this->stateSlug($listing->directory_state)),
        ];
    }

    public function liveCount(): int
    {
        return $this->visibleQuery()->count();
    }

    /** Whether the site-wide link should show; cached because the footer renders on every page. */
    public function showNavLink(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('directory.nav_link', 600, fn () => $this->liveCount() >= (int) config('directory.nav_min_listings'));
    }

    /**
     * The only data a public card may carry. Never pass a model to the view.
     * Needs the extra columns added by visibleQuery().
     */
    public function card(Storefront $s): array
    {
        $phone = $s->directory_show_phone ? ($s->tenant_phone ?? null) : null;

        return [
            'id'        => $s->id,
            'name'      => $s->directory_name,
            'tagline'   => $s->directory_tagline,
            'category'  => $s->directoryCategoryLabel(),
            'city'      => $s->directory_city,
            'state'     => $s->directory_state,
            'url'       => route('storefront.index', $s->tenant_slug),
            'banner'    => $s->banner_image ? Storage::url($s->banner_image) : null,
            'whatsapp'  => $s->directory_show_whatsapp && $s->whatsapp_number
                ? 'https://wa.me/' . preg_replace('/\D+/', '', $s->whatsapp_number) : null,
            'phone'     => $phone,
            'address'   => $s->directory_show_address && $s->pickup_enabled ? $s->pickup_address : null,
        ];
    }
}
