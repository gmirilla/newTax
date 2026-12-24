<?php

namespace App\Http\Controllers;

use App\Mail\DirectoryListingDecision;
use App\Models\AuditLog;
use App\Models\DirectoryReport;
use App\Models\Storefront;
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
    public function create(int $storefront, DirectoryService $directory): View
    {
        $listing = $this->liveListing($directory, $storefront);

        return view('directory.report', ['card' => $directory->card($listing), 'id' => $listing->id]);
    }

    public function store(Request $request, int $storefront, DirectoryService $directory): RedirectResponse
    {
        $listing = $this->liveListing($directory, $storefront);

        $data = $request->validate([
            'reason'  => ['required', Rule::in(array_keys(config('directory.report_reasons')))],
            'details' => 'nullable|string|max:1000',
            'website' => 'prohibited', // honeypot: real people never see or fill this
        ]);

        if (! app(TurnstileVerifier::class)->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()->withInput()->with('error', 'We could not confirm you are not a robot. Please try again.');
        }

        // One report per person per listing. The hash is salted with the app key, so no IP is kept.
        $hash = hash_hmac('sha256', $request->ip() . '|' . substr((string) $request->userAgent(), 0, 200), (string) config('app.key'));

        $report = DirectoryReport::firstOrCreate(
            ['storefront_id' => $listing->id, 'reporter_hash' => $hash],
            ['reason' => $data['reason'], 'details' => $data['details'] ?? null, 'status' => DirectoryReport::OPEN],
        );

        if ($report->wasRecentlyCreated) {
            $this->suspendIfThresholdReached($listing);
        }

        return redirect()->route('directory.index')->with('success', 'Thank you. Our team will look at this listing.');
    }

    private function liveListing(DirectoryService $directory, int $id): Storefront
    {
        return $directory->visibleQuery()->where('storefronts.id', $id)->firstOrFail();
    }

    private function suspendIfThresholdReached(Storefront $listing): void
    {
        $open = DirectoryReport::where('storefront_id', $listing->id)->where('status', DirectoryReport::OPEN)->count();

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
