<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DirectoryFeature;
use App\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Sponsored places in the directory: selling, giving, and applying a payment exactly once. */
class DirectoryFeatures
{
    public const PREFIX = 'NBF-';

    /** Selling is off until a price is set (DIRECTORY_FEATURE_PRICE). */
    public function onSale(): bool
    {
        return (float) config('directory.feature.price') > 0;
    }

    public function placesLeft(): int
    {
        return max(0, (int) config('directory.feature.max_active') - DirectoryFeature::current()->distinct()->count('storefront_id'));
    }

    public function start(Storefront $shop, User $user): DirectoryFeature
    {
        return DirectoryFeature::create([
            'storefront_id' => $shop->id,
            'reference'     => self::PREFIX . Str::upper(Str::random(20)),
            'amount'        => config('directory.feature.price'),
            'days'          => (int) config('directory.feature.days'),
            'status'        => DirectoryFeature::PENDING,
            'created_by'    => $user->id,
        ]);
    }

    /** Whether a Paystack charge is for a sponsored place, whatever else it carries. */
    public function owns(?string $reference): bool
    {
        return $reference !== null && str_starts_with($reference, self::PREFIX);
    }

    /**
     * Apply a successful Paystack charge. Both the return page and the webhook call this, in any
     * order and more than once; the row is locked so only the first call changes anything.
     *
     * @param array $charge Paystack's "data", from a signed webhook or a verify call
     */
    public function settle(array $charge): ?DirectoryFeature
    {
        $changed = false;
        $feature = DB::transaction(function () use ($charge, &$changed) {
            $feature = DirectoryFeature::where('reference', $charge['reference'] ?? '')->lockForUpdate()->first();
            if (! $feature || $feature->status !== DirectoryFeature::PENDING || ($charge['status'] ?? '') !== 'success') {
                return $feature;
            }

            $changed = true;
            if (($charge['currency'] ?? '') !== 'NGN' || (int) ($charge['amount'] ?? 0) < (int) round((float) $feature->amount * 100)) {
                $feature->update(['status' => DirectoryFeature::MISMATCH]);

                return $feature;
            }

            $feature->update(['status' => DirectoryFeature::PAID, 'paid_at' => now()] + $this->period($feature->storefront_id, $feature->days));

            return $feature;
        });

        if (! $feature) {
            Log::warning('Directory: payment for an unknown sponsored place', ['reference' => $charge['reference'] ?? null]);
        } elseif ($changed) {
            if ($feature->status === DirectoryFeature::MISMATCH) {
                Log::error('Directory: sponsored place paid with the wrong amount', ['reference' => $feature->reference, 'amount' => $charge['amount'] ?? null]);
            }
            $this->audit($feature, 'directory_feature_' . $feature->status, $feature->created_by);
        }

        return $feature;
    }

    /** Give a shop a sponsored place without payment. */
    public function grant(Storefront $shop, int $days, User $by): DirectoryFeature
    {
        $feature = DB::transaction(fn () => DirectoryFeature::create([
            'storefront_id' => $shop->id, 'days' => $days, 'status' => DirectoryFeature::GRANTED, 'created_by' => $by->id,
        ] + $this->period($shop->id, $days)));
        $this->audit($feature, 'directory_feature_granted', $by->id);

        return $feature;
    }

    public function end(Storefront $shop, User $by): void
    {
        foreach (DirectoryFeature::current()->where('storefront_id', $shop->id)->get() as $feature) {
            $feature->update(['ends_at' => now()]);
            $this->audit($feature, 'directory_feature_ended', $by->id);
        }
    }

    /** New time is added after any time the shop already has. The shop row is locked so two payments cannot overlap. */
    private function period(int $storefrontId, int $days): array
    {
        Storefront::withoutGlobalScope('tenant')->whereKey($storefrontId)->lockForUpdate()->first();
        $last  = DirectoryFeature::current()->where('storefront_id', $storefrontId)->orderByDesc('ends_at')->first()?->ends_at;
        $start = $last ?? now();

        return ['starts_at' => $start, 'ends_at' => $start->copy()->addDays($days)];
    }

    private function audit(DirectoryFeature $f, string $event, ?int $userId): void
    {
        $shop = Storefront::withoutGlobalScope('tenant')->find($f->storefront_id);
        AuditLog::record($event, $shop, [], ['reference' => $f->reference, 'amount' => $f->amount, 'days' => $f->days, 'ends_at' => $f->ends_at?->toDateTimeString()],
            'directory', $shop->tenant_id, $userId);
    }
}
