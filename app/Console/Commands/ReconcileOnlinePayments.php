<?php

namespace App\Console\Commands;

use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use Illuminate\Console\Command;

class ReconcileOnlinePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Re-check recent unconfirmed online payments in case a webhook never arrived';

    public function handle(OnlinePaymentService $service): int
    {
        OnlinePayment::withoutGlobalScope('tenant')
            ->whereIn('status', [OnlinePayment::PENDING, OnlinePayment::FAILED])
            ->whereBetween('created_at', [now()->subDays(3), now()->subMinutes(2)])
            ->chunkById(50, function ($payments) use ($service) {
                foreach ($payments as $payment) {
                    try {
                        $service->settle($payment);
                    } catch (\Throwable $e) {
                        report($e); // one bad record must not stop the rest
                    }
                }
            });

        return self::SUCCESS;
    }
}
