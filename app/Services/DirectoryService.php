<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Storefront;
use App\Models\StorefrontProduct;
use App\Models\StorefrontService;
use App\Models\Tenant;
use App\Support\SearchTerms;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Rules and queries for the public Shop Directory. See docs/directory-listing-plan.md.
 */
class DirectoryService
{
    public function __construct(private readonly DirectoryCatalogue $catalogue) {}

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
            ->select('storefronts.*', 'tenants.slug as tenant_slug', 'tenants.phone as tenant_phone', 'tenants.logo as tenant_logo', 'tenants.invoice_accent_color as tenant_colour')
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

    /**
     * Shops matching the filters: q, state, category, delivers (a state), pickup, type (product|service).
     * Unknown values are ignored rather than returning nothing.
     */
    private function matching(array $f): Builder
    {
        $query = $this->visibleQuery();
        $f     = $this->clean($f);

        if ($f['state']) {
            $query->where('storefronts.directory_state', $f['state']);
        }
        if ($f['category']) {
            $query->where('storefronts.directory_category', $f['category']);
        }
        if ($f['delivers']) {
            $query->where('storefronts.delivery_enabled', true)->whereJsonContains('storefronts.delivery_states', $f['delivers']);
        }
        if ($f['pickup']) {
            $query->where('storefronts.pickup_enabled', true);
        }
        if ($f['type']) {
            $query->whereExists(fn ($q) => $f['type'] === 'product'
                ? $q->selectRaw('1')->from('storefront_products as x')->whereColumn('x.tenant_id', 'storefronts.tenant_id')->where('x.is_published', true)
                : $q->selectRaw('1')->from('storefront_services as x')->whereColumn('x.tenant_id', 'storefronts.tenant_id')->where('x.is_published', true)->whereNull('x.deleted_at'));
        }

        return $query;
    }

    /** @return array{q:string,state:?string,category:?string,delivers:?string,pickup:bool,type:?string} */
    public function clean(array $f): array
    {
        $state = fn ($v) => in_array($v, config('nigeria_states'), true) ? $v : null;

        return [
            'q'        => trim((string) ($f['q'] ?? '')),
            'state'    => $state($f['state'] ?? null),
            'category' => array_key_exists((string) ($f['category'] ?? ''), config('directory.categories')) ? $f['category'] : null,
            'delivers' => $state($f['delivers'] ?? null),
            'pickup'   => (bool) ($f['pickup'] ?? false),
            'type'     => in_array($f['type'] ?? null, DirectoryCatalogue::TYPES, true) ? $f['type'] : null,
        ];
    }

    private function searchQuery(array $f): Builder
    {
        $query = $this->matching($f);

        // Every word must be found somewhere: the listing itself, its category, or something it sells.
        foreach (SearchTerms::words($f['q'] ?? '') as $word) {
            $pattern    = SearchTerms::pattern($word);
            $categories = collect(config('directory.categories'))->filter(fn ($label) => mb_stripos($label, $word) !== false)->keys()->all();

            $query->where(function ($w) use ($pattern, $categories) {
                foreach (['directory_name', 'directory_tagline', 'directory_keywords', 'directory_city', 'directory_state'] as $column) {
                    $w->orWhere("storefronts.$column", db_like(), $pattern);
                }
                if ($categories) {
                    $w->orWhereIn('storefronts.directory_category', $categories);
                }
                $w->orWhereIn('storefronts.tenant_id', $this->catalogue->tenantsSelling($pattern));
            });
        }

        return $query;
    }

    /** Sort: best (name matches first, then a daily shuffle so every shop gets a turn), newest, name. */
    public function search(array $filters, string $sort = 'best'): LengthAwarePaginator
    {
        $query = $this->searchQuery($filters);

        if ($sort === 'name') {
            $query->orderBy('storefronts.directory_name');
        } elseif ($sort === 'newest') {
            $query->orderByDesc('storefronts.directory_approved_at');
        } else {
            if ($q = trim((string) ($filters['q'] ?? ''))) {
                $query->orderByRaw('case when storefronts.directory_name ' . db_like() . ' ? then 0 else 1 end', [SearchTerms::pattern($q)]);
            }
            $query->orderByRaw($this->catalogue->rotation('storefronts.id'), [now()->toDateString()]);
        }

        return $query->orderByDesc('storefronts.id')->paginate((int) config('directory.per_page'))->withQueryString();
    }

    public function countShops(array $filters): int
    {
        return $this->searchQuery($filters)->count();
    }

    /** Products and services from shops matching the filters. */
    public function searchItems(array $filters, string $sort = 'best'): LengthAwarePaginator
    {
        $f = $this->clean($filters);

        return $this->catalogue->search($this->matching($f), SearchTerms::patterns($f['q']), $f['type'], $sort);
    }

    // ── Landing pages (state / category) ─────────────────────────────────────

    public function stateSlug(string $state): string
    {
        return Str::slug($state);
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
     * Cards for a page of shops, with a few of their items.
     *
     * @param Collection<int,Storefront> $shops
     */
    public function cards(Collection $shops, ?string $q = null, ?string $delivers = null): Collection
    {
        $ids      = $shops->pluck('tenant_id')->all();
        $previews = $this->catalogue->previews($ids, SearchTerms::patterns($q));
        $prices   = $this->catalogue->lowestPrices($ids);
        $photos   = $this->catalogue->photos($previews->flatten(1));

        return $shops->map(function (Storefront $s) use ($previews, $prices, $photos, $delivers) {
            $rows  = $previews->get($s->tenant_id, collect());
            $items = $rows->map(fn ($i) => $this->item($i, $s, $photos));

            return [
                'items'      => $items->all(),
                'match'      => $rows->search(fn ($i) => (int) $i->matched === 1) === 0 ? $items->first() : null,
                'from_price' => isset($prices[$s->tenant_id]) ? $this->naira($prices[$s->tenant_id]) : null,
                'delivery'   => $this->deliveryText($s, $delivers),
            ] + $this->card($s);
        })->values();
    }

    /** Cards for a page of items. */
    public function itemCards(Collection $rows): Collection
    {
        $shops  = $this->visibleQuery()->whereIn('storefronts.tenant_id', $rows->pluck('tenant_id')->unique())->get()->keyBy('tenant_id');
        $photos = $this->catalogue->photos($rows);

        return $rows->filter(fn ($i) => $shops->has($i->tenant_id))
            ->map(fn ($i) => $this->item($i, $shops[$i->tenant_id], $photos))->values();
    }

    /** An item from a listing that is publicly visible, or null. */
    public function publicItem(Storefront $s, string $type, int $id): ?array
    {
        $row = $this->catalogue->find($type, $id);

        return $row && (int) $row->tenant_id === (int) $s->tenant_id ? $this->item($row, $s, []) : null;
    }

    /** The only data an item may carry. */
    private function item(object $i, Storefront $s, array $photos): array
    {
        return [
            'type'    => $i->type,
            'id'      => (int) $i->id,
            'name'    => $i->name,
            'price'   => $i->price === null ? null : $this->naira($i->price),
            'vat'     => $i->price !== null && $i->vat && $s->vat_applicable,
            'photo'   => $photos["{$i->type}:{$i->id}"] ?? null,
            'url'     => route("storefront.{$i->type}", [$s->tenant_slug, $i->id]),
            'shop'    => $s->directory_name,
            'shop_id' => $s->id,
            'shop_url' => route('storefront.index', $s->tenant_slug),
            'place'   => "{$s->directory_city}, {$s->directory_state}",
        ];
    }

    private function naira(string|float|int $amount): string
    {
        $amount = (float) $amount;

        return '₦' . number_format($amount, floor($amount) === $amount ? 0 : 2);
    }

    private function deliveryText(Storefront $s, ?string $delivers): ?string
    {
        $states = $s->delivery_enabled ? (array) $s->delivery_states : [];
        $near   = $delivers ?: $s->directory_state;

        return match (true) {
            count($states) >= count(config('nigeria_states')) => 'Delivers nationwide',
            in_array($near, $states, true) => 'Delivers in ' . $near . (count($states) > 1 ? ' and ' . (count($states) - 1) . ' more ' . Str::plural('state', count($states) - 1) : ''),
            $states !== []          => 'Delivers to ' . count($states) . ' ' . Str::plural('state', count($states)),
            (bool) $s->pickup_enabled => 'Pickup in ' . $s->directory_city,
            default                 => null,
        };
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
            'banner'    => $s->banner_image ? Storage::url($s->banner_thumb ?: $s->banner_image) : null,
            'logo'      => $s->tenant_logo ? Storage::url($s->tenant_logo) : null,
            // Goes into a style attribute, so only a plain hex colour is allowed through.
            'colour'    => preg_match('/^#[0-9a-f]{6}$/i', (string) $s->tenant_colour) ? $s->tenant_colour : '#0a5c3a',
            'whatsapp'  => $s->directory_show_whatsapp && $s->whatsapp_number
                ? 'https://wa.me/' . preg_replace('/\D+/', '', $s->whatsapp_number) : null,
            'phone'     => $phone,
            'address'   => $s->directory_show_address && $s->pickup_enabled ? $s->pickup_address : null,
        ];
    }
}
