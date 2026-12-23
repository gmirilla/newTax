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
        ]);
    }
}
