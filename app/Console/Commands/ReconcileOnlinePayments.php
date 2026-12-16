<?php

namespace App\Console\Commands;

use App\Models\OnlinePayment;
use App\Models\TenantPaymentGateway;
use App\Services\OnlinePaymentService;
use Illuminate\Console\Command;

class ReconcileOnlinePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Re-check unconfirmed online payments and fill in missing gateway fees';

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

        // Recorded payments with no fee yet, including those made before fees were booked.
        OnlinePayment::withoutGlobalScope('tenant')
            ->where('status', OnlinePayment::PAID)
            ->where('mode', TenantPaymentGateway::MODE_LIVE)
            ->whereNull('fee')
            ->whereNotNull('gateway_id')
            ->where('paid_at', '>', now()->subDays(90))
            ->chunkById(50, function ($payments) use ($service) {
                foreach ($payments as $payment) {
                    try {
                        $service->fetchFee($payment);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });

        return self::SUCCESS;
    }
}
