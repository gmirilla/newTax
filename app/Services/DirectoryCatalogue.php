<?php

namespace App\Services;

use App\Models\StorefrontProduct;
use App\Models\StorefrontProductImage;
use App\Models\StorefrontServiceImage;
use App\Support\SearchTerms;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Products and services as the public directory sees them. Every query starts from items(), which is
 * the only place that decides whether an item may appear: published, not held back by moderation,
 * and from a shop whose owner lets items show.
 */
class DirectoryCatalogue
{
    public const TYPES = ['product', 'service'];

    /** @var array{tenant:int,show:bool}|null */
    private ?array $preview = null;

    /**
     * The same catalogue for one shop that may not be public yet, for its owner or a moderator.
     * Held and hidden items stay out, exactly as they would once the listing is live.
     */
    public function previewing(int $tenantId, bool $showItems): static
    {
        $copy = clone $this;
        $copy->preview = ['tenant' => $tenantId, 'show' => $showItems];

        return $copy;
    }

    /** Rows: type, id, tenant_id, name, price (null = ask the shop), vat, sort_order, listed_at. */
    private function items(?string $type = null): Builder
    {
        $products = DB::table('storefront_products as p')
            ->join('inventory_items as i', 'i.id', '=', 'p.inventory_item_id')
            ->where('p.is_published', true)->where('i.is_active', true)->whereNull('i.deleted_at')
            ->selectRaw("'product' as type, p.id, p.tenant_id, i.name, i.selling_price as price, p.vat_applicable as vat, p.sort_order, p.created_at as listed_at");

        $services = DB::table('storefront_services as p')
            ->where('p.is_published', true)->whereNull('p.deleted_at')
            ->selectRaw("'service' as type, p.id, p.tenant_id, p.name, case when p.price_on_request = ? then null else p.price end as price, p.vat_applicable as vat, p.sort_order, p.created_at as listed_at", [true]);

        foreach ([$products, $services] as $query) {
            if ($this->preview) {
                $query->where('p.tenant_id', $this->preview['show'] ? $this->preview['tenant'] : 0);
            } else {
                $query->join('storefronts as sf', 'sf.tenant_id', '=', 'p.tenant_id')
                    ->where('sf.directory_show_items', true)->where('sf.directory_items_from', '<=', now());
            }
            $query->where(fn ($q) => $q->whereNull('p.directory_hold')->orWhere('p.directory_hold', StorefrontProduct::DIR_CLEARED));
        }

        return match ($type) {
            'product' => $products,
            'service' => $services,
            default   => $products->unionAll($services),
        };
    }

    private function from(?string $type = null): Builder
    {
        return DB::query()->fromSub($this->items($type), 'it');
    }

    /** Tenants with an item whose name contains the pattern, for matching shops by what they sell. */
    public function tenantsSelling(string $pattern): Builder
    {
        return $this->from()->where('it.name', db_like(), $pattern)->select('it.tenant_id');
    }

    /**
     * Item results. $shops is the already filtered query of visible shops.
     *
     * @param list<string> $patterns
     */
    public function search(EloquentBuilder $shops, array $patterns, ?string $type, string $sort): LengthAwarePaginator
    {
        $shops = $shops->toBase()->reorder()->select('storefronts.tenant_id', 'storefronts.directory_name', 'storefronts.directory_city', 'storefronts.directory_state', 'storefronts.directory_rank');
        $query = $this->from($type)->joinSub($shops, 's', 's.tenant_id', '=', 'it.tenant_id')->select('it.*');

        // Each word may match the item, its shop or the place, so "cake yaba" works.
        foreach ($patterns as $pattern) {
            $query->where(function ($q) use ($pattern) {
                foreach (['it.name', 's.directory_name', 's.directory_city', 's.directory_state'] as $column) {
                    $q->orWhere($column, db_like(), $pattern);
                }
            });
        }

        if ($sort === 'price') {
            $query->orderByRaw('case when it.price is null then 1 else 0 end')->orderBy('it.price');
        } elseif ($sort === 'newest') {
            $query->orderByDesc('it.listed_at');
        } else {
            [$match, $bindings] = $patterns ? $this->nameMatch($patterns) : [null, []];
            $today = [now()->toDateString()];
            $turn  = $this->rotation('it.type, it.id');
            if ($match) {
                $query->orderByRaw("$match desc", $bindings);
            }
            // One item from each shop, then a second from each, so a big shop cannot fill the page.
            $query->orderByRaw('row_number() over (partition by it.tenant_id' . ($match ? ", $match" : '') . " order by $turn)", [...$bindings, ...$today])
                ->orderByDesc('s.directory_rank')->orderByRaw($turn, $today);
        }

        return $query->orderBy('it.type')->orderBy('it.id')
            ->paginate((int) config('directory.items_per_page'))->withQueryString();
    }

    /**
     * Up to $limit items for each shop: search matches first, then ones with a photo.
     *
     * @param  list<string> $patterns
     * @return Collection<int,Collection> tenant id => rows
     */
    public function previews(array $tenantIds, array $patterns = [], int $limit = 3): Collection
    {
        if (! $tenantIds) {
            return collect();
        }

        [$match, $bindings] = $patterns ? $this->nameMatch($patterns) : ['0', []];
        $photo = "case when (it.type = 'product' and exists (select 1 from storefront_product_images pi where pi.storefront_product_id = it.id))"
            . " or (it.type = 'service' and exists (select 1 from storefront_service_images si where si.storefront_service_id = it.id)) then 1 else 0 end";

        $ranked = $this->from()->whereIn('it.tenant_id', $tenantIds)
            ->selectRaw("it.*, $match as matched", $bindings)
            ->selectRaw("row_number() over (partition by it.tenant_id order by $match desc, $photo desc, it.sort_order, it.type, it.id) as place", $bindings);

        return DB::query()->fromSub($ranked, 'r')->where('r.place', '<=', $limit)
            ->orderBy('r.tenant_id')->orderBy('r.place')->get()->groupBy('tenant_id');
    }

    /** @return Collection<int,string> tenant id => lowest listed price */
    public function lowestPrices(array $tenantIds): Collection
    {
        return $this->from()->whereIn('it.tenant_id', $tenantIds ?: [0])->where('it.price', '>', 0)
            ->groupBy('it.tenant_id')->selectRaw('it.tenant_id, min(it.price) as low')->pluck('low', 'tenant_id');
    }

    public function countFor(int $tenantId): int
    {
        return $this->from()->where('it.tenant_id', $tenantId)->count();
    }

    /** One item, only if the public can see it. The caller checks that its shop is visible too. */
    public function find(string $type, int $id): ?object
    {
        return in_array($type, self::TYPES, true) ? $this->from($type)->where('it.id', $id)->first() : null;
    }

    /**
     * First photo of each item.
     *
     * @return array<string,string> "type:id" => URL
     */
    public function photos(Collection $items): array
    {
        $photos = [];
        foreach (['product' => StorefrontProductImage::class, 'service' => StorefrontServiceImage::class] as $type => $model) {
            $key = "storefront_{$type}_id";
            $ids = $items->where('type', $type)->pluck('id')->all();
            if (! $ids) {
                continue;
            }
            foreach ($model::withoutGlobalScope('tenant')->whereIn($key, $ids)->orderBy('sort_order')->orderBy('id')->get() as $image) {
                $photos["$type:" . $image->{$key}] ??= $image->thumbUrl();
            }
        }

        return $photos;
    }

    /** A shuffle that changes daily but holds still while someone pages through. Takes one date binding. */
    public function rotation(string $columns): string
    {
        return "md5(concat($columns, cast(? as char(10))))";
    }

    /** @return array{string,list<string>} SQL that is 1 when the item's own name has every word */
    private function nameMatch(array $patterns): array
    {
        $like = db_like();

        return ['case when ' . implode(' and ', array_fill(0, count($patterns), "it.name $like ?")) . ' then 1 else 0 end', $patterns];
    }
}
