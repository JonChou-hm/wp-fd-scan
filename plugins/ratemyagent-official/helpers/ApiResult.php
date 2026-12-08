<?php

namespace Rma\Helpers;

/**
 * Result wrapper for API operations
 *
 * Provides consistent success/failure response handling with optional error messages.
 *
 * @package Rma\Helpers
 * @since 1.7.0
 */
class ApiResult
{
    private bool $success;
    private $data;
    private ?string $error;

    /**
     * Private constructor - use static factory methods instead
     *
     * @param bool        $success Whether the operation succeeded
     * @param mixed       $data    Result data on success
     * @param string|null $error   Error message on failure
     */
    private function __construct(bool $success, $data, ?string $error)
    {
        $this->success = $success;
        $this->data = $data;
        $this->error = $error;
    }

    /**
     * Create successful result
     *
     * @param mixed $data Result data
     * @return self
     * @since 1.7.0
     */
    public static function success($data): self
    {
        return new self(true, $data, null);
    }

    /**
     * Create failure result
     *
     * @param string $error Error message
     * @return self
     * @since 1.7.0
     */
    public static function failure(string $error): self
    {
        return new self(false, null, $error);
    }

    /**
     * Check if operation was successful
     *
     * @return bool True if successful
     * @since 1.7.0
     */
    public function isSuccess(): bool
    {
        return $this->success;
    }

    /**
     * Check if operation failed
     *
     * @return bool True if failed
     * @since 1.7.0
     */
    public function isFailure(): bool
    {
        return !$this->success;
    }

    /**
     * Get result data
     *
     * @return mixed Result data or null if failed
     * @since 1.7.0
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * Get error message
     *
     * @return string|null Error message or null if successful
     * @since 1.7.0
     */
    public function getError(): ?string
    {
        return $this->error;
    }

    /**
     * Get data or return default value if failed
     *
     * @param mixed $default Default value to return on failure
     * @return mixed Data on success, default on failure
     * @since 1.7.0
     */
    public function getDataOr($default)
    {
        return $this->success ? $this->data : $default;
    }

    /**
     * Execute callback with data if successful
     *
     * @param callable $callback Callback to execute with data
     * @return self This result for chaining
     * @since 1.7.0
     */
    public function onSuccess(callable $callback): self
    {
        if ($this->success) {
            $callback($this->data);
        }
        return $this;
    }

    /**
     * Execute callback with error if failed
     *
     * @param callable $callback Callback to execute with error message
     * @return self This result for chaining
     * @since 1.7.0
     */
    public function onFailure(callable $callback): self
    {
        if (!$this->success) {
            $callback($this->error);
        }
        return $this;
    }
}
