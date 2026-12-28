<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DirectoryReport;
use App\Models\Storefront;
use App\Support\DirectoryScreen;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether an edit to a live listing may stay live without waiting for a person.
 *
 * A shop's first listing is always checked by a person, because the directory tells shoppers so.
 * So is a new name or category: that is how a trusted shop would turn into something else.
 */
class DirectoryApproval
{
    public function __construct(private readonly DirectoryService $directory) {}

    /** @param Storefront $s the listing with its unsaved changes */
    public function canSkipReview(Storefront $s): bool
    {
        $rules = (array) config('directory.auto_approve');
        $since = $s->directory_listed_since ?? $s->directory_approved_at;

        if (! ($rules['enabled'] ?? false) || $s->getOriginal('directory_status') !== Storefront::DIR_APPROVED || ! $s->directory_opt_in
            || $s->isDirty(['directory_name', 'directory_category'])
            || ! $s->directory_reviewed_by || ! $since || $since->gt(now()->subDays($rules['min_days']))) {
            return false;
        }

        $text = implode(' ', [$s->directory_name, $s->directory_tagline, $s->directory_keywords, $s->description]);
        if (DirectoryScreen::match($text) !== null || preg_match('~https?:|www\.~i', $text)) {
            return false;
        }

        return ! $this->hasBlemish($s, (int) $rules['clean_days'])
            && $this->directory->completedOrders($s->tenant_id) >= $rules['min_orders'];
    }

    private function hasBlemish(Storefront $s, int $days): bool
    {
        $from = now()->subDays($days);

        return DirectoryReport::where('storefront_id', $s->id)
                ->where(fn ($q) => $q->where('status', DirectoryReport::OPEN)
                    ->orWhere(fn ($q) => $q->where('status', DirectoryReport::ACTIONED)->where('updated_at', '>=', $from)))->exists()
            || AuditLog::where('auditable_type', Storefront::class)->where('auditable_id', $s->id)->where('created_at', '>=', $from)
                ->whereIn('event', ['directory_listing_rejected', 'directory_listing_suspended', 'directory_listing_auto_suspended'])->exists()
            || collect(['storefront_products', 'storefront_services'])->contains(fn ($table) => DB::table($table)
                ->where('tenant_id', $s->tenant_id)->where('is_published', true)->whereIn('directory_hold', ['held', 'hidden'])->exists());
    }
}
