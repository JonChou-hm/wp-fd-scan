<?php
/**
 * Rate limiter utility class for Upkyk AssistantAI
 *
 * @link       https://upkyk.com
 * @since      1.0.0
 *
 * @package    Upkyk_Assistant_AI
 * @subpackage Upkyk_Assistant_AI/includes
 */

class Upkyk_Rate_Limiter {
    /**
     * Transient prefix for rate limiting
     */
    const TRANSIENT_PREFIX = 'upkyk_rate_limit_';

    /**
     * Default rate limit settings
     */
    private static $default_limits = array(
        'add_phrase' => array(
            'max_requests' => 30,    // Maximum requests
            'time_window' => 300,    // Time window in seconds (5 minutes)
        ),
        'add_keyword' => array(
            'max_requests' => 30,    // Maximum requests
            'time_window' => 300,    // Time window in seconds (5 minutes)
        ),
        'delete_phrase' => array(
            'max_requests' => 30,    // Maximum requests
            'time_window' => 300,    // Time window in seconds (5 minutes)
        ),
        'delete_keyword' => array(
            'max_requests' => 30,    // Maximum requests
            'time_window' => 300,    // Time window in seconds (5 minutes)
        ),
        'chat_request' => array(
            'max_requests' => 60,    // Maximum requests per 5 minutes
            'time_window' => 300,    // Time window in seconds (5 minutes)
        ),
    );

    /**
     * Check if the request should be rate limited
     *
     * @param string $action The action being performed
     * @param string $identifier Unique identifier (e.g., user ID or IP)
     * @return bool|WP_Error True if allowed, WP_Error if rate limited
     */
    public static function check_rate_limit($action, $identifier = '') {
        if (empty($identifier)) {
            $identifier = self::get_request_identifier();
        }

        // Skip rate limiting for admin users
        if (current_user_can('manage_options')) {
            return true;
        }

        $limits = self::get_rate_limits($action);
        if (!$limits) {
            return true; // No rate limiting for this action
        }

        $transient_key = self::TRANSIENT_PREFIX . $action . '_' . md5($identifier);
        $current_value = get_transient($transient_key);

        if (false === $current_value) {
            // First request in the time window
            $current_value = array(
                'count' => 1,
                'first_request' => time(),
            );
            set_transient($transient_key, $current_value, $limits['time_window']);
            return true;
        }

        // Check if we're still within the time window
        $time_passed = time() - $current_value['first_request'];
        if ($time_passed >= $limits['time_window']) {
            // Time window has passed, reset counter
            $current_value = array(
                'count' => 1,
                'first_request' => time(),
            );
            set_transient($transient_key, $current_value, $limits['time_window']);
            return true;
        }

        // Increment request count
        $current_value['count']++;
        
        // Check if we've exceeded the limit
        if ($current_value['count'] > $limits['max_requests']) {
            $retry_after = $limits['time_window'] - $time_passed;
            
            Upkyk_Logger::warning('Rate limit exceeded', array(
                'action' => $action,
                'identifier' => $identifier,
                'count' => $current_value['count'],
                'retry_after' => $retry_after
            ));

            return new WP_Error(
                'rate_limit_exceeded',
                sprintf(
                    'Rate limit exceeded. Please try again in %d seconds.',
                    $retry_after
                ),
                array('retry_after' => $retry_after)
            );
        }

        // Update the transient with new count
        set_transient($transient_key, $current_value, $limits['time_window']);
        return true;
    }

    /**
     * Get rate limit settings for an action
     *
     * @param string $action The action to get limits for
     * @return array|false Rate limit settings or false if not found
     */
    private static function get_rate_limits($action) {
        // Allow filtering of rate limits
        $limits = apply_filters('upkyk_rate_limits', self::$default_limits);
        
        return isset($limits[$action]) ? $limits[$action] : false;
    }

    /**
     * Get a unique identifier for the current request
     *
     * @return string
     */
    private static function get_request_identifier() {
        $identifier = '';
        
        // Use user ID if logged in
        if (is_user_logged_in()) {
            $identifier .= get_current_user_id();
        }
        
        // Add IP address
        $identifier .= self::get_client_ip();
        
        return $identifier;
    }

    /**
     * Get client IP address
     *
     * @return string
     */
    private static function get_client_ip() {
        $ip_headers = array(
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        );

        foreach ($ip_headers as $header) {
            if (!empty($_SERVER[$header])) {
                // Make sure to sanitize and validate the header value
                $server_value = sanitize_text_field(wp_unslash($_SERVER[$header]));
                $ip_array = explode(',', $server_value);
                $ip = trim($ip_array[0]);
                
                // Validate IP address format
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
    }
} 