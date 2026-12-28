<?php

namespace App\Http\Controllers;

use App\Services\DirectoryReviews;
use App\Services\DirectoryService;
use App\Services\DirectoryStats;
use App\Support\DirectoryFilters;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Public Shop Directory. Only whitelisted card arrays reach the view. */
class DirectoryController extends Controller
{
    public function __construct(private readonly DirectoryService $directory, private readonly DirectoryStats $stats) {}

    public function index(Request $request): View
    {
        $data = $request->validate([
            'q'        => 'nullable|string|max:80',
            'state'    => 'nullable|string|max:40',
            'category' => 'nullable|string|max:40',
            'delivers' => 'nullable|string|max:40',
            'type'     => 'nullable|in:product,service',
            'pickup'   => 'nullable|boolean',
            'view'     => 'nullable|in:shops,items',
            'sort'     => 'nullable|in:best,newest,name,price',
            'page'     => 'nullable|integer|min:1',
        ]);

        // Only the plain first page is worth indexing; search results are endless variations.
        $plain = collect($data)->except('page')->filter(fn ($v) => filled($v))->isEmpty() && (int) ($data['page'] ?? 1) === 1;

        return $this->page($data, ! $plain, null);
    }

    /** /directory/state/{slug}: a crawlable page per state. */
    public function state(Request $request, string $slug): View
    {
        $state = $this->directory->stateFromSlug($slug);
        abort_if($state === null, 404);

        return $this->landing($request, ['state' => $state],
            "Online shops and services in {$state}",
            "Browse Nigerian online shops and service providers in {$state}, listed on AccountTaxNG. Each listing is reviewed before it appears.",
            "Shops and service providers in {$state} that chose to be listed on AccountTaxNG.");
    }

    /** /directory/category/{key}: a crawlable page per category. */
    public function category(Request $request, string $key): View
    {
        $label = config('directory.categories')[$key] ?? null;
        abort_if($label === null, 404);

        return $this->landing($request, ['category' => $key],
            "{$label} shops in Nigeria",
            "Find Nigerian online shops and service providers in {$label}, listed on AccountTaxNG. Each listing is reviewed before it appears.",
            "{$label} shops and service providers across Nigeria that chose to be listed on AccountTaxNG.");
    }

    /** /directory/state/{slug}/{key}: one category in one state, "Food shops in Lagos". */
    public function place(Request $request, string $slug, string $key): View
    {
        $state = $this->directory->stateFromSlug($slug);
        $label = config('directory.categories')[$key] ?? null;
        abort_if($state === null || $label === null, 404);

        return $this->landing($request, ['state' => $state, 'category' => $key],
            "{$label} shops in {$state}",
            "Find {$label} shops and service providers in {$state}, listed on AccountTaxNG. Each listing is reviewed before it appears.",
            "{$label} shops and service providers in {$state} that chose to be listed on AccountTaxNG.");
    }

    /** One shop at a glance. Opens as a panel over the results, or as its own page without JavaScript. */
    public function show(Request $request, int $storefront): View
    {
        $shop = $this->directory->find($storefront);
        abort_if($shop === null, 404);

        $this->stats->count($request, [$shop->id], 'looks');

        return view($request->boolean('panel') ? 'directory._look' : 'directory.show', ['s' => $this->directory->look($shop)]);
    }

    /** A visitor followed a link to the shop or its WhatsApp. Sent by marketing.js; only adds to a daily total. */
    public function hit(Request $request): Response
    {
        $data = $request->validate(['shop' => 'required|integer|between:1,9999999999', 'kind' => 'required|in:visits,whatsapp']);
        if ($this->directory->find((int) $data['shop'])) {
            $this->stats->count($request, [$data['shop']], $data['kind']);
        }

        return response()->noContent();
    }

    public function reviews(int $storefront): View
    {
        $shop = $this->directory->find($storefront);
        abort_if($shop === null || ! $shop->directory_show_reviews, 404);
        $page = $this->directory->publishedReviews($shop)->paginate(10);

        return view('directory.reviews', [
            's'       => $this->directory->card($shop),
            'rating'  => app(DirectoryReviews::class)->labels(collect([$shop]))->first(),
            'page'    => $page,
            'reviews' => $page->getCollection()->map(fn ($r) => DirectoryReviews::card($r, $shop->directory_name)),
        ]);
    }

    /** Shops saved on the visitor's device. The list lives in their browser; we only look the ids up. */
    public function saved(Request $request): View
    {
        $ids = $request->validate(['ids' => ['nullable', 'string', 'max:700', 'regex:/^\d{1,10}(,\d{1,10})*$/']])['ids'] ?? '';
        $ids = array_slice(array_values(array_unique(array_map('intval', array_filter(explode(',', $ids))))), 0, (int) config('directory.saved_max'));

        if (! $request->boolean('panel')) {
            return view('directory.saved');
        }
        $cards = $this->directory->saved($ids);

        return view('directory._saved', ['cards' => $cards, 'gone' => count($ids) - $cards->count()]);
    }

    private function landing(Request $request, array $where, string $h1, string $description, string $intro): View
    {
        $page = $request->validate(['page' => 'nullable|integer|min:1']);

        return $this->page($where + $page, null, compact('where', 'h1', 'description', 'intro'));
    }

    /** @param bool|null $noindex null = decide from how many shops a landing page has */
    private function page(array $data, ?bool $noindex, ?array $landing): View
    {
        $filters  = $this->directory->clean($data);
        $view     = $data['view'] ?? 'shops';
        $sort     = $data['sort'] ?? 'best';
        $showing  = new DirectoryFilters($filters, $view, $sort);

        // Both totals are on the page, so shoppers can see the other view has something in it.
        $shops = $view === 'shops' ? $this->directory->search($filters, $sort) : null;
        $items = $this->directory->searchItems($filters, $sort);
        $listings = $shops ?? $items;
        $total    = ['shops' => $shops?->total() ?? $this->directory->countShops($filters), 'items' => $items->total()];

        // Thin pages stay reachable (so links work) but are kept out of search results.
        $noindex ??= $listings->total() < (int) config('directory.landing_min_listings') || $listings->currentPage() > 1;

        $liveShops = $this->directory->liveCount();
        $mixed     = $view === 'shops' && ! $landing && ! $showing->any() && $listings->currentPage() === 1
            && $total['items'] > 0 && $liveShops < (int) config('directory.mixed_below');

        // Sponsored shops only top the normal first page, and are not repeated below it.
        $sponsored = $shops && $sort === 'best' && $listings->currentPage() === 1 ? $this->directory->sponsored($filters) : collect();
        $organic   = $shops ? $shops->getCollection()->whereNotIn('id', $sponsored->pluck('id')) : collect();
        $this->stats->count(request(), $shops ? $sponsored->concat($organic)->pluck('id')->all()
            : $this->directory->storefrontIds($items->getCollection()->pluck('tenant_id')->unique()->all()), 'views');

        return view('directory.index', [
            'listings'  => $listings,
            'cards'     => $this->directory->cards($organic->values(), $filters['q'], $filters['delivers']),
            'sponsored' => $this->directory->cards($sponsored, $filters['q'], $filters['delivers']),
            'itemCards' => $view === 'items' ? $this->directory->itemCards($items->getCollection())
                : ($mixed ? $this->directory->itemCards($items->getCollection()->take(8)) : collect()),
            'total'     => $total,
            'view'      => $view,
            'sort'      => $sort,
            'filters'   => $filters,
            'showing'   => $showing,
            'suggestions' => $listings->total() === 0 ? $this->suggestions($showing) : [],
            'filtered'  => $noindex,
            'landing'   => $landing,
            'liveShops' => $liveShops,
            // A landing page counts within itself: categories in this state, states with this category.
            'stateCounts'    => $this->directory->counts('state', ['category' => $landing['where']['category'] ?? null]),
            'categoryCounts' => $this->directory->counts('category', ['state' => $landing['where']['state'] ?? null]),
        ]);
    }

    /** For an empty result: which single filter, if dropped, would find something. */
    private function suggestions(DirectoryFilters $showing): array
    {
        $chips = $showing->chips();
        if (count($chips) < 2) {
            return []; // Dropping the only choice is just "see every shop", which the page offers anyway.
        }

        $out = [];
        foreach ($chips as $chip) {
            $n = $this->directory->countShops($chip['without']);
            if ($n > 0) {
                $out[] = ['label' => $chip['label'], 'url' => $chip['url'], 'count' => $n];
            }
        }

        return $out;
    }
}
