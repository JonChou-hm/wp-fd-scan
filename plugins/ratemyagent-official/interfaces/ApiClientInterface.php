<?php

namespace Rma\Interfaces;

/**
 * Interface for API client implementations
 *
 * Defines contract for making HTTP requests to external APIs.
 *
 * @package Rma\Interfaces
 * @since 1.7.0
 */
interface ApiClientInterface
{
    /**
     * Make GET request to API
     *
     * @param string $path    API endpoint path
     * @param array  $params  Query parameters
     * @param array  $args    Request arguments (headers, timeout, etc)
     * @return mixed API response data
     * @throws \Exception On API error.
     *
     * @since 1.7.0
     */
    public function get(string $path, array $params = [], array $args = []);
}
