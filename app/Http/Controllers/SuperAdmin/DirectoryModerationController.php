<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\DirectoryListingDecision;
use App\Models\AuditLog;
use App\Models\DirectoryFeature;
use App\Models\DirectoryReport;
use App\Models\DirectoryReview;
use App\Models\Storefront;
use App\Services\DirectoryFeatures;
use App\Services\DirectoryItemModeration;
use App\Services\DirectoryRanking;
use App\Services\DirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class DirectoryModerationController extends Controller
{
    public function index(Request $request, DirectoryService $directory, DirectoryItemModeration $items): View
    {
        $tab = in_array($request->query('tab'), ['pending', 'approved', 'rejected', 'suspended', 'items', 'auto', 'reviews', 'sponsored'], true)
            ? $request->query('tab') : 'pending';

        $listings = Storefront::withoutGlobalScope('tenant')
            ->with('tenant:id,name,slug,email')
            ->when($tab === 'auto', fn ($q) => $q->where('directory_status', Storefront::DIR_APPROVED)->whereNotNull('directory_auto_approved_at'),
                fn ($q) => $q->where('directory_status', $tab))
            ->orderBy($tab === 'auto' ? 'directory_auto_approved_at' : 'directory_submitted_at')
            ->paginate(20)->withQueryString();

        $counts = Storefront::withoutGlobalScope('tenant')
            ->whereIn('directory_status', ['pending', 'approved', 'rejected', 'suspended'])
            ->selectRaw('directory_status, COUNT(*) as total')
            ->groupBy('directory_status')->pluck('total', 'directory_status');

        $itemCounts = $listings->getCollection()->mapWithKeys(
            fn (Storefront $s) => [$s->id => $s->tenant ? $directory->publishedItemCount($s->tenant) : 0]
        );

        $itemQueue = $items->queue();

        $reports = DirectoryReport::query()
            ->whereNull('item_type')
            ->whereIn('storefront_id', $listings->getCollection()->pluck('id'))
            ->where('status', DirectoryReport::OPEN)
            ->orderBy('created_at')
            ->get(['storefront_id', 'reason', 'details', 'created_at'])
            ->groupBy('storefront_id');

        $extra = [
            'autoCount'   => Storefront::withoutGlobalScope('tenant')->where('directory_status', Storefront::DIR_APPROVED)->whereNotNull('directory_auto_approved_at')->count(),
            'reviewCount' => DirectoryReview::where('status', DirectoryReview::PENDING)->count(),
            'reviews'     => $tab === 'reviews' ? DirectoryReview::with(['storefront' => fn ($q) => $q->withoutGlobalScope('tenant')])
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->paginate(20)->withQueryString() : null,
            'features'    => $tab === 'sponsored' ? DirectoryFeature::with(['storefront' => fn ($q) => $q->withoutGlobalScope('tenant')])
                ->where('status', '!=', DirectoryFeature::PENDING)->latest('id')->paginate(20)->withQueryString() : null,
        ];

        return view('superadmin.directory.index', compact('listings', 'tab', 'counts', 'itemCounts', 'reports', 'itemQueue') + $extra);
    }

    /** One listing with everything needed to decide: what shoppers will see, every item, and its history. */
    public function review(int $storefront, DirectoryService $directory, DirectoryItemModeration $items): View
    {
        $listing = $this->find($storefront);
        abort_unless($listing->tenant, 404);

        return view('superadmin.directory.review', [
            'l'         => $listing,
            'items'     => $items->allFor($listing),
            'itemCount' => $directory->publishedItemCount($listing->tenant),
            'sponsored' => DirectoryFeature::current()->where('storefront_id', $listing->id)->max('ends_at'),
            'missing'   => $directory->missing($listing->tenant, $listing),
            'reports'   => DirectoryReport::where('storefront_id', $listing->id)->whereNull('item_type')->latest()->limit(50)->get(),
            'history'   => AuditLog::with('user:id,name')->where('auditable_type', Storefront::class)->where('auditable_id', $listing->id)
                ->where(fn ($q) => $q->where('event', 'like', 'directory_listing_%')->orWhere('event', 'like', 'directory_feature_%'))->latest('id')->limit(30)->get(),
        ]);
    }

    /** The card and quick look exactly as shoppers would see them, for the frame on the review page. */
    public function preview(int $storefront, DirectoryService $directory): View
    {
        $listing = $this->find($storefront);
        abort_unless($listing->tenant, 404);
        $preview = $directory->preview($listing, $listing->tenant);

        return view('directory.preview', ['c' => $preview['card'], 's' => $preview['look']]);
    }

    public function approve(Request $request, int $storefront): RedirectResponse
    {
        $listing = $this->find($storefront);
        abort_unless($listing->directory_opt_in && $listing->directory_status === Storefront::DIR_PENDING, 422, 'Only a pending listing can be approved.');

        return $this->transition($request, $listing, Storefront::DIR_APPROVED, null, 'directory_listing_approved');
    }

    public function reject(Request $request, int $storefront): RedirectResponse
    {
        $listing = $this->find($storefront);
        $note    = $request->validate(['note' => 'required|string|max:1000'])['note'];
        abort_unless($listing->directory_status === Storefront::DIR_PENDING, 422, 'Only a pending listing can be rejected.');

        return $this->transition($request, $listing, Storefront::DIR_REJECTED, $note, 'directory_listing_rejected');
    }

    public function suspend(Request $request, int $storefront): RedirectResponse
    {
        $listing = $this->find($storefront);
        $note    = $request->validate(['note' => 'required|string|max:1000'])['note'];
        abort_unless($listing->directory_status === Storefront::DIR_APPROVED, 422, 'Only a live listing can be suspended.');

        return $this->transition($request, $listing, Storefront::DIR_SUSPENDED, $note, 'directory_listing_suspended');
    }

    public function reinstate(Request $request, int $storefront): RedirectResponse
    {
        $listing = $this->find($storefront);
        abort_unless($listing->directory_status === Storefront::DIR_SUSPENDED, 422, 'Only a suspended listing can be reinstated.');

        return $this->transition($request, $listing, Storefront::DIR_APPROVED, null, 'directory_listing_reinstated');
    }

    /** A person has now looked at an edit that went live by itself. */
    public function checked(int $storefront): RedirectResponse
    {
        $listing = $this->find($storefront);
        $listing->update(['directory_auto_approved_at' => null]);
        AuditLog::record('directory_listing_checked', $listing, [], [], 'directory', $listing->tenant_id);

        return back()->with('success', 'Marked as checked.');
    }

    public function publishReview(int $review): RedirectResponse
    {
        $review = DirectoryReview::findOrFail($review);
        $review->update(['status' => DirectoryReview::PUBLISHED, 'hidden_reason' => null, 'published_at' => $review->published_at ?? now()]);

        return $this->reviewDecided($review, 'directory_review_published', 'Review published.');
    }

    /** For reviews that break the rules, not for ones a shop dislikes. */
    public function hideReview(Request $request, int $review): RedirectResponse
    {
        $note   = $request->validate(['note' => 'required|string|max:255'])['note'];
        $review = DirectoryReview::findOrFail($review);
        $review->update(['status' => DirectoryReview::HIDDEN, 'hidden_reason' => $note]);

        return $this->reviewDecided($review, 'directory_review_hidden', 'Review hidden.');
    }

    public function removeReply(int $review): RedirectResponse
    {
        $review = DirectoryReview::findOrFail($review);
        $review->update(['reply' => null, 'replied_at' => null]);

        return $this->reviewDecided($review, 'directory_review_reply_removed', "The shop's reply was removed.");
    }

    private function reviewDecided(DirectoryReview $review, string $event, string $message): RedirectResponse
    {
        AuditLog::record($event, $review, [], ['status' => $review->status, 'reason' => $review->hidden_reason], 'directory',
            Storefront::withoutGlobalScope('tenant')->whereKey($review->storefront_id)->value('tenant_id'));

        return back()->with('success', $message);
    }

    public function feature(Request $request, int $storefront, DirectoryFeatures $features): RedirectResponse
    {
        $days    = (int) $request->validate(['days' => 'required|integer|between:1,365'])['days'];
        $listing = $this->find($storefront);
        abort_unless($listing->directoryLive(), 422, 'Only a live listing can be sponsored.');
        $until = $features->grant($listing, $days, $request->user())->ends_at;

        return back()->with('success', 'Sponsored until ' . $until->format('j F Y') . '.');
    }

    public function endFeature(Request $request, int $storefront, DirectoryFeatures $features): RedirectResponse
    {
        $features->end($this->find($storefront), $request->user());

        return back()->with('success', 'The sponsored place has ended.');
    }

    /** Show an item in the directory (it was checked and is fine). */
    public function clearItem(string $type, int $id, DirectoryItemModeration $items): RedirectResponse
    {
        return $this->decideItem($items, $type, $id, 'cleared', null, DirectoryReport::DISMISSED);
    }

    /** Keep one item out of the directory without touching the rest of the shop. */
    public function hideItem(Request $request, string $type, int $id, DirectoryItemModeration $items): RedirectResponse
    {
        $note = $request->validate(['note' => 'required|string|max:255'])['note'];

        return $this->decideItem($items, $type, $id, 'hidden', $note, DirectoryReport::ACTIONED);
    }

    private function decideItem(DirectoryItemModeration $items, string $type, int $id, string $hold, ?string $note, string $reports): RedirectResponse
    {
        $item = $items->find($type, $id);
        $from = $item->directory_hold;
        $items->set($item, $hold, $note);

        DirectoryReport::where('item_type', $type)->where('item_id', $id)->where('status', DirectoryReport::OPEN)->update(['status' => $reports]);

        AuditLog::record("directory_item_{$hold}", $item, ['directory_hold' => $from], ['directory_hold' => $hold, 'note' => $note], 'directory', $item->tenant_id);

        return back()->with('success', $hold === 'cleared' ? 'Item is allowed in the directory.' : 'Item hidden from the directory.');
    }

    private function find(int $id): Storefront
    {
        return Storefront::withoutGlobalScope('tenant')->with('tenant')->findOrFail($id);
    }

    private function transition(Request $request, Storefront $listing, string $to, ?string $note, string $event): RedirectResponse
    {
        $from = $listing->directory_status;

        $listing->directory_status      = $to;
        $listing->directory_review_note = $note;
        $listing->directory_reviewed_by = $request->user()->id;
        $listing->directory_auto_approved_at = null;
        if ($to === Storefront::DIR_APPROVED && $from === Storefront::DIR_PENDING) {
            $listing->directory_approved_at = now();
            $listing->directory_listed_since ??= now();
        }
        $listing->save();
        app(DirectoryRanking::class)->refresh($listing->id);

        // Reports are settled by the decision: kept listings clear them, removed ones close them.
        DirectoryReport::where('storefront_id', $listing->id)->whereNull('item_type')->where('status', DirectoryReport::OPEN)->update([
            'status' => in_array($to, [Storefront::DIR_APPROVED], true) ? DirectoryReport::DISMISSED : DirectoryReport::ACTIONED,
        ]);

        AuditLog::record(
            $event,
            $listing,
            ['directory_status' => $from],
            ['directory_status' => $to, 'note' => $note],
            'directory',
            $listing->tenant_id,
        );

        if ($listing->tenant?->email) {
            Mail::to($listing->tenant->email)->send(new DirectoryListingDecision($listing->tenant, $event, $note));
        }

        return back()->with('success', 'Listing updated.');
    }
}
