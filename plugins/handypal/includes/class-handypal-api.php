<?php
/**
 * HandyPal API Communication
 *
 * @package HandyPal_Accessibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * API communication class
 */
class HandyPal_API {

    /**
     * Cache duration in seconds (5 minutes)
     */
    const CACHE_DURATION = 300;

    /**
     * Fallback cache duration in seconds (24 hours)
     */
    const FALLBACK_CACHE_DURATION = 86400;

    /**
     * API request timeout in seconds
     */
    const REQUEST_TIMEOUT = 15;

    /**
     * Rate limit - minimum seconds between API calls
     */
    const RATE_LIMIT = 60;

    /**
     * Validate a token (account token or website API key)
     *
     * @param string $token The token to validate.
     * @return array Validation result.
     */
    public static function validate_token($token) {
        if (empty($token)) {
            return array(
                'valid' => false,
                'error' => 'missing_token',
                'message' => __('Token is required.', 'handypal'),
            );
        }

        // A replacement token must never inherit another account's connection.
        $token_hash = hash('sha256', $token);
        if (get_transient('handypal_validation_token_hash') !== $token_hash) {
            self::clear_cache();
        }

        // Check rate limit
        $last_call = get_transient('handypal_rate_limit');
        if ($last_call && (time() - $last_call) < self::RATE_LIMIT) {
            // Return cached result if available
            $cached = self::get_cached_validation();
            if ($cached) {
                $cached['cached'] = true;
                return $cached;
            }
        }

        // Set rate limit
        set_transient('handypal_rate_limit', time(), self::RATE_LIMIT);

        // Get site info
        $site_url = get_site_url();
        $site_name = get_bloginfo('name');

        // Make API request
        $response = self::make_request('/api/wordpress/validate', array(
            'token' => $token,
            'siteUrl' => $site_url,
            'siteName' => $site_name,
            'autoRegister' => true,
        ));

        if (is_wp_error($response)) {
            // API unreachable - try fallback cache
            $cached = self::get_fallback_cache($token_hash);
            if ($cached) {
                return array_merge($cached, array(
                    'cached' => true,
                    'cache_reason' => 'api_unreachable',
                    'warning' => __('Unable to connect to HandyPal. Using cached settings.', 'handypal'),
                ));
            }

            return array(
                'valid' => false,
                'error' => 'api_unreachable',
                'message' => __('Unable to connect to HandyPal. Please check your internet connection and try again.', 'handypal'),
            );
        }

        $result = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($result)) {
            return array(
                'valid' => false,
                'error' => 'invalid_response',
                'message' => __('Invalid response from HandyPal server.', 'handypal'),
            );
        }

        // Cache successful validation
        if (isset($result['valid']) && $result['valid']) {
            self::set_cache($result);
            set_transient('handypal_validation_token_hash', $token_hash, self::CACHE_DURATION);
            self::set_fallback_cache($result, $token_hash);
        } else {
            self::clear_cache();
            delete_option('handypal_fallback_cache');
        }

        return $result;
    }

    /**
     * Get widget configuration
     *
     * @param string $api_key Website API key.
     * @return array|null Widget config or null on error.
     */
    public static function get_widget_config($api_key) {
        if (empty($api_key)) {
            return null;
        }

        // Check cache first
        $cached = get_transient('handypal_widget_config');
        if ($cached !== false) {
            return $cached;
        }

        // Make API request
        $response = self::make_request('/api/widget/' . $api_key, null, 'GET');

        if (is_wp_error($response)) {
            return null;
        }

        $result = json_decode(wp_remote_retrieve_body($response), true);

        if (is_array($result) && isset($result['success']) && $result['success']) {
            // Cache for 5 minutes
            set_transient('handypal_widget_config', $result, self::CACHE_DURATION);
            return $result;
        }

        return null;
    }

    /**
     * Load or save the connected site's shared widget settings.
     * Account tokens remain server-side; public widget keys are read-only.
     *
     * @param array $changes Explicit appearance/remediation changes, empty for read.
     * @return array|WP_Error Current settings or a failed request.
     */
    public static function widget_settings($changes = array()) {
        $settings = get_option('handypal_settings', array());
        $token = isset($settings['token']) ? $settings['token'] : '';
        if (strpos($token, 'act_') !== 0 || empty($settings['website_id'])) {
            return new WP_Error('account_required', __('Connect with your private account token to customize this site.', 'handypal'));
        }
        if (!self::visibility_is_synced($settings) && self::legacy_visibility($settings) && empty($changes['adoptVisibility']) && (isset($changes['customization']['showWidget']) || isset($changes['customization']['pageRules']))) {
            return new WP_Error('visibility_migration_required', __('Import WordPress visibility or choose HandyPal visibility before changing shared visibility rules.', 'handypal'));
        }
        $body = array('websiteId' => $settings['website_id'], 'siteUrl' => get_site_url());
        foreach (array('customization', 'remediation') as $section) {
            if (isset($changes[$section])) { $body[$section] = (object) $changes[$section]; }
        }
        $response = self::make_request('/api/wordpress/settings', $body, 'POST', array('Authorization' => 'Bearer ' . $token));
        if (is_wp_error($response)) {
            return new WP_Error('settings_unreachable', __('Unable to reach HandyPal. Your changes were not saved. Please try again.', 'handypal'));
        }
        $result = json_decode(wp_remote_retrieve_body($response), true);
        if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($result) || empty($result['success'])) {
            return new WP_Error('settings_failed', isset($result['error']) && is_string($result['error']) ? $result['error'] : __('Unable to load or save settings.', 'handypal'));
        }
        if (!empty($changes)) { delete_transient('handypal_widget_config'); }
        if (empty($settings['visibility_synced']) || $settings['visibility_synced'] !== $settings['website_id']) {
            $legacy = self::legacy_visibility($settings);
            if (empty($legacy) || !empty($changes['adoptVisibility'])) {
                $settings['visibility_synced'] = $settings['website_id'];
                update_option('handypal_settings', $settings);
            } else {
                $result['legacyVisibility'] = $legacy;
            }
        }
        return $result;
    }

    /** Preserve pre-sync local visibility until the administrator chooses a migration. */
    private static function legacy_visibility($settings) {
        $ids = isset($settings['excluded_pages']) ? array_filter(array_map('absint', explode(',', $settings['excluded_pages']))) : array();
        $include = isset($settings['page_filter_mode']) && $settings['page_filter_mode'] === 'include';
        $disabled = isset($settings['enabled']) && !$settings['enabled'];
        if (!$disabled && !$include && empty($ids)) { return null; }
        $rules = array();
        $unsupported = false;
        foreach ($ids as $id) {
            $url = get_permalink($id);
            if (!$url || wp_parse_url($url, PHP_URL_QUERY)) { $unsupported = true; continue; }
            $path = wp_parse_url($url, PHP_URL_PATH);
            $rules[] = array('id'=>'wp_page_' . $id, 'pattern'=>$path ? $path : '/', 'enabled'=>true, 'createdAt'=>gmdate('c'));
        }
        return array('showWidget'=>!$disabled && !($include && empty($ids)), 'pageRules'=>array('mode'=>$include ? 'show_only_on' : 'show_all_except', 'rules'=>$rules), 'unsupported'=>$unsupported);
    }

    /** Is shared HandyPal visibility authoritative for this connected site? */
    public static function visibility_is_synced($settings) {
        return !empty($settings['website_id']) && isset($settings['visibility_synced']) && $settings['visibility_synced'] === $settings['website_id'];
    }

    /**
     * Make an API request
     *
     * @param string      $endpoint API endpoint.
     * @param array|null  $body     Request body for POST requests.
     * @param string      $method   HTTP method (GET or POST).
     * @return array|WP_Error Response or error.
     */
    private static function make_request($endpoint, $body = null, $method = 'POST', $headers = array()) {
        $url = HANDYPAL_API_URL . $endpoint;

        $args = array(
            'timeout' => self::REQUEST_TIMEOUT,
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'User-Agent' => 'HandyPal-WordPress/' . HANDYPAL_VERSION,
            ),
        );

        $args['headers'] = array_merge($args['headers'], $headers);

        /**
         * SECURITY WARNING: SSL verification bypass for local development only.
         * This should NEVER be enabled in production environments.
         * Requires WP_DEBUG=true, HANDYPAL_DEV_MODE=true, AND local/development environment.
         * Do NOT define HANDYPAL_DEV_MODE in production wp-config.php.
         */
        if (defined('WP_DEBUG') && WP_DEBUG &&
            defined('HANDYPAL_DEV_MODE') && HANDYPAL_DEV_MODE &&
            function_exists('wp_get_environment_type') &&
            in_array(wp_get_environment_type(), array('local', 'development'), true)) {
            $args['sslverify'] = false;
        }

        if ($method === 'POST' && $body) {
            $args['body'] = wp_json_encode($body);
            $response = wp_remote_post($url, $args);
        } else {
            $response = wp_remote_get($url, $args);
        }

        return $response;
    }

    /**
     * Get cached validation result
     *
     * @return array|null Cached result or null.
     */
    private static function get_cached_validation() {
        return get_transient('handypal_validation_cache');
    }

    /**
     * Set validation cache
     *
     * @param array $result Validation result to cache.
     */
    private static function set_cache($result) {
        set_transient('handypal_validation_cache', $result, self::CACHE_DURATION);
    }

    /**
     * Get fallback cache (used when API is unreachable)
     *
     * @return array|null Cached result or null.
     */
    private static function get_fallback_cache($token_hash) {
        $cached = get_option('handypal_fallback_cache');
        if (!is_array($cached) || empty($cached['token_hash']) ||
            !hash_equals($cached['token_hash'], $token_hash) ||
            empty($cached['cached_at']) || $cached['cached_at'] < time() - self::FALLBACK_CACHE_DURATION) {
            return null;
        }
        return $cached;
    }

    /**
     * Set fallback cache
     *
     * @param array $result Validation result to cache.
     */
    private static function set_fallback_cache($result, $token_hash) {
        // Only cache if validation was successful
        if (isset($result['valid']) && $result['valid'] && isset($result['authorized']) && $result['authorized']) {
            update_option('handypal_fallback_cache', array_merge($result, array(
                'cached_at' => time(),
                'token_hash' => $token_hash,
            )));
        }
    }

    /**
     * Clear all caches
     */
    public static function clear_cache() {
        delete_transient('handypal_validation_cache');
        delete_transient('handypal_widget_config');
        delete_transient('handypal_rate_limit');
        delete_transient('handypal_validation_token_hash');
    }

    /**
     * Check if we should inject the widget based on cached state
     *
     * @return bool Whether widget should be injected.
     */
    public static function should_inject_widget() {
        $settings = get_option('handypal_settings', array());

        // Must be enabled
        if (!self::visibility_is_synced($settings) && empty($settings['enabled'])) {
            return false;
        }

        // Must have API key
        if (empty($settings['api_key'])) {
            return false;
        }

        // Check subscription status
        $sub_status = isset($settings['subscription_status']) ? $settings['subscription_status'] : '';
        if (!empty($sub_status) && !in_array($sub_status, array('ACTIVE', 'TRIALING'), true)) {
            return false;
        }

        // Check last validation (allow 24 hours without re-validation)
        $last_validation = isset($settings['last_validation']) ? $settings['last_validation'] : 0;
        $validation_status = isset($settings['validation_status']) ? $settings['validation_status'] : '';

        // If validation is invalid and recent, don't inject
        if ($validation_status === 'invalid' && $last_validation > (time() - self::FALLBACK_CACHE_DURATION)) {
            return false;
        }

        return true;
    }
}
