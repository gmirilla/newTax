<?php

namespace App\Services;

use App\Models\DirectoryReview;
use App\Models\Storefront;
use App\Support\ListingRank;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Works out ListingRank for listed shops and stores it on the listing. */
class DirectoryRanking
{
    /** @return int how many listings were checked */
    public function refresh(?int $storefrontId = null): int
    {
        $n = 0;
        Storefront::withoutGlobalScope('tenant')->with('tenant')
            ->where('directory_opt_in', true)->when($storefrontId, fn ($q) => $q->whereKey($storefrontId))
            ->chunkById(100, function ($shops) use (&$n) {
                foreach ($shops as $s) {
                    if ($s->tenant) {
                        $band = ListingRank::band($this->facts($s));
                        // Not a save(): this must not look like the owner changed something.
                        DB::table('storefronts')->where('id', $s->id)->where('directory_rank', '!=', $band)->update(['directory_rank' => $band]);
                        $n++;
                    }
                }
            });

        return $n;
    }

    public function facts(Storefront $s): array
    {
        $items = $photos = 0;
        $latest = [];
        foreach (['product', 'service'] as $type) {
            $base = fn () => DB::table("storefront_{$type}s as p")->where('p.tenant_id', $s->tenant_id)->where('p.is_published', true)
                ->when($type === 'service', fn ($q) => $q->whereNull('p.deleted_at'));
            $items   += $base()->count();
            $photos  += $base()->whereExists(fn ($q) => $q->selectRaw('1')->from("storefront_{$type}_images as i")->whereColumn("i.storefront_{$type}_id", 'p.id'))->count();
            $latest[] = $base()->max('p.created_at');
        }
        $latest[] = DB::table('storefront_orders')->where('tenant_id', $s->tenant_id)->where('status', 'accepted')->max('updated_at');
        $latest   = collect($latest)->filter()->max();

        $reviews = DB::table('directory_reviews')->where('storefront_id', $s->id)->where('status', DirectoryReview::PUBLISHED)
            ->selectRaw('count(*) as n, avg(rating) as r')->first();
        $since = $s->directory_listed_since ?? $s->directory_approved_at;

        return [
            'items'       => $items,
            'with_photo'  => $photos,
            'logo'        => filled($s->tenant->logo),
            'tagline'     => filled($s->directory_tagline),
            'description' => mb_strlen(trim((string) $s->description)),
            'delivery'    => $s->delivery_enabled && ! empty($s->delivery_states),
            'active_days' => $latest ? (int) Carbon::parse($latest)->diffInDays(now()) : null,
            'listed_days' => $since ? (int) $since->diffInDays(now()) : null,
            'rating'      => $reviews->r === null ? null : (float) $reviews->r,
            'reviews'     => (int) $reviews->n,
        ];
    }
}
