<?php

namespace App\Services;

use App\Models\DirectoryReview;
use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Models\StorefrontOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reviews from customers whose online order was completed. */
class DirectoryReviews
{
    /** Why this order cannot be reviewed, or null when it can. "off" means: say nothing about reviews. */
    public function blocked(StorefrontOrder $order, Tenant $tenant): ?string
    {
        $shop = $tenant->storefront;
        if (! $shop || ! $shop->directory_show_reviews || ! $shop->directoryLive() || ! $this->completed($order)
            || $order->created_at->lt(now()->subDays((int) config('directory.reviews.open_days')))) {
            return 'off';
        }

        // A shop cannot review itself.
        $email = mb_strtolower(trim((string) $order->customer_email));
        if ($email === mb_strtolower((string) $tenant->email)
            || User::where('tenant_id', $tenant->id)->whereRaw('lower(email) = ?', [$email])->exists()) {
            return 'off';
        }

        return DirectoryReview::where('storefront_id', $shop->id)->where('customer_hash', DirectoryReview::customerHash($email))->exists()
            ? 'done' : null;
    }

    /** Accepted by the shop, and the sale confirmed and not cancelled since. */
    public function completed(StorefrontOrder $order): bool
    {
        return $order->status === StorefrontOrder::STATUS_ACCEPTED && $order->sales_order_id
            && SalesOrder::withoutGlobalScope('tenant')->whereKey($order->sales_order_id)->where('status', SalesOrder::STATUS_CONFIRMED)->exists();
    }

    /**
     * Average and count for shops that show reviews and have enough of them.
     *
     * @param  Collection<int,Storefront> $shops
     * @return Collection<int,string> storefront id => "4.6 out of 5 from 12 reviews"
     */
    public function labels(Collection $shops): Collection
    {
        $ids = $shops->where('directory_show_reviews', true)->pluck('id')->all();
        if (! $ids) {
            return collect();
        }

        return DB::table('directory_reviews')->whereIn('storefront_id', $ids)->where('status', DirectoryReview::PUBLISHED)
            ->groupBy('storefront_id')->selectRaw('storefront_id, count(*) as n, avg(rating) as r')->get()
            ->filter(fn ($r) => $r->n >= (int) config('directory.reviews.min_for_rating'))
            ->mapWithKeys(fn ($r) => [$r->storefront_id => number_format((float) $r->r, 1) . ' out of 5 from ' . number_format((int) $r->n) . ' reviews']);
    }

    /** The only review data the public may see. */
    public static function card(DirectoryReview $r, string $shop): array
    {
        return [
            'author' => $r->author,
            'rating' => $r->rating,
            'body'   => $r->body,
            'date'   => $r->published_at?->format('j F Y'),
            'reply'  => $r->reply,
            'shop'   => $shop,
        ];
    }
}
