<?php

/**
 * HTTP response value object.
 *
 * @package Nestero\Fakturownia\Infrastructure\Http
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Http;

/**
 * Immutable HTTP response wrapper.
 */
final class HttpResponse
{
    /**
     * Klasa `readonly` wymaga PHP 8.2, a wtyczka deklaruje 8.1 — właściwości
     * `readonly` dają tę samą niezmienność i działają od 8.1.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $body,
        public readonly array $headers,
        public readonly ?string $error = null
    ) {
    }

    /**
     * Whether the response is successful (2xx with parsable body).
     */
    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300 && $this->error === null;
    }

    /**
     * Whether the response is a client or server error.
     */
    public function isError(): bool
    {
        return $this->status >= 400 || $this->error !== null;
    }
}
