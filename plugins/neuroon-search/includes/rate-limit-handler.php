<?php
/**
 * Rate Limit Handler
 * Handles 429 responses from the backend API and manages rate limit state
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Neuroon_Rate_Limit_Handler
 *
 * Wraps wp_remote_request to detect and handle 429 rate limit responses
 * Stores rate limit state in WordPress transients for UI display
 */
class Neuroon_Rate_Limit_Handler
{

    /**
     * Transient key prefix for rate limit state
     */
    const TRANSIENT_PREFIX = 'neuroon_rate_limit_';

    /**
     * All known API endpoint keys for rate limiting.
     * Single source of truth — used by get_all_rate_limits, clear_all, and get_all_failure_counts.
     */
    const ALL_ENDPOINTS = array(
        'sync',
        'shop-info',
        'verification',
        'verify-action',
        'unverify-action',
        'default',
        'products-list',
        'reconcile-batch',
        'view-description',
        'product-import',
        'drift-detection',
        'shop-analytics',
        'products-batch-fetch',
        'delete-product',
        'conversion-tracking',
    );

    /**
     * Transient key for failure count tracking
     */
    const FAILURE_COUNT_PREFIX = 'neuroon_failure_count_';

    /**
     * Memory cache for rate limit data (per-request optimization)
     *
     * Avoids hitting the database for every is_rate_limited() or
     * get_failure_count() call during batch operations.
     *
     * @var array
     */
    private static $rate_limit_cache = array();

    /**
     * Memory cache for failure counts (per-request optimization)
     *
     * @var array
     */
    private static $failure_count_cache = array();

    /**
     * Get cached transient value or fetch from database
     *
     * @param string $key Transient key
     * @param string $cache_type Either 'rate_limit' or 'failure_count'
     * @return mixed Transient value or false
     */
    private static function get_cached_transient($key, $cache_type = 'rate_limit')
    {
        $cache = ($cache_type === 'failure_count')
            ? self::$failure_count_cache
            : self::$rate_limit_cache;

        // Check memory cache first
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        // Fetch from database
        $value = get_transient($key);

        if ($cache_type === 'failure_count') {
            self::$failure_count_cache[$key] = $value;
        } else {
            self::$rate_limit_cache[$key] = $value;
        }

        return $value;
    }

    /**
     * Set transient and update memory cache
     *
     * @param string $key Transient key
     * @param mixed $value Value to store
     * @param int $expiration Expiration in seconds
     * @param string $cache_type Either 'rate_limit' or 'failure_count'
     * @return bool True if successful
     */
    private static function set_cached_transient($key, $value, $expiration, $cache_type = 'rate_limit')
    {
        // Update memory cache
        if ($cache_type === 'failure_count') {
            self::$failure_count_cache[$key] = $value;
        } else {
            self::$rate_limit_cache[$key] = $value;
        }

        // Persist to database
        return set_transient($key, $value, $expiration);
    }

    /**
     * Delete transient and update memory cache
     *
     * @param string $key Transient key
     * @param string $cache_type Either 'rate_limit' or 'failure_count'
     * @return bool True if successful
     */
    private static function delete_cached_transient($key, $cache_type = 'rate_limit')
    {
        // Update memory cache
        if ($cache_type === 'failure_count') {
            self::$failure_count_cache[$key] = false;
        } else {
            self::$rate_limit_cache[$key] = false;
        }

        // Remove from database
        return delete_transient($key);
    }

    /**
     * Clear all memory caches (useful for testing)
     */
    public static function clear_memory_cache()
    {
        self::$rate_limit_cache = array();
        self::$failure_count_cache = array();
    }

    public static function site_url_block($endpoint_key = 'default')
    {
        if ('verify-action' === $endpoint_key) {
            return null;
        }
        $changed = class_exists('\Neuroon\Connector\Connector')
            && method_exists('\Neuroon\Connector\Connector', 'site_url_changed')
            && \Neuroon\Connector\Connector::site_url_changed();
        if (!$changed) {
            return null;
        }
        return new WP_Error(
            'neuroon_site_url_changed',
            __('This site is not the address Neuroon has for this store. Nothing is sent to Neuroon until you choose "I moved to this address" or "It is a copy (testing or staging)" in the Neuroon connection screen.', 'neuroon-search')
        );
    }

    private static function refusal_before_request($endpoint_key)
    {
        $blocked = self::site_url_block($endpoint_key);
        if (null !== $blocked) {
            return $blocked;
        }
        if (self::is_rate_limited($endpoint_key)) {
            $seconds_remaining = self::seconds_until_allowed($endpoint_key);
            return new WP_Error(
                'rate_limit_active',
                sprintf(
                    /* translators: %d: number of seconds to wait before retrying */
                    __('Too many requests. Please wait %d seconds and try again.', 'neuroon-search'),
                    $seconds_remaining
                ),
                [
                    'retry_after' => $seconds_remaining,
                    'endpoint' => $endpoint_key
                ]
            );
        }
        return null;
    }

    /**
     * Make an API request with rate limit handling
     *
     * @param string $url Full API URL
     * @param array $args wp_remote_request arguments
     * @param string $endpoint_key Unique identifier for this endpoint (e.g., 'sync', 'shop-info')
     * @return array|WP_Error Response array or WP_Error on failure
     */
    public static function request($url, $args = array(), $endpoint_key = 'default')
    {
        $refusal = self::refusal_before_request($endpoint_key);
        if (null !== $refusal) {
            return $refusal;
        }

        if (!isset($args['sslverify'])) {
            $args['sslverify'] = true;
        }

        // Make the request
        $response = wp_remote_request($url, $args);

        // Check for errors
        if (is_wp_error($response)) {
            return $response;
        }

        return self::handle_response($response, $endpoint_key);
    }

    private static function handle_response($response, $endpoint_key)
    {
        // Get response code
        $status_code = wp_remote_retrieve_response_code($response);

        // Handle 429 Too Many Requests
        if ($status_code === 429) {
            return self::handle_rate_limit_response($response, $endpoint_key);
        }

        self::store_rate_limit_info($response, $endpoint_key);

        return $response;
    }

    /**
     * Make an API request with automatic retry and exponential backoff.
     *
     * Automatically retries failed requests (network errors, timeouts, 5xx errors)
     * with exponential backoff and jitter. Does NOT retry 4xx errors (except 429).
     *
     * @param string $url Full API URL
     * @param array $args wp_remote_request arguments
     * @param string $endpoint_key Unique identifier for this endpoint
     * @param int $max_retries Maximum retry attempts (default: 3)
     * @return array|WP_Error Response array or WP_Error on final failure
     */
    public static function request_with_retry($url, $args = array(), $endpoint_key = 'default', $max_retries = null)
    {
        $interactive = function_exists('wp_doing_ajax') && wp_doing_ajax();

        if ($max_retries === null) {
            $max_retries = $interactive ? 1 : Neuroon_Constants::RATE_LIMIT_RETRIES;
        }
        $attempt = 0;
        $last_error = null;

        while ($attempt <= $max_retries) {
            if ($attempt > 0) {
                self::pause_before_retry($attempt, $max_retries, $endpoint_key, $interactive);
            }

            list($final, $error) = self::attempt_outcome(self::request($url, $args, $endpoint_key), $endpoint_key, $attempt);
            if ($final) {
                return $error;
            }
            if (null !== $error) {
                $last_error = $error;
            }

            $attempt++;
        }

        // All retries exhausted - return last error
        neuroon_log(sprintf(
            'Neuroon: All retry attempts exhausted for endpoint=%s. Last error: %s',
            $endpoint_key,
            is_wp_error($last_error) ? $last_error->get_error_message() : 'Unknown'
        ));

        return $last_error;
    }

    private static function attempt_outcome($response, $endpoint_key, $attempt)
    {
        if (is_wp_error($response)) {
            return self::error_outcome($response, $endpoint_key);
        }
        $status_code = wp_remote_retrieve_response_code($response);
        if (self::is_final_status($status_code)) {
            self::clear_failure_count($endpoint_key);
            return array(true, $response);
        }
        return self::status_outcome($status_code, $attempt, $endpoint_key);
    }

    private static function error_outcome($response, $endpoint_key)
    {
        if (in_array($response->get_error_code(), ['rate_limit_active', 'rate_limit_exceeded', 'neuroon_site_url_changed'])) {
            return array(true, $response);
        }
        self::increment_failure_count($endpoint_key);
        return array(false, $response);
    }

    private static function status_outcome($status_code, $attempt, $endpoint_key)
    {
        if (!self::is_retryable_status($status_code)) {
            return array(false, null);
        }
        self::increment_failure_count($endpoint_key);
        return array(false, self::server_error($status_code, $attempt));
    }

    private static function pause_before_retry($attempt, $max_retries, $endpoint_key, $interactive)
    {
        $backoff_ms = self::calculate_backoff_delay($attempt, $endpoint_key);
        if ($interactive && $backoff_ms > 2000) {
            $backoff_ms = 2000;
        }

        neuroon_log(sprintf(
            'Neuroon: Retry attempt %d/%d for endpoint=%s after %dms',
            $attempt,
            $max_retries,
            $endpoint_key,
            $backoff_ms
        ));

        // Sleep with backoff delay (convert ms to microseconds)
        usleep($backoff_ms * 1000);
    }

    private static function is_final_status($status_code)
    {
        if ($status_code >= 200 && $status_code < 300) {
            return true;
        }
        return $status_code >= 400 && $status_code < 500 && $status_code !== 429;
    }

    private static function is_retryable_status($status_code)
    {
        return $status_code >= 500 || $status_code === 429;
    }

    private static function server_error($status_code, $attempt)
    {
        return new WP_Error(
            'server_error',
            /* translators: %d: HTTP status code returned by the API */
            sprintf( esc_html__('Neuroon API temporarily unavailable (HTTP %d). Retrying...', 'neuroon-search'), $status_code),
            ['status' => $status_code, 'attempt' => $attempt]
        );
    }

    /**
     * Calculate exponential backoff delay with jitter.
     *
     * Formula: min(MAX_BACKOFF, INITIAL_BACKOFF * 2^attempt) + random_jitter
     *
     * @param int $attempt Current attempt number (1-indexed)
     * @param string $endpoint_key Endpoint identifier (for failure tracking)
     * @return int Delay in milliseconds
     */
    private static function calculate_backoff_delay($attempt, $endpoint_key)
    {
        // Get failure count for this endpoint (affects base delay)
        $failure_count = self::get_failure_count($endpoint_key);

        // Base exponential backoff: 2^attempt
        $base_delay = Neuroon_Constants::INITIAL_BACKOFF_MS * pow(2, $attempt - 1);

        // Apply failure count multiplier (more consecutive failures = longer delays)
        // 0-5 failures: 1x, 6-10: 1.5x, 11-20: 2x, 21+: 3x
        $multiplier = 1.0;
        if ($failure_count > 20) {
            $multiplier = 3.0;
        } elseif ($failure_count > 10) {
            $multiplier = 2.0;
        } elseif ($failure_count > 5) {
            $multiplier = 1.5;
        }

        $base_delay = (int) ($base_delay * $multiplier);

        // Cap at maximum backoff
        $base_delay = min($base_delay, Neuroon_Constants::MAX_BACKOFF_MS);

        // Add jitter (±25% random variation to prevent thundering herd)
        $jitter_range = (int) ($base_delay * 0.25);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- mt_rand() for backoff jitter only, not a security/crypto context
        $jitter = mt_rand(-$jitter_range, $jitter_range);

        return max(0, $base_delay + $jitter);
    }

    /**
     * Get consecutive failure count for an endpoint.
     *
     * @param string $endpoint_key Endpoint identifier
     * @return int Failure count
     */
    private static function get_failure_count($endpoint_key)
    {
        $key = self::FAILURE_COUNT_PREFIX . $endpoint_key;
        $count = self::get_cached_transient($key, 'failure_count');
        return $count !== false ? (int) $count : 0;
    }

    /**
     * Increment consecutive failure count for an endpoint.
     *
     * @param string $endpoint_key Endpoint identifier
     */
    private static function increment_failure_count($endpoint_key)
    {
        $current = self::get_failure_count($endpoint_key);
        $new_count = $current + 1;

        $key = self::FAILURE_COUNT_PREFIX . $endpoint_key;
        self::set_cached_transient($key, $new_count, 600, 'failure_count');

        neuroon_log(sprintf(
            'Neuroon: Failure count for endpoint=%s increased to %d',
            $endpoint_key,
            $new_count
        ));
    }

    /**
     * Clear consecutive failure count for an endpoint.
     *
     * @param string $endpoint_key Endpoint identifier
     */
    private static function clear_failure_count($endpoint_key)
    {
        $current = self::get_failure_count($endpoint_key);
        if ($current > 0) {
            $key = self::FAILURE_COUNT_PREFIX . $endpoint_key;
            self::delete_cached_transient($key, 'failure_count');
            neuroon_log(sprintf(
                'Neuroon: Cleared failure count for endpoint=%s (was %d)',
                $endpoint_key,
                $current
            ));
        }
    }

    /**
     * Handle a 429 rate limit response
     *
     * @param array $response WordPress HTTP API response
     * @param string $endpoint_key Endpoint identifier
     * @return WP_Error
     */
    private static function handle_rate_limit_response($response, $endpoint_key)
    {
        $headers = wp_remote_retrieve_headers($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        // Validate JSON decode result
        if (!is_array($body)) {
            $body = array();
        }

        // Extract retry-after from header (in seconds)
        // Headers object supports array access via ArrayAccess interface
        $retry_after = isset($headers['retry-after']) ? (int) $headers['retry-after'] : 60;

        // Extract rate limit info from headers
        $limit = isset($headers['x-ratelimit-limit']) ? (int) $headers['x-ratelimit-limit'] : 0;
        $remaining = isset($headers['x-ratelimit-remaining']) ? (int) $headers['x-ratelimit-remaining'] : 0;

        // Extract info from body (if available)
        $error_message = isset($body['message'])
            ? $body['message']
            : __('Too many requests. Please try again later.', 'neuroon-search');

        $rate_limit_data = array(
            'blocked_until' => time() + $retry_after,
            'retry_after' => $retry_after,
            'limit' => $limit,
            'remaining' => $remaining,
            'timestamp' => current_time('mysql'),
        );

        $key = self::TRANSIENT_PREFIX . $endpoint_key;
        self::set_cached_transient($key, $rate_limit_data, $retry_after + 10, 'rate_limit');

        // Log for debugging
        neuroon_log(sprintf(
            'Neuroon: Rate limit exceeded for endpoint=%s, retry_after=%ds, limit=%d',
            $endpoint_key,
            $retry_after,
            $limit
        ));

        return new WP_Error(
            'rate_limit_exceeded',
            $error_message,
            array(
                'status' => 429,
                'retry_after' => $retry_after,
                'limit' => $limit,
                'remaining' => $remaining,
                'endpoint' => $endpoint_key,
                'blocked_until' => $rate_limit_data['blocked_until'],
            )
        );
    }

    /**
     * Store rate limit info from successful responses
     * This allows UI to show remaining requests even when not rate limited
     *
     * @param array $response WordPress HTTP API response
     * @param string $endpoint_key Endpoint identifier
     */
    private static function store_rate_limit_info($response, $endpoint_key)
    {
        $headers = wp_remote_retrieve_headers($response);

        // Only store if headers are present
        if (!isset($headers['x-ratelimit-limit'])) {
            return;
        }

        $limit = (int) $headers['x-ratelimit-limit'];
        $remaining = (int) $headers['x-ratelimit-remaining'];

        $rate_limit_data = array(
            'blocked_until' => null,
            'retry_after' => 0,
            'limit' => $limit,
            'remaining' => $remaining,
            'timestamp' => current_time('mysql'),
        );

        $key = self::TRANSIENT_PREFIX . $endpoint_key;
        self::set_cached_transient($key, $rate_limit_data, 120, 'rate_limit');
    }

    /**
     * Check if currently rate limited for an endpoint
     *
     * @param string $endpoint_key Endpoint identifier
     * @return bool True if rate limited, false otherwise
     */
    public static function is_rate_limited($endpoint_key)
    {
        $key = self::TRANSIENT_PREFIX . $endpoint_key;
        $data = self::get_cached_transient($key, 'rate_limit');

        if (!$data || !isset($data['blocked_until'])) {
            return false;
        }

        if ($data['blocked_until'] === null || $data['blocked_until'] <= time()) {
            self::delete_cached_transient($key, 'rate_limit');
            return false;
        }

        return true;
    }

    /**
     * Get seconds until rate limit expires
     *
     * @param string $endpoint_key Endpoint identifier
     * @return int Seconds remaining, or 0 if not rate limited
     */
    public static function seconds_until_allowed($endpoint_key)
    {
        $key = self::TRANSIENT_PREFIX . $endpoint_key;
        $data = self::get_cached_transient($key, 'rate_limit');

        if (!$data || !isset($data['blocked_until']) || $data['blocked_until'] === null) {
            return 0;
        }

        $seconds = $data['blocked_until'] - time();
        return max(0, $seconds);
    }

    /**
     * Get current rate limit info for an endpoint
     *
     * @param string $endpoint_key Endpoint identifier
     * @return array|null Rate limit data or null if not available
     */
    public static function get_rate_limit_info($endpoint_key)
    {
        $key = self::TRANSIENT_PREFIX . $endpoint_key;
        $data = self::get_cached_transient($key, 'rate_limit');

        if (!$data) {
            return null;
        }

        // Add computed fields
        $data['is_blocked'] = self::is_rate_limited($endpoint_key);
        $data['seconds_remaining'] = self::seconds_until_allowed($endpoint_key);

        return $data;
    }

    /**
     * Get rate limit info for all tracked endpoints
     *
     * @return array Associative array of endpoint_key => rate_limit_data
     */
    public static function get_all_rate_limits()
    {
        global $wpdb;

        $results = array();

        foreach (self::ALL_ENDPOINTS as $endpoint) {
            $info = self::get_rate_limit_info($endpoint);
            if ($info !== null) {
                $results[$endpoint] = $info;
            }
        }

        return $results;
    }

    /**
     * Clear rate limit state for an endpoint
     * Useful for manual override by admin
     *
     * @param string $endpoint_key Endpoint identifier
     */
    public static function clear_rate_limit($endpoint_key)
    {
        $key = self::TRANSIENT_PREFIX . $endpoint_key;
        self::delete_cached_transient($key, 'rate_limit');
    }

    /**
     * Clear all rate limit states and failure counts
     */
    public static function clear_all_rate_limits()
    {
        foreach (self::ALL_ENDPOINTS as $endpoint) {
            self::clear_rate_limit($endpoint);
            self::clear_failure_count($endpoint);
        }
    }

    /**
     * Get failure count statistics for all endpoints (for admin dashboard).
     *
     * @return array Associative array of endpoint_key => failure_count
     */
    public static function get_all_failure_counts()
    {
        $results = array();

        foreach (self::ALL_ENDPOINTS as $endpoint) {
            $count = self::get_failure_count($endpoint);
            if ($count > 0) {
                $results[$endpoint] = $count;
            }
        }

        return $results;
    }

    /**
     * Format retry-after time as human-readable string
     *
     * @param int $seconds Seconds to wait
     * @return string Formatted time string
     */
    public static function format_retry_time($seconds)
    {
        if ($seconds < 60) {
            /* translators: %d: number of seconds */
            return sprintf(_n('%d second', '%d seconds', $seconds, 'neuroon-search'), $seconds);
        }

        $minutes = ceil($seconds / 60);
        /* translators: %d: number of minutes */
        return sprintf(_n('%d minute', '%d minutes', $minutes, 'neuroon-search'), $minutes);
    }

    /**
     * Get admin notice HTML for rate limit error
     *
     * @param WP_Error $error WP_Error from rate limit
     * @return string HTML for admin notice
     */
    public static function get_rate_limit_notice_html($error)
    {
        if (!is_wp_error($error) || !in_array($error->get_error_code(), ['rate_limit_exceeded', 'rate_limit_active'])) {
            return '';
        }

        $data = $error->get_error_data();
        $retry_after = isset($data['retry_after']) ? (int) $data['retry_after'] : 0;
        $endpoint = isset($data['endpoint']) ? esc_html($data['endpoint']) : 'unknown';

        $message = sprintf(
            '<strong>%s</strong><br>%s<br><small>%s: %s | %s: %s</small>',
            __('Rate Limit Exceeded', 'neuroon-search'),
            esc_html($error->get_error_message()),
            __('Endpoint', 'neuroon-search'),
            $endpoint,
            __('Retry after', 'neuroon-search'),
            self::format_retry_time($retry_after)
        );

        return sprintf(
            '<div class="neuroon-notice-v2 neuroon-notice-v2--warning">%s<div class="neuroon-notice-v2-content"><p>%s</p></div></div>',
            Neuroon_Verification::get_lucide_icon('clock'),
            $message
        );
    }
}
