<?php

namespace App\Console\Commands;

use App\Mail\ReviewRequest;
use App\Models\StorefrontOrder;
use App\Services\DirectoryReviews;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class AskForReviews extends Command
{
    protected $signature = 'directory:ask-for-reviews';

    protected $description = 'Email customers of completed orders once, for shops that switched reviews on';

    public function handle(DirectoryReviews $reviews): int
    {
        $sent = 0;
        StorefrontOrder::withoutGlobalScope('tenant')->with('tenant.storefront')
            ->where('status', StorefrontOrder::STATUS_ACCEPTED)->whereNull('review_asked_at')
            ->where('created_at', '>=', now()->subDays(30))
            // A few days after the sale was confirmed, so the goods have had time to arrive.
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('sales_orders as so')->whereColumn('so.id', 'storefront_orders.sales_order_id')
                ->where('so.status', 'confirmed')->where('so.updated_at', '<=', now()->subDays((int) config('directory.reviews.ask_after_days'))))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('storefronts as s')->whereColumn('s.tenant_id', 'storefront_orders.tenant_id')
                ->where('s.directory_show_reviews', true)->where('s.is_enabled', true)->where('s.directory_opt_in', true)->where('s.directory_status', 'approved'))
            ->chunkById(100, function ($orders) use ($reviews, &$sent) {
                foreach ($orders as $order) {
                    $email = mb_strtolower(trim($order->customer_email));
                    // Someone with several orders from one shop is asked about one of them.
                    $asked = StorefrontOrder::withoutGlobalScope('tenant')->where('tenant_id', $order->tenant_id)
                        ->whereRaw('lower(customer_email) = ?', [$email])->whereNotNull('review_asked_at')->exists();
                    // Marked first: if sending fails the customer misses one email rather than getting two.
                    DB::table('storefront_orders')->where('id', $order->id)->update(['review_asked_at' => now()]);

                    if (! $asked && $order->tenant?->planAllows('storefront') && $reviews->blocked($order, $order->tenant) === null) {
                        Mail::to($order->customer_email)->queue(new ReviewRequest($order, $order->tenant->storefront->directory_name ?: $order->tenant->name, $order->publicUrl() . '#review'));
                        $sent++;
                    }
                }
            });

        $this->info("Asked {$sent} customer(s) for a review.");

        return self::SUCCESS;
    }
}
