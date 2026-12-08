<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Settings;

/**
 * Non-secret identity of a Nello Pay account.
 *
 * Nello Pay identifies a merchant by one API key per environment and nothing else. The plugin
 * records, next to every payment attempt, a short one-way hash of the key that created it, so
 * an attempt can be traced to the account that will receive its money and is never reused
 * after the merchant switched to another account. The key itself is never stored outside the
 * settings option and cannot be recovered from the fingerprint.
 */
final class AccountIdentity
{
    public static function fingerprint(#[\SensitiveParameter] string $api_key): string
    {
        $api_key = trim($api_key);
        return '' === $api_key ? '' : substr(hash('sha256', 'buckmerce-nellopay-account:' . $api_key), 0, 16);
    }
}
