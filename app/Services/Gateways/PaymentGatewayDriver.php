<?php

namespace App\Services\Gateways;

interface PaymentGatewayDriver
{
    public function key(): string;

    public function label(): string;

    /**
     * Credential inputs, keyed by field name.
     *
     * @return array<string, array{label: string, placeholder: string}>
     */
    public function fields(): array;

    /** Validation rules for the credential inputs in the given mode (test|live). */
    public function rules(string $mode): array;

    /** The field whose last four characters are shown to identify the saved key. */
    public function secretField(): string;

    /** Ask the provider whether these keys work. */
    public function testConnection(array $credentials): bool;

    /**
     * Open a checkout.
     *
     * @param array{reference: string, amount_kobo: int, currency: string, email: string, callback_url: string, invoice_number: string} $order
     * @return string|null the payment page URL
     */
    public function initialize(array $credentials, array $order): ?string;

    /**
     * Ask the provider about a transaction.
     *
     * @return array{status: 'success'|'failed'|'pending', amount_kobo: int, currency: string, fee_kobo: ?int}|null null if it could not be asked
     */
    public function verify(array $credentials, string $reference): ?array;

    /** HTTP header carrying the webhook signature. */
    public function signatureHeader(): string;

    public function validSignature(array $credentials, string $body, ?string $signature): bool;

    /** The reference in a "payment succeeded" notification, or null for any other event. */
    public function successReference(array $payload): ?string;
}
