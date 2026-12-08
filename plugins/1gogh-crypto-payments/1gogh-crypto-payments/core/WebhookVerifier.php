<?php

namespace OneGoghPay\Core;

/**
 * Checks `X-Webhook-Signature: v1=<hex>` = HMAC-SHA256("{X-Webhook-Timestamp}.{raw body}", webhook secret).
 */
class WebhookVerifier
{
    const SIGNATURE_PREFIX = 'v1=';
    const DEFAULT_TOLERANCE_SECONDS = 300;

    /**
     * @param string $rawBody the body exactly as received — never a re-encoded copy
     * @param string $signature
     * @param string $timestamp
     * @param string $secret
     * @param int $toleranceSeconds
     * @param int|null $now
     * @return bool
     */
    public static function isValid(string $rawBody, string $signature, string $timestamp, string $secret, int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS, ?int $now = null): bool
    {
        if (!$secret || !$signature || !ctype_digit($timestamp)) {
            return false;
        }

        if (abs(($now === null ? time() : $now) - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = self::SIGNATURE_PREFIX . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

        return hash_equals($expected, trim($signature));
    }
}
