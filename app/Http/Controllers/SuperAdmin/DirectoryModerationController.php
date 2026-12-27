<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\DirectoryListingDecision;
use App\Models\AuditLog;
use App\Models\DirectoryReport;
use App\Models\Storefront;
use App\Services\DirectoryItemModeration;
use App\Services\DirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class DirectoryModerationController extends Controller
{
    public function index(Request $request, DirectoryService $directory, DirectoryItemModeration $items): View
    {
        $tab = in_array($request->query('tab'), ['pending', 'approved', 'rejected', 'suspended', 'items'], true)
            ? $request->query('tab') : 'pending';

        $listings = Storefront::withoutGlobalScope('tenant')
            ->with('tenant:id,name,slug,email')
            ->where('directory_status', $tab)
            ->orderBy('directory_submitted_at')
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

        return view('superadmin.directory.index', compact('listings', 'tab', 'counts', 'itemCounts', 'reports', 'itemQueue'));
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
            'missing'   => $directory->missing($listing->tenant, $listing),
            'reports'   => DirectoryReport::where('storefront_id', $listing->id)->whereNull('item_type')->latest()->limit(50)->get(),
            'history'   => AuditLog::with('user:id,name')->where('auditable_type', Storefront::class)->where('auditable_id', $listing->id)
                ->where('event', 'like', 'directory_listing_%')->latest('id')->limit(30)->get(),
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
        if ($to === Storefront::DIR_APPROVED && $from === Storefront::DIR_PENDING) {
            $listing->directory_approved_at = now();
            $listing->directory_listed_since ??= now();
        }
        $listing->save();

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
