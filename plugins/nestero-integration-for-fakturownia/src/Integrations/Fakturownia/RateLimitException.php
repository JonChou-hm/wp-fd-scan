<?php

/**
 * API rate limit response (HTTP 429).
 *
 * @package Nestero\Fakturownia\Integrations\Fakturownia
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\Fakturownia;

use Exception;

/**
 * Carries the server-supplied `Retry-After` hint so the queue can respect it
 * instead of using the generic backoff (Edge Case #62).
 */
final class RateLimitException extends Exception
{
    /**
     * @param int|null $retryAfter Seconds to wait, when the API said so.
     */
    public function __construct( string $message, private readonly ?int $retryAfter = null )
    {
        parent::__construct( $message, 429 );
    }

    /**
     * Seconds to wait before retrying, or null when the API gave no hint.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
