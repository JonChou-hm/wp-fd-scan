<?php
/**
 * Rate Limiter Class
 *
 * @package RuxoSEO\Security
 * @since 16.1.0
 */

namespace RuxoSEO\Security;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Rate Limiter class
 *
 * Prevents abuse by limiting action frequency per user
 */
class Rate_Limiter
{

    /**
     * Default limits for different actions
     */
    const LIMITS = [
        'generate_seo' => [
            'limit' => 50,
            'period' => 3600, // 1 hour
        ],
        'auto_optimize' => [
            'limit' => 30,
            'period' => 3600, // 1 hour
        ],
        'api_call' => [
            'limit' => 100,
            'period' => 3600, // 1 hour
        ],
    ];

    /**
     * Check if action is allowed for user
     *
     * @param int $user_id User ID
     * @param string $action Action name
     * @param int|null $limit Custom limit (optional)
     * @param int|null $period Custom period in seconds (optional)
     * @return bool True if allowed
     */
    public function check($user_id, $action, $limit = null, $period = null)
    {
        // Get default limits if not provided
        if ($limit === null || $period === null) {
            $defaults = $this->get_default_limits($action);
            $limit = $limit ?? $defaults['limit'];
            $period = $period ?? $defaults['period'];
        }

        $transient_key = $this->get_transient_key($user_id, $action);

        // When a persistent object cache is available, use its atomic
        // add()/incr() primitives so concurrent requests cannot race past the
        // limit (the previous get_transient() + set_transient() pattern was a
        // non-atomic read-modify-write and could be bypassed under load).
        if (wp_using_ext_object_cache()) {
            $cache_group = 'ruxoseo_ratelimit';

            // wp_cache_add() only succeeds if the key does not already exist,
            // so exactly one concurrent request seeds the counter at 1.
            if (wp_cache_add($transient_key, 1, $cache_group, $period)) {
                return true;
            }

            // Key already exists — atomically increment and compare.
            $count = wp_cache_incr($transient_key, 1, $cache_group);

            // If incr() failed for any reason, fall back to a conservative read.
            if (false === $count) {
                $count = (int) wp_cache_get($transient_key, $cache_group);
            }

            return $count <= $limit;
        }

        // Fallback (no persistent object cache): transient-based counter.
        // This path is not strictly atomic, but on a single-server setup
        // without an external object cache the race window is negligible.
        $count = get_transient($transient_key);

        if ($count === false) {
            // First request in this period.
            set_transient($transient_key, 1, $period);
            return true;
        }

        if ($count >= $limit) {
            // Limit exceeded.
            return false;
        }

        // Increment counter.
        set_transient($transient_key, $count + 1, $period);
        return true;
    }

    /**
     * Get remaining requests for user
     *
     * @param int $user_id User ID
     * @param string $action Action name
     * @return array ['remaining' => int, 'limit' => int, 'reset_in' => int]
     */
    public function get_status($user_id, $action)
    {
        $defaults = $this->get_default_limits($action);
        $transient_key = $this->get_transient_key($user_id, $action);
        $count = get_transient($transient_key);

        if ($count === false) {
            return [
                'remaining' => $defaults['limit'],
                'limit' => $defaults['limit'],
                'reset_in' => 0,
            ];
        }

        // Get time until reset (approximate)
        $timeout = get_option('_transient_timeout_' . $transient_key);
        $reset_in = $timeout ? max(0, $timeout - time()) : 0;

        return [
            'remaining' => max(0, $defaults['limit'] - $count),
            'limit' => $defaults['limit'],
            'reset_in' => $reset_in,
        ];
    }

    /**
     * Reset rate limit for user
     *
     * @param int $user_id User ID
     * @param string $action Action name
     * @return void
     */
    public function reset($user_id, $action)
    {
        $transient_key = $this->get_transient_key($user_id, $action);
        delete_transient($transient_key);
    }

    /**
     * Get transient key for user and action
     *
     * @param int $user_id User ID
     * @param string $action Action name
     * @return string Transient key
     */
    private function get_transient_key($user_id, $action)
    {
        return 'ruxoseo_ratelimit_' . $user_id . '_' . $action;
    }

    /**
     * Get default limits for action
     *
     * @param string $action Action name
     * @return array ['limit' => int, 'period' => int]
     */
    private function get_default_limits($action)
    {
        if (isset(self::LIMITS[$action])) {
            return self::LIMITS[$action];
        }

        // Default fallback
        return [
            'limit' => 50,
            'period' => 3600,
        ];
    }

    /**
     * Check if user is rate limited
     *
     * @param int $user_id User ID
     * @param string $action Action name
     * @return bool True if rate limited
     */
    public function is_limited($user_id, $action)
    {
        return !$this->check($user_id, $action);
    }

    /**
     * Get error message for rate limit
     *
     * @param int $user_id User ID
     * @param string $action Action name
     * @return string Error message
     */
    public function get_error_message($user_id, $action)
    {
        $status = $this->get_status($user_id, $action);
        $minutes = ceil($status['reset_in'] / 60);

        return sprintf(
            'Limită atinsă. Ai folosit %d/%d cereri. Încearcă din nou în %d minute.',
            $status['limit'] - $status['remaining'],
            $status['limit'],
            $minutes
        );
    }
    /**
     * Backward compatibility wrapper for check_limit
     *
     * @param string $action Action name
     * @param int|null $limit Custom limit
     * @param int|null $period Custom period
     * @return bool True if allowed
     */
    public function check_limit($action, $limit = null, $period = null)
    {
        return $this->check(get_current_user_id(), $action, $limit, $period);
    }
}
