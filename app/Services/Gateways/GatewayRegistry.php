<?php

namespace App\Services\Gateways;

class GatewayRegistry
{
    /** Listed on the settings page, not selectable yet. */
    public const COMING_SOON = ['Flutterwave', 'Monnify'];

    /** @return array<string, PaymentGatewayDriver> */
    public function all(): array
    {
        $drivers = [new PaystackGateway()];

        return collect($drivers)->keyBy->key()->all();
    }

    public function get(string $key): PaymentGatewayDriver
    {
        return $this->all()[$key] ?? throw new \InvalidArgumentException('Unknown payment gateway.');
    }
}
