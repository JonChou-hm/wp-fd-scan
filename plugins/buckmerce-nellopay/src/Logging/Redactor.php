<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Logging;

/**
 * Recursively removes secrets and sensitive personal/banking values from log
 * context before it reaches any log sink.
 */
final class Redactor
{
    public const REDACTED = '[redacted]';

    /** Key fragments whose values are never safe to log. */
    private const SENSITIVE_FRAGMENTS = array(
        'secret',
        'password',
        'passwd',
        'token',
        'authorization',
        'cookie',
        // "api-key" / "x-api-key" request headers, the API key and the webhook key settings.
        'api_key',
        'webhook_key',
        'private_key',
        // A WooCommerce order key opens the order's pages; a checkout address opens its payment.
        'order_key',
        'redirect_url',
        'success_url',
        'fail_url',
        'cancel_url',
        'iban',
        'bban',
        'account_number',
        'debtor',
        'creditor',
        'email',
        'phone',
        'address',
        'street',
        'postal_code',
        'ssn',
        'jwt',
        'signature',
    );

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function redact($value, int $depth = 0)
    {
        if ($depth > 8) {
            return self::REDACTED;
        }
        if (is_object($value)) {
            $value = get_object_vars($value);
        }
        if (! is_array($value)) {
            return $value;
        }
        $result = array();
        foreach ($value as $key => $item) {
            if (is_string($key) && self::is_sensitive_key($key)) {
                $result[$key] = self::REDACTED;
                continue;
            }
            $result[$key] = self::redact($item, $depth + 1);
        }
        return $result;
    }

    public static function is_sensitive_key(string $key): bool
    {
        // successUrl, redirectUrl, x-api-key, "Webhook Key" → success_url, redirect_url, x_api_key, webhook_key.
        $normal = strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key) ?? $key);
        $normal = str_replace(array('-', ' '), '_', $normal);
        foreach (self::SENSITIVE_FRAGMENTS as $fragment) {
            if (str_contains($normal, $fragment)) {
                return true;
            }
        }
        return false;
    }
}
