<?php

namespace App\Observers;

use App\Models\Plan;
use App\Models\SubscriptionEvent;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class TenantSubscriptionObserver
{
    public function created(Tenant $tenant): void
    {
        if ($tenant->subscription_status === 'trialing') {
            $this->record($tenant, SubscriptionEvent::TRIAL_STARTED, null, null);
        }
    }

    public function updated(Tenant $tenant): void
    {
        if (! $tenant->wasChanged(['subscription_status', 'plan_id'])) {
            return;
        }

        $fromStatus = $tenant->getOriginal('subscription_status');
        $fromPlanId = $tenant->getOriginal('plan_id');

        if ($event = $this->classify($tenant, $fromStatus, $fromPlanId)) {
            $this->record($tenant, $event, $fromStatus, $fromPlanId);
        }
    }

    private function classify(Tenant $tenant, ?string $fromStatus, ?int $fromPlanId): ?string
    {
        $status = $tenant->subscription_status;

        if ($status !== $fromStatus) {
            if ($status === 'cancelled') return SubscriptionEvent::CANCELLED;
            if ($status === 'suspended') return SubscriptionEvent::SUSPENDED;
            if ($status === 'trialing')  return SubscriptionEvent::TRIAL_STARTED;
        }

        $movedToFree = $tenant->plan_id !== $fromPlanId && ! $this->isPaid($tenant->plan_id);

        if ($fromStatus === 'trialing' && $status !== 'trialing') {
            // A trial that ends on a paid plan is a conversion, reported from the payment itself.
            return $this->isPaid($tenant->plan_id) && ! $movedToFree ? null : SubscriptionEvent::TRIAL_ENDED;
        }

        // A cancellation that later drops to Free was already recorded as cancelled.
        if ($movedToFree && $fromStatus !== 'cancelled' && $this->isPaid($fromPlanId)) {
            return SubscriptionEvent::DOWNGRADED;
        }

        return null;
    }

    private function isPaid(?int $planId): bool
    {
        return $planId !== null && (float) Plan::whereKey($planId)->value('price_monthly') > 0;
    }

    private function record(Tenant $tenant, string $event, ?string $fromStatus, ?int $fromPlanId): void
    {
        try {
            // Nested transaction = savepoint: a failed insert must never poison a billing
            // transaction that is already open (PostgreSQL aborts the whole transaction otherwise).
            DB::transaction(fn () => SubscriptionEvent::create([
                'tenant_id'    => $tenant->id,
                'event'        => $event,
                'from_status'  => $fromStatus,
                'to_status'    => $tenant->subscription_status,
                'from_plan_id' => $fromPlanId,
                'to_plan_id'   => $tenant->plan_id,
                'occurred_at'  => now(),
            ]));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
