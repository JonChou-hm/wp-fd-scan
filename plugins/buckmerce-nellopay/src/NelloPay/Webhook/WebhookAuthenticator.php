<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Webhook;

use Buckmerce\NelloPay\NelloPay\Exception\WebhookRejectedException;

/**
 * Authenticates a Nello Pay webhook request.
 *
 * Nello Pay signs nothing: it repeats, in the "api-key" request header, the key the merchant
 * entered for the webhook in the Merchant Portal (docs/api/nello-pay/webhook-payment-status-updates.md).
 * That shared key is the only proof of origin, so it must be long, it is compared in constant
 * time, and a request without it never reaches the payment logic.
 */
final class WebhookAuthenticator
{
    public const MIN_KEY_LENGTH = 16;
    public const MAX_KEY_LENGTH = 128;

    public function __construct(#[\SensitiveParameter] private readonly string $expected)
    {
    }

    /** @throws WebhookRejectedException */
    public function authenticate(#[\SensitiveParameter] string $presented): void
    {
        if (! self::is_acceptable_key($this->expected)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::NOT_CONFIGURED);
        }
        if ('' === $presented) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::MISSING_KEY);
        }
        // Hashing both sides first keeps the comparison independent of the key length.
        if (! hash_equals(hash('sha256', $this->expected), hash('sha256', $presented))) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::INVALID_KEY);
        }
    }

    /** Printable ASCII without spaces, long enough not to be guessable. */
    public static function is_acceptable_key(#[\SensitiveParameter] string $key): bool
    {
        return 1 === preg_match('/^[\x21-\x7E]{' . self::MIN_KEY_LENGTH . ',' . self::MAX_KEY_LENGTH . '}$/', $key);
    }
}
