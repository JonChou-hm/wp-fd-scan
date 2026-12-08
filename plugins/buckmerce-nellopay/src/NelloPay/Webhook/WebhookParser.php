<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Webhook;

use Buckmerce\NelloPay\NelloPay\DTO\WebhookEvent;
use Buckmerce\NelloPay\NelloPay\Exception\WebhookRejectedException;
use Buckmerce\NelloPay\Support\ExactJson;

/** Turns the raw body of an authenticated webhook request into a validated event. */
final class WebhookParser
{
    public const MAX_BODY_BYTES = 65536;

    /** @throws WebhookRejectedException */
    public static function parse(string $raw_body): WebhookEvent
    {
        if (strlen($raw_body) > self::MAX_BODY_BYTES) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::OVERSIZED_BODY);
        }
        // An update is a JSON object; a list, a string or a number is not one.
        if ('{' !== substr(ltrim($raw_body), 0, 1)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::INVALID_JSON);
        }
        $data = ExactJson::decode($raw_body);
        if (! is_array($data)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A reason code for the caller, never output.
            throw new WebhookRejectedException(WebhookRejectedException::INVALID_JSON);
        }
        return WebhookEvent::from_payload($data);
    }
}
