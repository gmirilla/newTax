<?php

namespace App\Services\Gateways;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class PaystackGateway implements PaymentGatewayDriver
{
    public function key(): string
    {
        return 'paystack';
    }

    public function label(): string
    {
        return 'Paystack';
    }

    public function fields(): array
    {
        return [
            'public_key' => ['label' => 'Public key', 'placeholder' => 'pk_test_… or pk_live_…'],
            'secret_key' => ['label' => 'Secret key', 'placeholder' => 'sk_test_… or sk_live_…'],
        ];
    }

    public function rules(string $mode): array
    {
        return [
            'public_key' => ['required', 'string', 'max:200', "regex:/^pk_{$mode}_[A-Za-z0-9]+$/"],
            'secret_key' => ['required', 'string', 'max:200', "regex:/^sk_{$mode}_[A-Za-z0-9]+$/"],
        ];
    }

    public function secretField(): string
    {
        return 'secret_key';
    }

    public function testConnection(array $credentials): bool
    {
        try {
            $response = $this->client($credentials)->get($this->url('balance'));
        } catch (ConnectionException) {
            return false;
        }

        return $response->successful() && $response->json('status') === true;
    }

    public function initialize(array $credentials, array $order): ?string
    {
        try {
            $response = $this->client($credentials)->post($this->url('transaction/initialize'), [
                'reference'    => $order['reference'],
                'amount'       => $order['amount_kobo'],
                'currency'     => $order['currency'],
                'email'        => $order['email'],
                'callback_url' => $order['callback_url'],
                'metadata'     => ['invoice_number' => $order['invoice_number']],
            ]);
        } catch (ConnectionException) {
            return null;
        }

        $url = $response->successful() ? $response->json('data.authorization_url') : null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    public function verify(array $credentials, string $reference): ?array
    {
        try {
            $response = $this->client($credentials)->get($this->url('transaction/verify/' . rawurlencode($reference)));
        } catch (ConnectionException) {
            return null;
        }

        if (!$response->successful() || $response->json('status') !== true
            || $response->json('data.reference') !== $reference) {
            return null;
        }

        return [
            'status' => match ($response->json('data.status')) {
                'success'            => 'success',
                'failed', 'reversed' => 'failed',
                default              => 'pending', // abandoned, ongoing, queued …
            },
            'amount_kobo' => (int) $response->json('data.amount'),
            'currency'    => (string) $response->json('data.currency'),
            'fee_kobo'    => is_numeric($response->json('data.fees')) ? (int) $response->json('data.fees') : null,
        ];
    }

    public function signatureHeader(): string
    {
        return 'x-paystack-signature';
    }

    public function validSignature(array $credentials, string $body, ?string $signature): bool
    {
        $secret = $credentials['secret_key'] ?? '';

        return $secret !== '' && $signature !== null
            && hash_equals(hash_hmac('sha512', $body, $secret), $signature);
    }

    public function successReference(array $payload): ?string
    {
        $reference = $payload['data']['reference'] ?? null;

        return ($payload['event'] ?? null) === 'charge.success' && is_string($reference) ? $reference : null;
    }

    private function client(array $credentials): PendingRequest
    {
        return Http::withToken($credentials['secret_key'] ?? '')->acceptJson()->timeout(15);
    }

    private function url(string $path): string
    {
        return rtrim(config('paystack.payment_url'), '/') . '/' . $path;
    }
}
