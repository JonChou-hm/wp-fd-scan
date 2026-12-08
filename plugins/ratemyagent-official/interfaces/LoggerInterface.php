<?php

namespace Rma\Interfaces;

/**
 * Interface for logger implementations (PSR-3 style)
 *
 * Defines contract for logging messages at different severity levels.
 *
 * @package Rma\Interfaces
 * @since 1.7.0
 */
interface LoggerInterface
{
    /**
     * Log error-level message
     *
     * @param string $message Error message
     * @param array  $context Additional context data
     * @return void
     *
     * @since 1.7.0
     */
    public function logError(string $message, array $context = []): void;

    /**
     * Log warning-level message
     *
     * @param string $message Warning message
     * @param array  $context Additional context data
     * @return void
     *
     * @since 1.7.0
     */
    public function logWarning(string $message, array $context = []): void;

    /**
     * Log info-level message
     *
     * @param string $message Info message
     * @param array  $context Additional context data
     * @return void
     *
     * @since 1.7.0
     */
    public function logInfo(string $message, array $context = []): void;

    /**
     * Log debug-level message
     *
     * @param string $message Debug message
     * @param array  $context Additional context data
     * @return void
     *
     * @since 1.7.0
     */
    public function logDebug(string $message, array $context = []): void;

    /**
     * Log an exception with full stack trace
     *
     * @param \Exception|\Throwable $exception Exception to log
     * @param string                $message   Optional additional message
     * @return void
     *
     * @since 1.7.0
     */
    public function logException($exception, string $message = ''): void;
}
