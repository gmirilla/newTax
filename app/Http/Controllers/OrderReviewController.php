<?php

namespace App\Http\Controllers;

use App\Models\DirectoryReview;
use App\Models\StorefrontOrder;
use App\Models\Tenant;
use App\Services\DirectoryReviews;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A customer reviews an order from its private page. The order's token is the only key. */
class OrderReviewController extends Controller
{
    public function store(Request $request, Tenant $tenant, string $token, DirectoryReviews $reviews): RedirectResponse
    {
        $order = $this->order($tenant, $token);
        $data  = $request->validate([
            'rating' => 'required|integer|between:1,5',
            'body'   => 'nullable|string|max:1000',
        ], ['rating.required' => 'Choose a rating from 1 to 5.']);

        $blocked = $reviews->blocked($order, $tenant);
        abort_if($blocked === 'off', 404);
        if ($blocked === 'done') {
            return $this->back($tenant, $token)->with('error', 'You have already reviewed this shop.');
        }

        try {
            DirectoryReview::create([
                'storefront_id'       => $tenant->storefront->id,
                'storefront_order_id' => $order->id,
                'customer_hash'       => DirectoryReview::customerHash($order->customer_email),
                'author'              => DirectoryReview::publicName($order->customer_name),
                'rating'              => $data['rating'],
                'body'                => trim(strip_tags((string) ($data['body'] ?? ''))) ?: null,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // The button was pressed twice; the first one counted.
        }

        return $this->back($tenant, $token)->with('success', 'Thank you. Your review appears once our team has checked it.');
    }

    /** Customers may take their review back at any time. */
    public function destroy(Tenant $tenant, string $token): RedirectResponse
    {
        DirectoryReview::where('storefront_order_id', $this->order($tenant, $token)->id)->firstOrFail()->delete();

        return $this->back($tenant, $token)->with('success', 'Your review was removed.');
    }

    private function order(Tenant $tenant, string $token): StorefrontOrder
    {
        return StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->where('token', $token)->firstOrFail();
    }

    private function back(Tenant $tenant, string $token): RedirectResponse
    {
        return redirect()->to(route('storefront.order.status', ['tenant' => $tenant->slug, 'token' => $token]) . '#review');
    }
}
