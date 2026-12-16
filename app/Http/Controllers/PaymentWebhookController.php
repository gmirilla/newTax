<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Models\TenantPaymentGateway;
use App\Services\Gateways\GatewayRegistry;
use App\Services\OnlinePaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Notifications from a company's own gateway account (not platform subscriptions). */
class PaymentWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $token,
        GatewayRegistry $registry,
        OnlinePaymentService $payments,
    ): Response {
        $gateway = TenantPaymentGateway::withoutGlobalScope('tenant')
            ->where('webhook_token', $token)
            ->firstOrFail();

        $driver = $registry->get($gateway->provider);

        abort_unless($driver->validSignature(
            $gateway->credentials,
            $request->getContent(),
            $request->header($driver->signatureHeader()),
        ), 401);

        $reference = $driver->successReference($request->json()->all());

        if (!$reference) {
            return response('ignored');
        }

        $payment = OnlinePayment::withoutGlobalScope('tenant')
            ->where('gateway_id', $gateway->id)
            ->where('reference', $reference)
            ->first();

        if (!$payment) {
            return response('ignored'); // e.g. a sale the company made elsewhere
        }

        // If it cannot be confirmed yet, ask the provider to send it again.
        return $payments->settle($payment)->isSettled()
            ? response('ok')
            : response('not confirmed', 503);
    }
}
