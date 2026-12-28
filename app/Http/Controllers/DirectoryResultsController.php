<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DirectoryFeature;
use App\Models\DirectoryReview;
use App\Models\Storefront;
use App\Services\DirectoryFeatures;
use App\Services\DirectoryService;
use App\Services\DirectoryStats;
use App\Services\PaystackService;
use App\Support\DirectoryScreen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Owner side of the directory once listed: how the listing does, customer reviews, sponsored places. */
class DirectoryResultsController extends Controller
{
    public function index(Request $request, DirectoryStats $stats, DirectoryService $directory, DirectoryFeatures $features): View
    {
        $shop = $this->shop($request);

        return view('storefront_admin.directory', [
            'shop'     => $shop,
            'live'     => $directory->find($shop->id) !== null,
            'stats'    => $stats->report($shop->id),
            'reviews'  => DirectoryReview::where('storefront_id', $shop->id)->where('status', DirectoryReview::PUBLISHED)->latest('published_at')->paginate(10),
            'features' => DirectoryFeature::where('storefront_id', $shop->id)->whereIn('status', [DirectoryFeature::PAID, DirectoryFeature::GRANTED, DirectoryFeature::MISMATCH])->latest('id')->limit(12)->get(),
            'onSale'   => $features->onSale(),
            'places'   => $features->placesLeft(),
        ]);
    }

    public function reply(Request $request, int $review): RedirectResponse
    {
        $shop   = $this->shop($request);
        $review = DirectoryReview::where('storefront_id', $shop->id)->where('status', DirectoryReview::PUBLISHED)->findOrFail($review);
        $text   = trim(strip_tags((string) ($request->validate(['reply' => 'nullable|string|max:600'])['reply'] ?? '')));

        if (DirectoryScreen::match($text) !== null || preg_match('~https?:|www\.~i', $text)) {
            return back()->withInput()->withErrors(['reply' => 'Your reply has a link or a word we do not allow in the directory.']);
        }

        $before = $review->reply;
        $review->update(['reply' => $text === '' ? null : $text, 'replied_at' => $text === '' ? null : now()]);
        AuditLog::record('directory_review_reply', $review, ['reply' => $before], ['reply' => $review->reply], 'directory');

        return back()->with('success', $text === '' ? 'Reply removed.' : 'Reply published.');
    }

    /** Start paying for a sponsored place. Nothing is granted until Paystack confirms the money. */
    public function feature(Request $request, DirectoryFeatures $features, DirectoryService $directory, PaystackService $paystack): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        abort_unless($features->onSale(), 404);
        $shop = $this->shop($request);

        if (! $directory->find($shop->id)) {
            return back()->with('error', 'Your listing must be live in the directory first.');
        }
        if ($features->placesLeft() < 1 && ! DirectoryFeature::current()->where('storefront_id', $shop->id)->exists()) {
            return back()->with('error', 'Every sponsored place is taken at the moment. Please try again later.');
        }

        $feature = $features->start($shop, $request->user());
        try {
            $response = $paystack->initializeTransaction([
                'email'        => $request->user()->tenant->email,
                'amount'       => (int) round((float) $feature->amount * 100),
                'currency'     => 'NGN',
                'reference'    => $feature->reference,
                'callback_url' => route('storefront.directory.feature.callback'),
                // No tenant or plan here on purpose: this must never look like a subscription payment.
                'metadata'     => ['kind' => 'directory_feature'],
            ]);
        } catch (\Throwable $e) {
            report($e);
            $response = [];
        }

        $url = $response['data']['authorization_url'] ?? null;
        if (! ($response['status'] ?? false) || ! $url) {
            $feature->delete();

            return back()->with('error', 'The payment page could not be opened. You have not been charged. Please try again.');
        }

        return redirect()->away($url);
    }

    public function featureCallback(Request $request, DirectoryFeatures $features, PaystackService $paystack): RedirectResponse
    {
        $back      = redirect()->route('storefront.directory.results');
        $reference = (string) $request->string('reference', $request->string('trxref'));
        $feature   = DirectoryFeature::where('reference', $reference)->where('storefront_id', $this->shop($request)->id)->first();
        if (! $feature) {
            return $back->with('error', 'We could not find that payment. Contact support if you were charged.');
        }

        try {
            $response = $paystack->verifyTransaction($feature->reference);
        } catch (\Throwable $e) {
            report($e);
            $response = [];
        }
        if (($response['data']['reference'] ?? null) === $feature->reference && ($response['data']['status'] ?? '') === 'success') {
            $feature = $features->settle($response['data']) ?? $feature;
        }

        return match ($feature->status) {
            DirectoryFeature::PAID     => $back->with('success', 'Payment received. Your shop is sponsored until ' . $feature->ends_at->format('j F Y') . '.'),
            DirectoryFeature::MISMATCH => $back->with('error', "The amount paid did not match the price. Contact support with reference {$feature->reference}."),
            default                    => $back->with('error', 'The payment is not confirmed. If you were charged, your place starts by itself once the bank confirms it.'),
        };
    }

    private function shop(Request $request): Storefront
    {
        abort_unless($request->user()->isAccountant(), 403);
        $shop = Storefront::withoutGlobalScope('tenant')->where('tenant_id', $request->user()->tenant_id)->first();
        abort_if($shop === null, 404);

        return $shop;
    }
}
