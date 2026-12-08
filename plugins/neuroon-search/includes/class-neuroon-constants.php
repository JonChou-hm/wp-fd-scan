<?php
/**
 * Neuroon Constants
 *
 * Centralizes magic numbers and configuration values for maintainability.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Neuroon_Constants
 *
 * Provides named constants for configuration values used throughout the plugin.
 */
class Neuroon_Constants {

    /** Default API request timeout in seconds */
    const API_TIMEOUT = 60;

    /** API timeout for quick operations (verification, status checks) */
    const API_TIMEOUT_SHORT = 15;

    /** Default batch size for product sync */
    const DEFAULT_BATCH_SIZE = 50;

    /** Maximum batch size allowed */
    const MAX_BATCH_SIZE = 500;

    /** Minimum batch size allowed */
    const MIN_BATCH_SIZE = 10;

    /** Maximum retry attempts for failed requests */
    const RATE_LIMIT_RETRIES = 3;

    /** Initial backoff delay in milliseconds */
    const INITIAL_BACKOFF_MS = 1000;

    /** Maximum backoff delay in milliseconds */
    const MAX_BACKOFF_MS = 32000;

    /** Default lock timeout in seconds */
    const LOCK_TIMEOUT = 300;

    /** Lock timeout for long operations */
    const LOCK_TIMEOUT_LONG = 600;

    /** Drift detection page size per API request */
    const DRIFT_PAGE_SIZE = 100;

    /** Maximum drift detection pages per cron run */
    const DRIFT_MAX_PAGES_PER_RUN = 8;

    /** Maximum retry attempts before permanent failure */
    const MAX_RETRY_ATTEMPTS = 3;

    /** Admin notice display duration in seconds */
    const ADMIN_NOTICE_DURATION = 45;

    /** Maximum items per page */
    const MAX_PER_PAGE = 500;

    /**
     * Get batch size from options with bounds validation
     *
     * @return int Validated batch size
     */
    public static function get_batch_size() {
        $batch_size = (int) get_option('neuroon_batch_size', self::DEFAULT_BATCH_SIZE);
        return max(self::MIN_BATCH_SIZE, min($batch_size, self::MAX_BATCH_SIZE));
    }

    public static function sync_batch_size() {
        return (int) apply_filters('neuroon_batch_size', self::get_batch_size());
    }

    public static function batch_size_from_request($raw) {
        if (null === $raw) {
            return self::DEFAULT_BATCH_SIZE;
        }
        return abs((int) $raw);
    }
}
