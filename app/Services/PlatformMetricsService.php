<?php

namespace App\Services;

use App\Models\ErrorEvent;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use App\Support\QueueHealth;
use App\Support\Redactor;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only, cross-tenant figures for the superadmin notification bot.
 * Output carries company name and admin email only: no payloads, phone numbers or secrets.
 */
class PlatformMetricsService
{
    /** Digest for one calendar day in the reporting timezone, plus what is coming up. */
    public function daily(?string $date = null): array
    {
        $tz  = config('metrics.timezone');
        $day = $date ? Carbon::createFromFormat('Y-m-d', $date, $tz) : now($tz)->subDay();

        $from  = $day->copy()->startOfDay()->utc();
        $to    = $day->copy()->endOfDay()->utc();
        $month = $day->copy()->startOfMonth()->utc();

        return [
            'generated_at'    => now()->toIso8601String(),
            'period'          => ['date' => $day->toDateString(), 'timezone' => $tz],
            'signups'         => $this->section($this->signups($from, $to)),
            'new_trials'      => $this->section($this->events([SubscriptionEvent::TRIAL_STARTED], $from, $to)),
            'trials_expiring' => $this->section($this->trialsExpiring()),
            'conversions'     => $this->section($this->conversions($from, $to)),
            'cancellations'   => $this->section($this->events([SubscriptionEvent::CANCELLED], $from, $to)),
            'downgrades'      => $this->section($this->events([SubscriptionEvent::DOWNGRADED, SubscriptionEvent::TRIAL_ENDED], $from, $to)),
            'revenue'         => ['day' => $this->revenue($from, $to), 'month_to_date' => $this->revenue($month, $to)],
            'failed_payments' => $this->section($this->failedPayments($from, $to)),
            'renewals_due'    => $this->section($this->renewalsDue()),
            'errors'          => [
                'failed_jobs'   => $this->failedJobs($from, $to)->values()->all(),
                'server_errors' => $this->serverErrors($from, $to),
                'queue_down'    => QueueHealth::isPresumedDown(),
            ],
        ];
    }

    /** Urgent items since a point in time. Ids are stable so the bot can skip repeats. */
    public function alerts(CarbonInterface $since): array
    {
        $since  = Carbon::instance($since)->utc();
        $until  = now();
        $alerts = [];

        foreach ($this->failedPayments($since, $until) as $p) {
            $alerts[] = $this->alert("payment_failed:{$p['event_id']}", 'payment_failed', "Renewal payment failed: {$p['company']}", $p);
        }

        foreach (WebhookEvent::where('status', 'failed')->where('updated_at', '>=', $since)->get() as $w) {
            $alerts[] = $this->alert("webhook_failed:{$w->id}", 'webhook_failed', "Paystack {$w->event_type} webhook failed to process", [
                'attempts' => $w->attempts,
                'error'    => Redactor::clean($w->error_message),
            ]);
        }

        foreach ($this->failedJobs($since, $until) as $job) {
            $alerts[] = $this->alert("job_failed:{$job['uuid']}", 'job_failed', "Background job failed: {$job['job']}", $job);
        }

        if (QueueHealth::isPresumedDown()) {
            $alerts[] = $this->alert('queue_down:' . now()->toDateString(), 'queue_down', 'Queue worker appears to be down', [
                'last_heartbeat' => QueueHealth::heartbeatAt()?->toIso8601String(),
            ]);
        }

        $errors = $this->serverErrors($since, $until);

        foreach ($errors['groups'] as $group) {
            if ($group['is_new']) {
                $alerts[] = $this->alert("new_error:{$group['fingerprint']}", 'new_error', "New server error: {$group['exception']}", $group);
            }
        }

        if ($errors['total'] > config('metrics.error_spike_threshold')) {
            $alerts[] = $this->alert(
                'error_spike:' . $since->format('Y-m-d-H'),
                'error_spike',
                "{$errors['total']} server errors since {$since->toIso8601String()}",
                ['total' => $errors['total']],
            );
        }

        return [
            'generated_at' => $until->toIso8601String(),
            'since'        => $since->toIso8601String(),
            'count'        => count($alerts),
            'alerts'       => $alerts,
        ];
    }

    // ── Sections ─────────────────────────────────────────────────────────────

    private function section(Collection $items): array
    {
        return ['count' => $items->count(), 'items' => $items->values()->all()];
    }

    private function alert(string $id, string $type, string $message, array $details): array
    {
        return compact('id', 'type', 'message', 'details');
    }

    private function signups(Carbon $from, Carbon $to): Collection
    {
        return $this->tenants()->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get()
            ->map(fn (Tenant $t) => $this->company($t) + ['signed_up_at' => $t->created_at->toIso8601String()]);
    }

    private function events(array $events, Carbon $from, Carbon $to): Collection
    {
        return SubscriptionEvent::whereIn('event', $events)
            ->whereBetween('occurred_at', [$from, $to])
            ->with(['tenant' => fn ($q) => $q->with($this->relations())])
            ->orderBy('occurred_at')
            ->get()
            ->filter(fn (SubscriptionEvent $e) => $e->tenant)
            ->map(fn (SubscriptionEvent $e) => $this->company($e->tenant) + [
                'event' => $e->event,
                'at'    => $e->occurred_at->toIso8601String(),
            ]);
    }

    private function trialsExpiring(): Collection
    {
        return $this->tenants()
            ->where('subscription_status', 'trialing')
            ->whereBetween('trial_ends_at', [now(), now()->addDays(config('metrics.trial_expiry_days'))])
            ->orderBy('trial_ends_at')
            ->get()
            ->map(fn (Tenant $t) => $this->company($t) + [
                'trial_ends_at' => $t->trial_ends_at->toIso8601String(),
                'days_left'     => (int) ceil(now()->diffInDays($t->trial_ends_at)),
            ]);
    }

    /** A conversion is a company's first ever successful payment. */
    private function conversions(Carbon $from, Carbon $to): Collection
    {
        return SubscriptionPayment::where('status', 'success')
            ->whereBetween('paid_at', [$from, $to])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('subscription_payments as earlier')
                ->whereColumn('earlier.tenant_id', 'subscription_payments.tenant_id')
                ->where('earlier.status', 'success')
                ->where('earlier.paid_at', '<', $from))
            ->with(['plan', 'tenant' => fn ($q) => $q->with($this->relations())])
            ->orderBy('paid_at')
            ->get()
            ->unique('tenant_id')
            ->filter(fn (SubscriptionPayment $p) => $p->tenant)
            ->map(fn (SubscriptionPayment $p) => $this->company($p->tenant) + [
                'paid_plan' => $p->plan?->name,
                'amount'    => (float) $p->amount,
                'at'        => $p->paid_at->toIso8601String(),
            ]);
    }

    private function revenue(Carbon $from, Carbon $to): array
    {
        $byPlan = SubscriptionPayment::where('status', 'success')
            ->whereBetween('paid_at', [$from, $to])
            ->with('plan')
            ->get()
            ->groupBy(fn (SubscriptionPayment $p) => $p->plan?->name ?? 'No plan')
            ->map(fn (Collection $group, string $plan) => [
                'plan'     => $plan,
                'amount'   => round((float) $group->sum('amount'), 2),
                'payments' => $group->count(),
            ])
            ->sortByDesc('amount')
            ->values();

        return ['currency' => 'NGN', 'total' => round((float) $byPlan->sum('amount'), 2), 'by_plan' => $byPlan->all()];
    }

    private function failedPayments(Carbon $from, CarbonInterface $to): Collection
    {
        return WebhookEvent::where('source', 'paystack')
            ->where('event_type', 'invoice.payment_failed')
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get()
            ->map(function (WebhookEvent $w) {
                $data     = $w->payload['data'] ?? [];
                $tenantId = $data['metadata']['tenant_id'] ?? null;
                $code     = $data['customer']['customer_code'] ?? null;

                $tenant = $tenantId
                    ? $this->tenants()->find($tenantId)
                    : ($code ? $this->tenants()->where('paystack_customer_id', $code)->first() : null);

                return ($tenant ? $this->company($tenant) : ['tenant_id' => null, 'company' => 'Unknown company']) + [
                    'event_id' => $w->id,
                    'amount'   => isset($data['amount']) ? $data['amount'] / 100 : null,
                    'at'       => $w->created_at->toIso8601String(),
                ];
            });
    }

    private function renewalsDue(): Collection
    {
        return $this->tenants()
            ->where('subscription_status', 'active')
            ->whereBetween('subscription_expires_at', [now(), now()->addDays(config('metrics.renewal_due_days'))])
            ->whereHas('plan', fn ($q) => $q->where('price_monthly', '>', 0))
            ->orderBy('subscription_expires_at')
            ->get()
            ->map(fn (Tenant $t) => $this->company($t) + [
                'due_at'        => $t->subscription_expires_at->toIso8601String(),
                'billing_cycle' => $t->billing_cycle,
            ]);
    }

    private function failedJobs(Carbon $from, CarbonInterface $to): Collection
    {
        return DB::table(config('queue.failed.table', 'failed_jobs'))
            ->whereBetween('failed_at', [$from, $to])
            ->orderBy('failed_at')
            ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn ($job) => [
                'uuid'      => $job->uuid,
                'job'       => class_basename(json_decode($job->payload, true)['displayName'] ?? 'Unknown'),
                'queue'     => $job->queue,
                'error'     => Redactor::clean($job->exception),
                'failed_at' => Carbon::parse($job->failed_at)->toIso8601String(),
            ]);
    }

    private function serverErrors(Carbon $from, CarbonInterface $to): array
    {
        $groups = ErrorEvent::whereBetween('bucket_at', [$from, $to])
            ->get()
            ->groupBy('fingerprint');

        $seenBefore = ErrorEvent::whereIn('fingerprint', $groups->keys())
            ->where('bucket_at', '<', $from)
            ->distinct()
            ->pluck('fingerprint')
            ->flip();

        $rows = $groups->map(fn (Collection $g, string $fingerprint) => [
            'fingerprint' => $fingerprint,
            'exception'   => class_basename($g->first()->exception_class),
            'location'    => $g->first()->location,
            'message'     => $g->first()->message,
            'count'       => (int) $g->sum('occurrences'),
            'is_new'      => ! $seenBefore->has($fingerprint),
        ])->sortByDesc('count')->values();

        return ['total' => (int) $rows->sum('count'), 'groups' => $rows->take(20)->all()];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function relations(): array
    {
        return ['plan', 'users' => fn ($q) => $q->where('role', 'admin')->where('is_partner_proxy', false)->orderBy('id')];
    }

    private function tenants()
    {
        return Tenant::query()->with($this->relations());
    }

    private function company(Tenant $tenant): array
    {
        return [
            'tenant_id'   => $tenant->id,
            'company'     => $tenant->name,
            'admin_email' => $tenant->users->first()?->email ?? $tenant->email,
            'plan'        => $tenant->plan?->name,
        ];
    }
}
