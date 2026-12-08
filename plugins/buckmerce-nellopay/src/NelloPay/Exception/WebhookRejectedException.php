<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\NelloPay\Exception;

use Buckmerce\NelloPay\Exception\PluginException;

/** A webhook request failed authentication or is not a usable payload. It must never reach business logic. */
final class WebhookRejectedException extends PluginException
{
    public const NOT_CONFIGURED = 'not_configured';
    public const MISSING_KEY = 'missing_key';
    public const INVALID_KEY = 'invalid_key';
    public const OVERSIZED_BODY = 'oversized_body';
    public const INVALID_JSON = 'invalid_json';
    public const INVALID_PAYLOAD = 'invalid_payload';

    public function __construct(public readonly string $reason)
    {
        parent::__construct('Nello Pay webhook rejected: ' . $reason);
    }
}
