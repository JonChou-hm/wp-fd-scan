<?php

/**
 * HTTP client interface.
 *
 * @package Nestero\Fakturownia\Infrastructure\Http
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Http;

/**
 * Abstraction over WordPress HTTP API.
 */
interface HttpClientInterface
{
    /**
     * Perform a GET request.
     *
     * @param array<string, mixed> $args Request arguments.
     */
    public function get( string $url, array $args = array() ): HttpResponse;

    /**
     * Perform a POST request.
     *
     * @param array<string, mixed> $body Request body.
     * @param array<string, mixed> $args Request arguments.
     */
    public function post( string $url, array $body = array(), array $args = array() ): HttpResponse;

    /**
     * Perform a PUT request.
     *
     * @param array<string, mixed> $body Request body.
     * @param array<string, mixed> $args Request arguments.
     */
    public function put( string $url, array $body = array(), array $args = array() ): HttpResponse;

    /**
     * Perform a DELETE request.
     *
     * @param array<string, mixed> $args Request arguments.
     */
    public function delete( string $url, array $args = array() ): HttpResponse;
}
