<?php

namespace Rma\Interfaces;

/**
 * Interface for cache storage implementations
 *
 * Defines contract for storing, retrieving, and managing cached data.
 *
 * @package Rma\Interfaces
 * @since 1.7.0
 */
interface CacheInterface
{
    /**
     * Store data in cache
     *
     * @param string   $key        Cache key
     * @param mixed    $data       Data to cache
     * @param int|null $expiration Optional expiration time in seconds
     * @return void
     *
     * @since 1.7.0
     */
    public function store(string $key, $data, ?int $expiration = null): void;

    /**
     * Retrieve data from cache
     *
     * @param string $key Cache key
     * @return mixed Cached data or null if not found
     *
     * @since 1.7.0
     */
    public function retrieve(string $key);

    /**
     * Retrieve data from cache or throw exception if not found
     *
     * @param string $key Cache key
     * @return mixed Cached data
     * @throws \Exception If key not found in cache.
     *
     * @since 1.7.0
     */
    public function retrieve_or_fail(string $key);

    /**
     * Delete data from cache
     *
     * @param string $key Cache key
     * @return void
     *
     * @since 1.7.0
     */
    public function delete(string $key);

    /**
     * Clear all cached data
     *
     * @return void
     *
     * @since 1.7.0
     */
    public function clear(): void;

    /**
     * Generate cache key from fragments
     *
     * @param array $fragments Array of key components
     * @return string Generated cache key
     *
     * @since 1.7.0
     */
    public function generate_key(array $fragments): string;
}
