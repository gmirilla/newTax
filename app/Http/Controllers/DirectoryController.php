<?php

namespace App\Http\Controllers;

use App\Services\DirectoryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public Shop Directory. Only whitelisted card arrays reach the view. */
class DirectoryController extends Controller
{
    public function index(Request $request, DirectoryService $directory): View
    {
        $data = $request->validate([
            'q'        => 'nullable|string|max:80',
            'state'    => 'nullable|string|max:40',
            'category' => 'nullable|string|max:40',
            'sort'     => 'nullable|in:newest,name',
            'page'     => 'nullable|integer|min:1',
        ]);

        $listings = $directory->search($data['q'] ?? null, $data['state'] ?? null, $data['category'] ?? null, $data['sort'] ?? 'newest');
        $cards    = $listings->getCollection()->map(fn ($s) => $directory->card($s));

        // Only the unfiltered first page is worth indexing; search results are endless variations.
        $filtered = filled($data['q'] ?? null) || filled($data['state'] ?? null) || filled($data['category'] ?? null)
            || ($data['sort'] ?? 'newest') !== 'newest' || (int) ($data['page'] ?? 1) > 1;

        return view('directory.index', [
            'listings' => $listings,
            'cards'    => $cards,
            'filters'  => ['q' => $data['q'] ?? '', 'state' => $data['state'] ?? '', 'category' => $data['category'] ?? '', 'sort' => $data['sort'] ?? 'newest'],
            'filtered' => $filtered,
            'landing'  => null,
            'stateCounts'    => $directory->counts('state'),
            'categoryCounts' => $directory->counts('category'),
        ]);
    }

    /** /directory/state/{slug}: a crawlable page per state. */
    public function state(Request $request, string $slug, DirectoryService $directory): View
    {
        $state = $directory->stateFromSlug($slug);
        abort_if($state === null, 404);

        return $this->landing($request, $directory, 'state', $state,
            "Online shops and services in {$state}",
            "Browse Nigerian online shops and service providers in {$state}, listed on AccountTaxNG. Each listing is reviewed before it appears.",
            "Shops and service providers in {$state} that chose to be listed on AccountTaxNG.");
    }

    /** /directory/category/{key}: a crawlable page per category. */
    public function category(Request $request, string $key, DirectoryService $directory): View
    {
        $label = config('directory.categories')[$key] ?? null;
        abort_if($label === null, 404);

        return $this->landing($request, $directory, 'category', $key,
            "{$label} shops in Nigeria",
            "Find Nigerian online shops and service providers in {$label}, listed on AccountTaxNG. Each listing is reviewed before it appears.",
            "{$label} shops and service providers across Nigeria that chose to be listed on AccountTaxNG.");
    }

    private function landing(Request $request, DirectoryService $directory, string $by, string $value, string $h1, string $description, string $intro): View
    {
        $request->validate(['page' => 'nullable|integer|min:1']);

        $listings = $directory->search(null, $by === 'state' ? $value : null, $by === 'category' ? $value : null, 'newest');
        $cards    = $listings->getCollection()->map(fn ($s) => $directory->card($s));

        // Thin pages stay reachable (so links work) but are kept out of search results.
        $thin     = $listings->total() < (int) config('directory.landing_min_listings');
        $filtered = $thin || $listings->currentPage() > 1;

        return view('directory.index', [
            'listings' => $listings,
            'cards'    => $cards,
            'filters'  => ['q' => '', 'state' => $by === 'state' ? $value : '', 'category' => $by === 'category' ? $value : '', 'sort' => 'newest'],
            'filtered' => $filtered,
            'landing'  => ['by' => $by, 'value' => $value, 'h1' => $h1, 'description' => $description, 'intro' => $intro],
            'stateCounts'    => $directory->counts('state'),
            'categoryCounts' => $directory->counts('category'),
        ]);
    }
}
