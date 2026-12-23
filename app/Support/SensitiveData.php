<?php

namespace App\Support;

/** Masks secrets in request input before it is stored anywhere. */
class SensitiveData
{
    public const MASK = '[REDACTED]';

    /**
     * Matched against field NAMES. Deliberately broad on password/secret/token/key so a new
     * form field (e.g. a payment gateway's "webhook_secret") is covered without being listed.
     */
    private const PATTERN = '/password|passwd|secret|token|api_?key|private_?key|encryption_?key|certificate'
        . '|^public_key$|^service_id$|^bvn$|^pin$|^otp$|^cvv$'
        . '|account_?number|salary|_allowances?$|^nhis_amount$|^annual_rent$/i';

    public static function isSensitive(string $field): bool
    {
        return preg_match(self::PATTERN, $field) === 1;
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @param  array<string, int>        $masked  filled with field name => times masked
     */
    public static function mask(array $data, array &$masked = []): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                if ($value !== null && $value !== '' && $value !== self::MASK) {
                    $data[$key]   = self::MASK;
                    $masked[$key] = ($masked[$key] ?? 0) + 1;
                }
            } elseif (is_array($value)) {
                $data[$key] = self::mask($value, $masked);
            }
        }

        return $data;
    }
}
