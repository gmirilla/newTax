<?php

namespace App\Http\Controllers;

use App\Mail\DirectoryListingDecision;
use App\Models\AuditLog;
use App\Models\DirectoryReport;
use App\Models\Storefront;
use App\Services\DirectoryItemModeration;
use App\Services\DirectoryService;
use App\Services\TurnstileVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lets a shopper flag a listing. Enough independent reports suspend it until a moderator reviews it. */
class DirectoryReportController extends Controller
{
    public function create(Request $request, int $storefront, DirectoryService $directory): View
    {
        $listing = $this->liveListing($directory, $storefront);

        return view('directory.report', ['card' => $directory->card($listing), 'id' => $listing->id, 'item' => $this->item($request, $listing, $directory)]);
    }

    public function store(Request $request, int $storefront, DirectoryService $directory): RedirectResponse
    {
        $listing = $this->liveListing($directory, $storefront);

        $data = $request->validate([
            'reason'  => ['required', Rule::in(array_keys(config('directory.report_reasons')))],
            'details' => 'nullable|string|max:1000',
            'item'    => 'nullable|string|max:40',
            'website' => 'prohibited', // honeypot: real people never see or fill this
        ]);

        if (! app(TurnstileVerifier::class)->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()->withInput()->with('error', 'We could not confirm you are not a robot. Please try again.');
        }

        $item = $this->item($request, $listing, $directory);
        $about = $item ? "|{$item['type']}:{$item['id']}" : '';

        // One report per person per listing, and per item. The hash is salted with the app key, so no IP is kept.
        $hash = hash_hmac('sha256', $request->ip() . '|' . substr((string) $request->userAgent(), 0, 200) . $about, (string) config('app.key'));

        $report = DirectoryReport::firstOrCreate(
            ['storefront_id' => $listing->id, 'reporter_hash' => $hash],
            ['reason' => $data['reason'], 'details' => $data['details'] ?? null, 'status' => DirectoryReport::OPEN,
             'item_type' => $item['type'] ?? null, 'item_id' => $item['id'] ?? null],
        );

        if ($report->wasRecentlyCreated) {
            $item ? $this->holdItemIfThresholdReached($item) : $this->suspendIfThresholdReached($listing);
        }

        return redirect()->route('directory.index')->with('success', $item ? 'Thank you. Our team will look at this item.' : 'Thank you. Our team will look at this listing.');
    }

    private function liveListing(DirectoryService $directory, int $id): Storefront
    {
        return $directory->visibleQuery()->where('storefronts.id', $id)->firstOrFail();
    }

    /** The item being reported (?item=product:12), or null for the whole shop. 404 if it is not public. */
    private function item(Request $request, Storefront $listing, DirectoryService $directory): ?array
    {
        if (blank($request->input('item'))) {
            return null;
        }

        [$type, $id] = array_pad(explode(':', (string) $request->string('item'), 2), 2, '');
        $item = ctype_digit($id) && strlen($id) < 19 ? $directory->publicItem($listing, $type, (int) $id) : null;
        abort_if($item === null, 404);

        return $item;
    }

    /** Several people reporting one item hides that item, not the whole shop. */
    private function holdItemIfThresholdReached(array $item): void
    {
        $open = DirectoryReport::where('item_type', $item['type'])->where('item_id', $item['id'])->where('status', DirectoryReport::OPEN)->count();

        if ($open >= (int) config('directory.report_suspend_threshold')) {
            $moderation = app(DirectoryItemModeration::class);
            $moderation->set($moderation->find($item['type'], $item['id']), 'held', 'Reported by several shoppers');
        }
    }

    private function suspendIfThresholdReached(Storefront $listing): void
    {
        $open = DirectoryReport::where('storefront_id', $listing->id)->whereNull('item_type')->where('status', DirectoryReport::OPEN)->count();

        if ($open < (int) config('directory.report_suspend_threshold')) {
            return;
        }

        $fresh = Storefront::withoutGlobalScope('tenant')->with('tenant')->find($listing->id);
        if (! $fresh || $fresh->directory_status !== Storefront::DIR_APPROVED) {
            return;
        }

        $note = 'Suspended automatically after several reports. A moderator will review it.';
        $fresh->update(['directory_status' => Storefront::DIR_SUSPENDED, 'directory_review_note' => $note]);

        // Written directly (not AuditLog::record) so the reporter's IP and browser are not stored,
        // and with no tenant so the shop owner cannot see it in their own activity log.
        AuditLog::create([
            'tenant_id'      => null,
            'user_id'        => null,
            'event'          => 'directory_listing_auto_suspended',
            'auditable_type' => Storefront::class,
            'auditable_id'   => $fresh->id,
            'old_values'     => ['directory_status' => Storefront::DIR_APPROVED],
            'new_values'     => ['directory_status' => Storefront::DIR_SUSPENDED, 'open_reports' => $open, 'shop_tenant_id' => $fresh->tenant_id],
            'tags'           => 'directory',
        ]);

        if ($fresh->tenant?->email) {
            Mail::to($fresh->tenant->email)->send(new DirectoryListingDecision($fresh->tenant, 'directory_listing_suspended', $note));
        }
    }
}
