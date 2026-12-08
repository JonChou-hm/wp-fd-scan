<?php
/**
 * Product Sync Manager
 * Handles batch synchronization of products with Neuroon API
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-credential-revocation.php';

require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
require_once NEUROON_PLUGIN_DIR . 'includes/rate-limit-handler.php';
require_once NEUROON_PLUGIN_DIR . 'includes/drift/class-neuroon-drift-detector-facade.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-product-options.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-product-combinations.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-combination-index.php';
require_once NEUROON_PLUGIN_DIR . 'includes/sync/class-neuroon-families-reconciler.php';
require_once NEUROON_PLUGIN_DIR . 'includes/widget/class-neuroon-widget-source.php';

class Neuroon_Product_Sync_Manager {
    private static $lock_owner_run_alive = false;
    private static $shutdown_guard_registered = false;


    /**
     * Get safe API timeout that won't exceed PHP timeout
     *
     * H5: Prevents PHP dying before API response arrives
     *
     * @param int $default_timeout Default timeout to use
     * @return int Safe timeout value
     */
    private static function get_safe_timeout($default_timeout = null) {
        if ($default_timeout === null) {
            $default_timeout = Neuroon_Constants::API_TIMEOUT;
        }

        $php_timeout = (int) ini_get('max_execution_time');

        if ($php_timeout <= 0 || $php_timeout >= 300) {
            return $default_timeout;
        }

        // Leave 5s margin for cleanup and response handling
        $safe_timeout = max(10, min($default_timeout, $php_timeout - 5));

        return $safe_timeout;
    }

    /**
     * Convert HTML to plain text while preserving line breaks.
     *
     * @param string $html HTML content
     * @return string Plain text with line breaks
     */
    public static function html_to_plain_text($html) {
        if (empty($html)) {
            return '';
        }

        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $block_tags = array('</p>', '</div>', '</li>', '</tr>', '</h1>', '</h2>', '</h3>', '</h4>', '</h5>', '</h6>', '</blockquote>');
        $text = str_ireplace($block_tags, "\n", $text);

        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);

        $text = preg_replace('/<li[^>]*>/i', "\n• ", $text);

        $text = wp_strip_all_tags($text);

        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n\s+/', "\n", $text);
        $text = preg_replace('/\s+\n/', "\n", $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    const CIRCUIT_TRIP_AFTER_RUNS = 10;

    public static function record_last_send(array $stats, $source = 'automatic', $queued = 0) {
        if (!self::attempted_any_product($stats)) {
            return;
        }

        update_option('neuroon_last_sync_time', current_time('mysql', true));
        set_transient('neuroon_last_autosync_stats', array(
            'timestamp' => gmdate(self::UTC_DATETIME_FORMAT),
            'source' => $source === 'manual' ? 'manual' : 'automatic',
            'queued' => (int) $queued,
            'synced' => isset($stats['products_synced']) ? (int) $stats['products_synced'] : 0,
            'failed' => isset($stats['products_failed']) ? (int) $stats['products_failed'] : 0,
            'unconfirmed' => isset($stats['products_unconfirmed']) ? (int) $stats['products_unconfirmed'] : 0,
            'deferred' => isset($stats['products_deferred']) ? (int) $stats['products_deferred'] : 0,
            'probe' => !empty($stats['probe_mode']),
        ), DAY_IN_SECONDS);
    }

    private static function attempted_any_product(array $stats) {
        foreach (array('products_synced', 'products_failed', 'products_unconfirmed', 'products_deferred') as $key) {
            if (!empty($stats[$key])) {
                return true;
            }
        }

        return false;
    }

    public static function get_batch_size() {
        return (int) apply_filters('neuroon_batch_size', Neuroon_Constants::get_batch_size());
    }

    /**
     * Rate limit handler (for dependency injection in tests)
     * @var string|object
     */
    private static $rate_limit_handler = null;
    private static $syncFieldsCache = null;

    /**
     * Set rate limit handler (for dependency injection in tests)
     *
     * @param string|object $handler Handler class name or instance
     */
    public static function set_rate_limit_handler($handler) {
        self::$rate_limit_handler = $handler;
    }

    /**
     * Get rate limit handler
     *
     * @return string Handler class name
     */
    private static function get_rate_limit_handler() {
        if (self::$rate_limit_handler === null) {
            return 'Neuroon_Rate_Limit_Handler';
        }
        return self::$rate_limit_handler;
    }

    const SHOP_REJECTIONS_BEFORE_DISCONNECT = 3;

    const SHOP_REJECTION_MIN_SPAN_SECONDS = 900;

    const CONTEXT_SHOP_INFO = 'shop info';

    const PLUGIN_SHOPS_PATH = "/plugin/shops/";

    const CONTEXT_PRODUCT_SYNC = 'product sync';

    const UTC_DATETIME_FORMAT = 'Y-m-d H:i:s';

    const GEM_ACTIVE = 'active';

    const GEM_INACTIVE = 'inactive';

    const GEM_UNKNOWN = 'unknown';

    const GEM_LAST_STATE_OPTION = 'neuroon_gem_last_state';

    const GEM_MISSING_ERROR_CODE = 'subscriptionNotFound';

    const ACTIVITY_LOGGER_FILE = 'includes/class-neuroon-activity-logger.php';
    const AUTO_SYNC_MANAGER_FILE = 'includes/class-neuroon-auto-sync-manager.php';

    const GEM_UNREACHABLE_TRANSIENT = 'neuroon_gem_lookup_failed';

    const GEM_UNREACHABLE_SECONDS = 60;

    const MAX_CATEGORIES_PER_PRODUCT = 20;

    const MAX_TAGS_PER_PRODUCT = 20;

    const PENDING_PASS_ARG = 'pending_pass';

    public static function gem_state() {
        $usable_cache = get_option('neuroon_verified', false) ? self::cached_shop_info(neuroon_get_api_key()) : null;

        if (null === $usable_cache && get_transient(self::GEM_UNREACHABLE_TRANSIENT)) {
            return self::GEM_UNKNOWN;
        }

        return self::gem_state_of(self::get_shop_info());
    }

    public static function observe_gem_state() {
        $state = self::gem_state();
        self::remember_gem_state($state);

        return $state;
    }

    public static function gem_state_of($shop_info) {
        $flag = is_array($shop_info) && array_key_exists('subscriptionActive', $shop_info) ? $shop_info['subscriptionActive'] : null;

        if (true === $flag) {
            return self::GEM_ACTIVE;
        }

        if (false === $flag) {
            return self::GEM_INACTIVE;
        }

        return self::GEM_UNKNOWN;
    }

    public static function store_lacks_gem() {
        return self::GEM_INACTIVE === self::gem_state();
    }

    public static function gem_plan_name() {
        $shop_info = self::get_shop_info();

        if (!is_array($shop_info)) {
            return '';
        }

        return (string) ($shop_info['subscriptionPlanDisplayName'] ?? $shop_info['subscriptionPlan'] ?? '');
    }

    public static function remember_gem_state($state) {
        if (self::GEM_UNKNOWN === $state) {
            return;
        }

        $previous = (string) get_option(self::GEM_LAST_STATE_OPTION, '');

        if ($state !== $previous) {
            update_option(self::GEM_LAST_STATE_OPTION, $state, false);
        }

        if (self::GEM_ACTIVE === $state && self::GEM_INACTIVE === $previous) {
            if (!class_exists('Neuroon_Auto_Sync_Manager')) {
                require_once NEUROON_PLUGIN_DIR . self::AUTO_SYNC_MANAGER_FILE;
            }
            Neuroon_Auto_Sync_Manager::schedule_orphan_detection();
            self::schedule_pending_pass();
        }
    }

    public static function schedule_pending_pass() {
        if (!class_exists('Neuroon_Cron_Manager')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-cron-manager.php';
        }

        $hook = Neuroon_Cron_Manager::AUTO_SYNC_HOOK;
        $args = array(self::PENDING_PASS_ARG);

        if (function_exists('as_schedule_single_action')) {
            if (!as_next_scheduled_action($hook, $args)) {
                as_schedule_single_action(time(), $hook, $args, 'neuroon-search');
            }
            return;
        }

        if (!wp_next_scheduled($hook, $args)) {
            wp_schedule_single_event(time(), $hook, $args);
        }
    }

    private static function is_gem_missing_answer($decoded) {
        return is_array($decoded) && isset($decoded['errorCode']) && self::GEM_MISSING_ERROR_CODE === $decoded['errorCode'];
    }

    public static function get_disconnected_shop_id() {
        return (string) get_option('neuroon_disconnected_shop_id', '');
    }

    private static function api_confirms_shop_rejection($status_code, $body) {
        if (!in_array($status_code, array(401, 403, 404), true) || !is_string($body) || trim($body) === '') {
            return false;
        }

        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded) || (404 === $status_code && self::is_gem_missing_answer($decoded))) {
            return false;
        }

        return self::carries_rejection_message($decoded);
    }

    private static function carries_rejection_message($decoded) {
        foreach (array('message', 'error', 'errorCode', 'code', 'detail') as $field) {
            if (isset($decoded[$field]) && is_scalar($decoded[$field]) && trim((string) $decoded[$field]) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function record_shop_rejection() {
        $stored = get_option('neuroon_shop_auth_failures', array());
        $count = (is_array($stored) && isset($stored['count'])) ? (int) $stored['count'] : 0;
        $first_seen = (is_array($stored) && isset($stored['first_seen'])) ? (int) $stored['first_seen'] : 0;

        $count++;

        if ($count === 1 || $first_seen <= 0 || $first_seen > time()) {
            $first_seen = time();
        }

        update_option('neuroon_shop_auth_failures', array('count' => $count, 'first_seen' => $first_seen), false);

        return $count >= self::SHOP_REJECTIONS_BEFORE_DISCONNECT
            && (time() - $first_seen) >= self::SHOP_REJECTION_MIN_SPAN_SECONDS;
    }

    private static function forget_shop_rejections() {
        if (get_option('neuroon_shop_auth_failures', false) !== false) {
            delete_option('neuroon_shop_auth_failures');
        }
    }

    private static function disconnect_shop($api_key, $status_code, $context) {
        self::clear_connection_state($api_key);

        neuroon_log(sprintf(
            'Neuroon: the API rejected this shop %d times over at least %d seconds during %s (HTTP %d). Auto-unverified; shop id kept in neuroon_disconnected_shop_id.',
            self::SHOP_REJECTIONS_BEFORE_DISCONNECT,
            self::SHOP_REJECTION_MIN_SPAN_SECONDS,
            $context,
            $status_code
        ));
    }

    private static function clear_connection_state($api_key) {
        $shop_id = get_option('neuroon_shop_id', '');

        if (!empty($shop_id)) {
            update_option('neuroon_disconnected_shop_id', $shop_id, false);
            update_option('neuroon_disconnected_at', gmdate(self::UTC_DATETIME_FORMAT), false);
        }

        update_option('neuroon_verified', false);
        delete_option('neuroon_shop_id');
        delete_option('neuroon_verification_code');
        delete_option('neuroon_shop_auth_failures');
        delete_transient('neuroon_shop_info_' . md5($api_key));
    }

    /**
     * Get shop info from backend (quotas, subscription, etc.)
     *
     * @param bool $force_refresh Force refresh from API, bypass cache
     * @return array|WP_Error Shop info array or WP_Error on failure
     */
    public static function get_shop_info($force_refresh = false) {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');
        $verified = get_option('neuroon_verified', false);

        if (empty($api_key) || empty($shop_id) || !$verified) {
            return new WP_Error('not_verified', __('Shop not verified. Please verify your domain first.', 'neuroon-search'));
        }

        $cached = $force_refresh ? null : self::cached_shop_info($api_key);

        if (null !== $cached) {
            return $cached;
        }

        return self::fetch_shop_info($api_key, $shop_id);
    }

    private static function cached_shop_info($api_key) {
        $cache_key = 'neuroon_shop_info_' . md5($api_key);
        $cached = get_transient($cache_key);

        if (false === $cached) {
            return null;
        }

        if (is_array($cached) && isset($cached['id'])) {
            return $cached;
        }

        delete_transient($cache_key);
        neuroon_log('Neuroon: Invalid shop info cache structure, refreshing');

        return null;
    }

    private static function fetch_shop_info($api_key, $shop_id) {
        $handler = self::get_rate_limit_handler();
        $response = $handler::request(
            neuroon_get_api_url() . self::PLUGIN_SHOPS_PATH . rawurlencode($shop_id) . '/info',
            array(
                'method' => 'GET',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Content-Type' => 'application/json',
                    'Origin' => get_site_url()  // Origin validation
                ),
                'timeout' => 15
            ),
            'shop-info'
        );

        if (is_wp_error($response)) {
            return self::keep_shop_info_failure($response);
        }

        $shop_info = self::shop_info_from_response($response, $api_key);

        if (is_wp_error($shop_info)) {
            return self::keep_shop_info_failure($shop_info);
        }

        return $shop_info;
    }

    private static function keep_shop_info_failure($error) {
        set_transient(self::GEM_UNREACHABLE_TRANSIENT, 1, self::GEM_UNREACHABLE_SECONDS);

        return $error;
    }

    private static function shop_info_from_response($response, $api_key) {
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = self::decode_shop_info($body);

        if (200 !== $status_code) {
            return self::shop_info_rejection($status_code, $body, $api_key, $data);
        }

        self::forget_shop_rejections();

        return self::store_shop_info($data, $api_key);
    }

    private static function decode_shop_info($body) {
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            neuroon_log('Neuroon: JSON decode error in get_shop_info - ' . json_last_error_msg());

            return array();
        }

        return is_array($data) ? $data : array();
    }

    private static function store_shop_info($data, $api_key) {
        if (empty($data)) {
            return new WP_Error(
                'shop_info_empty_response',
                __('Neuroon returned no shop information. Try refreshing in a moment.', 'neuroon-search')
            );
        }

        if (!isset($data['id'])) {
            neuroon_log('Neuroon: API returned 200 but response body is empty or missing id field.');

            return new WP_Error('invalid_response', __('Invalid shop info response from API.', 'neuroon-search'));
        }

        $cache_key = 'neuroon_shop_info_' . md5($api_key);
        delete_transient(self::GEM_UNREACHABLE_TRANSIENT);
        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);

        return $data;
    }

    private static function shop_info_rejection($status_code, $body, $api_key, $data) {
        if (Neuroon_Credential_Revocation::is_revocation($status_code, $body)) {
            return self::revoked_key_error($api_key, $status_code, self::CONTEXT_SHOP_INFO);
        }

        if (self::api_confirms_shop_rejection($status_code, $body)) {
            if (self::record_shop_rejection()) {
                self::disconnect_shop($api_key, $status_code, self::CONTEXT_SHOP_INFO);

                return new WP_Error(
                    'shop_not_found',
                    __('Your shop no longer exists or the API Key is invalid. Please verify your domain again.', 'neuroon-search'),
                    array('status' => $status_code, 'auto_unverified' => true)
                );
            }

            neuroon_log(sprintf(
                'Neuroon: shop info rejected by the API (HTTP %d). Not enough confirmed evidence yet to disconnect the shop.',
                $status_code
            ));
        } elseif (404 === $status_code && self::is_gem_missing_answer($data)) {
            neuroon_log('Neuroon: HTTP 404 on shop info: this shop has no search subscription (subscriptionNotFound). It is not a transport failure; the shop stays connected.');
        } elseif (in_array($status_code, array(404, 401, 403), true)) {
            neuroon_log(sprintf(
                'Neuroon: HTTP %d on shop info with a body the Neuroon API did not produce (%s). Treated as a transport failure, the shop stays connected.',
                $status_code,
                substr(trim((string) $body), 0, 120)
            ));
        }

        self::log_api_message_for_support_only(self::CONTEXT_SHOP_INFO, $status_code, $data);

        return new WP_Error(
            'api_error',
            __('Could not retrieve your shop settings. Check your connection and try refreshing the page.', 'neuroon-search'),
            array('status' => $status_code, 'auto_unverified' => false, 'data' => $data)
        );
    }

    private static function revoked_key_error($api_key, $status_code, $context) {
        Neuroon_Credential_Revocation::mark();
        self::clear_connection_state($api_key);

        neuroon_log(sprintf(
            'Neuroon: the key of this shop is no longer valid (revoked or expired) (HTTP %d, %s). Auto-unverified; shop id kept in neuroon_disconnected_shop_id.',
            $status_code,
            $context
        ));

        return new WP_Error(
            'credential_revoked',
            __('The key of this store is no longer valid (revoked or expired). Reconnect the store to keep it synchronised.', 'neuroon-search'),
            array('status' => $status_code, 'auto_unverified' => true)
        );
    }

    public static function get_analytics($days = 30, $force_refresh = false) {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');
        $verified = get_option('neuroon_verified', false);

        if (empty($api_key) || empty($shop_id) || !$verified) {
            return new WP_Error('not_verified', __('Shop not verified. Please verify your domain first.', 'neuroon-search'));
        }

        $allowed_days = array(7, 30, 90);
        $days = in_array((int) $days, $allowed_days, true) ? (int) $days : 30;

        $cache_key = 'neuroon_analytics_' . md5($api_key . '_' . $days);
        if (!$force_refresh) {
            $cached = get_transient($cache_key);
            if ($cached !== false && is_array($cached) && isset($cached['totals'])) {
                return $cached;
            }
        }

        $handler = self::get_rate_limit_handler();
        $response = $handler::request(
            neuroon_get_api_url() . self::PLUGIN_SHOPS_PATH . rawurlencode($shop_id) . '/analytics?days=' . $days,
            array(
                'method'  => 'GET',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Content-Type'   => 'application/json',
                    'Origin'         => get_site_url(),
                ),
                'timeout' => Neuroon_Constants::API_TIMEOUT_SHORT,
            ),
            'shop-analytics'
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data) || !isset($data['totals'])) {
            return new WP_Error('invalid_response', __('Invalid analytics response from API.', 'neuroon-search'));
        }

        if ($status_code !== 200) {
            $error_message = isset($data['message']) ? sanitize_text_field($data['message']) : __('Could not retrieve analytics.', 'neuroon-search');
            return new WP_Error('api_error', $error_message);
        }

        set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        return $data;
    }

    /**
     * Sync batch of products to Neuroon API
     */
    public static function sync_batch($product_ids, $sync_type = 'INCREMENTAL', &$sent_ids = null) {
        $sent_ids = array();

        $context = self::batch_context();

        if (is_wp_error($context)) {
            return $context;
        }

        self::prime_batch_caches($product_ids);

        Neuroon_Product_Combinations::begin_batch();

        try {
            $products = self::collect_batch_products($product_ids, $sent_ids);
        } finally {
            Neuroon_Product_Combinations::end_batch();
        }

        if (empty($products)) {
            return new WP_Error('no_products', __('No valid products to sync.', 'neuroon-search'));
        }

        $response = self::post_products_batch($products, $product_ids, $sync_type, $context);

        return is_wp_error($response) ? $response : self::batch_response_data($response, $context['api_key']);
    }

    private static function batch_context() {
        if (!function_exists('wc_get_product')) {
            return new WP_Error('wc_not_active', __('WooCommerce is not active.', 'neuroon-search'));
        }

        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');
        $verified = get_option('neuroon_verified', false);

        if (empty($api_key) || empty($shop_id) || !$verified) {
            return new WP_Error('not_verified', __('Shop not verified.', 'neuroon-search'));
        }

        return array('api_key' => $api_key, 'shop_id' => $shop_id);
    }

    private static function prime_batch_caches($product_ids) {
        if (empty($product_ids)) {
            return;
        }

        _prime_post_caches($product_ids, true, true);

        $parent_ids = array();
        foreach ($product_ids as $pid) {
            $parent = wp_get_post_parent_id($pid);
            if ($parent) {
                $parent_ids[] = $parent;
            }
        }

        if (!empty($parent_ids)) {
            _prime_post_caches(array_unique($parent_ids), true, true);
        }
    }

    private static function collect_batch_products($product_ids, &$sent_ids) {
        $products = array();

        foreach ($product_ids as $product_id) {
            foreach (self::get_product_payloads($product_id) as $product_payload) {
                $products[] = $product_payload;
                $sent_ids[] = (string) $product_id;
            }
        }

        return $products;
    }

    private static function post_products_batch($products, $product_ids, $sync_type, $context) {
        $idempotency_key = hash('sha256', $context['shop_id'] . ':' . implode(',', $product_ids) . ':' . $sync_type);

        $handler = self::get_rate_limit_handler();

        return $handler::request_with_retry(
            neuroon_get_api_url() . self::PLUGIN_SHOPS_PATH . rawurlencode($context['shop_id']) . '/products/sync',
            array(
                'method' => 'POST',
                'headers' => array(
                    'X-Shop-API-Key' => $context['api_key'],
                    'Content-Type' => 'application/json',
                    'Origin' => get_site_url(),
                    'X-Idempotency-Key' => $idempotency_key
                ),
                'body' => wp_json_encode(array(
                    'products' => $products,
                    'syncType' => $sync_type
                )),
                'timeout' => self::get_safe_timeout()
            ),
            'sync'
        );
    }

    private static function batch_response_data($response, $api_key) {
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $decoded = self::decode_batch_body($body, $status_code);

        if (200 !== $status_code) {
            return self::batch_rejection($status_code, $body, $api_key, $decoded['data']);
        }

        self::forget_shop_rejections();

        if ($decoded['failed']) {
            return new WP_Error(
                'invalid_json',
                __('Neuroon API returned an unexpected response (could not parse JSON). Please try again.', 'neuroon-search')
            );
        }

        return $decoded['data'];
    }

    private static function decode_batch_body($body, $status_code) {
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            neuroon_log(sprintf(
                'Neuroon: JSON decode error in sync_batch - %s (status=%d, body preview: %s)',
                json_last_error_msg(),
                $status_code,
                substr($body, 0, 200)
            ));

            return array('data' => array(), 'failed' => true);
        }

        if (!is_array($data)) {
            return array('data' => array(), 'failed' => true);
        }

        return array('data' => $data, 'failed' => false);
    }

    private static function batch_rejection($status_code, $body, $api_key, $data) {
        if (Neuroon_Credential_Revocation::is_revocation($status_code, $body)) {
            return self::revoked_key_error($api_key, $status_code, self::CONTEXT_PRODUCT_SYNC);
        }

        if (self::api_confirms_shop_rejection($status_code, $body)) {
            if (self::record_shop_rejection()) {
                self::disconnect_shop($api_key, $status_code, self::CONTEXT_PRODUCT_SYNC);

                $error_message = __('Your shop no longer exists or the API Key is invalid. The plugin has been disconnected. Please verify your domain again.', 'neuroon-search');
                return new WP_Error('shop_not_found', $error_message, array('status' => $status_code, 'auto_unverified' => true));
            }

            neuroon_log(sprintf(
                'Neuroon: product sync rejected by the API (HTTP %d). Not enough confirmed evidence yet to disconnect the shop.',
                $status_code
            ));
        } elseif (404 === $status_code && self::is_gem_missing_answer($data)) {
            neuroon_log('Neuroon: HTTP 404 on product sync: this shop has no search subscription (subscriptionNotFound). It is not a transport failure; the shop stays connected.');
        } elseif (in_array($status_code, array(404, 401, 403), true)) {
            neuroon_log(sprintf(
                'Neuroon: HTTP %d on product sync with a body the Neuroon API did not produce (%s). Treated as a transport failure, the shop stays connected.',
                $status_code,
                substr(trim((string) $body), 0, 120)
            ));
        }

        self::log_api_message_for_support_only(self::CONTEXT_PRODUCT_SYNC, $status_code, $data);

        return self::sync_error($status_code, $data);
    }

    private static function sync_error($status_code, $data) {
        $api_message = (is_array($data) && isset($data['message']) && is_scalar($data['message']))
            ? sanitize_text_field((string) $data['message'])
            : '';
        $error_message = __('Could not send products to Neuroon. Please try again.', 'neuroon-search');
        $error_code = 'sync_error';

        if ($status_code === 400 && stripos($api_message, 'limit exceeded') !== false) {
            $error_code = 'plan_full';
            $error_message = __('Your Neuroon plan has no room left for these products. Free up space or upgrade the plan; they stay queued meanwhile.', 'neuroon-search');
        }

        return new WP_Error($error_code, $error_message, array('status' => $status_code, 'data' => $data));
    }

    /**
     * Get sync fields configuration
     *
     * @return array Sync field settings with defaults
     */
    public static function get_sync_fields_config() {
        if (self::$syncFieldsCache !== null) {
            return self::$syncFieldsCache;
        }

        $defaults = array(
            'name'           => true,
            'price'          => true,
            'stock'          => true,
            'image'          => true,
            'url'            => true,
            'category'       => true,
            'rating'         => true,
            'review_count'   => true,
            'tags'           => true,
            'salePrice'      => true,
        );

        $saved = get_option('neuroon_sync_fields', array());
        $saved = is_array($saved) ? $saved : array();

        self::$syncFieldsCache = array_merge($defaults, $saved);
        return self::$syncFieldsCache;
    }

    /**
     * Return the sync status of a parent product as stored locally.
     * Returns null when the parent is unknown to the plugin (no row in
     * neuroon_product_sync). Used by the Bug #3 guard in get_product_data
     * to avoid emitting a parentExternalId for a parent the API doesn't
     * yet know about.
     *
     * Public so it can be exercised by unit tests without reflection.
     *
     * @param int $parent_id WC parent product ID.
     * @return string|null One of 'PENDING'|'SYNCING'|'SYNCED'|'ERROR'|
     *                     'PENDING_DELETE'|'NOT_SYNCED', or null when
     *                     no local row exists.
     */
    public static function get_parent_sync_status($parent_id) {
        if (!$parent_id) {
            return null;
        }
        $row = Neuroon_Product_Sync_DB::get_product_status((int) $parent_id);
        if (!$row) {
            return null;
        }
        return isset($row->status) ? $row->status : null;
    }

    public static function count_not_fitting($result) {
        if (!isset($result['failed']) || !isset($result['errors']) || !is_array($result['errors'])) {
            return null;
        }

        $not_fitting = 0;
        foreach ($result['errors'] as $error) {
            if (self::is_products_limit_error($error)) {
                $not_fitting++;
            }
        }

        return $not_fitting;
    }

    public static function is_products_limit_error($error) {
        return is_array($error) && isset($error['error']) && $error['error'] === 'productsLimit';
    }

    private static function count_deferred_batch(&$stats, $result, $product_count) {
        if ($result->get_error_code() === 'plan_full') {
            $stats['products_not_fitting'] += $product_count;
        } else {
            $stats['not_fitting_measured'] = false;
        }
    }

    private static function add_not_fitting_to_stats(&$stats, $result) {
        $not_fitting = self::count_not_fitting($result);
        if ($not_fitting === null) {
            $stats['not_fitting_measured'] = false;
        } else {
            $stats['products_not_fitting'] += $not_fitting;
        }
    }

    private static function rejection_message($error) {
        if (self::is_products_limit_error($error)) {
            return __('Your Neuroon plan has no room left for these products. Free up space or upgrade the plan; they stay queued meanwhile.', 'neuroon-search');
        }

        return __('Neuroon did not accept this product. Check its data in WooCommerce and try again.', 'neuroon-search');
    }

    private static function products_limit_ids($errors) {
        $limit_ids = array();
        foreach ($errors as $error) {
            if (isset($error['externalId']) && self::is_products_limit_error($error)) {
                $limit_ids[$error['externalId']] = true;
            }
        }

        return $limit_ids;
    }

    private static function count_rejected_product(&$stats, $limit_ids, $ext_id) {
        if (!isset($limit_ids[$ext_id])) {
            $stats['products_failed']++;
        }
    }

    public static function reconcile_sync_result($result, $sent_count) {
        if (!is_array($result)) {
            return false;
        }
        $new_products = isset($result['newProducts']) ? (int) $result['newProducts'] : 0;
        $updated_products = isset($result['updatedProducts']) ? (int) $result['updatedProducts'] : 0;
        $skipped = isset($result['skipped']) ? (int) $result['skipped'] : 0;
        $failed = 0;
        if (isset($result['errors']) && is_array($result['errors'])) {
            foreach ($result['errors'] as $error) {
                if (isset($error['externalId'])) {
                    $failed++;
                }
            }
        }
        return $skipped === 0 && ($new_products + $updated_products + $failed) === (int) $sent_count;
    }

    public static function price_as_shopper_sees_it($product, $price) {
        if (empty($price) || $price <= 0) {
            return 0.0;
        }

        return self::rounded_as_today($product, (float) wc_get_price_to_display($product, array('price' => (float) $price)));
    }

    private static function rounded_as_today($product, $shown) {
        if (wc_tax_enabled() && $product->is_taxable()) {
            return round((float) $shown, wc_get_price_decimals());
        }

        return (float) $shown;
    }

    private static function variation_price_as_shopper_sees_it($product, $price) {
        if (empty($price) || $price < 0) {
            return 0.0;
        }

        return self::rounded_as_today($product, $price);
    }

    public static function shop_created_at_for_product($product, $parent_product) {
        $source = $parent_product ? $parent_product : $product;
        if (!$source) {
            return null;
        }

        $created = $source->get_date_created();
        if (!$created) {
            return null;
        }

        return gmdate('Y-m-d\TH:i:s\Z', $created->getTimestamp());
    }

    private static function with_shop_created_at($data, $product, $parent_product) {
        $shop_created_at = self::shop_created_at_for_product($product, $parent_product);
        if (null !== $shop_created_at) {
            $data['shopCreatedAt'] = $shop_created_at;
        }

        return $data;
    }

    public static function category_names_for_product($source) {
        $category_ids = $source ? $source->get_category_ids() : array();
        $default_category_id = (int) get_option('default_product_cat');
        $category_ids        = array_diff($category_ids, array($default_category_id));
        if (empty($category_ids)) {
            return array();
        }

        $all_category_ids = array();
        foreach ($category_ids as $cat_id) {
            $all_category_ids[] = $cat_id;
            $all_category_ids   = array_merge($all_category_ids, get_ancestors($cat_id, 'product_cat', 'taxonomy'));
        }

        $all_category_ids = array_diff($all_category_ids, array($default_category_id));
        $all_category_ids = array_slice(array_values(array_unique($all_category_ids)), 0, self::MAX_CATEGORIES_PER_PRODUCT);

        return self::term_names(get_terms(array(
            'taxonomy'   => 'product_cat',
            'include'    => $all_category_ids,
            'hide_empty' => false,
        )));
    }

    public static function tag_names_for_product($source) {
        $tag_ids = $source ? $source->get_tag_ids() : array();
        if (empty($tag_ids)) {
            return array();
        }

        $tag_ids = array_slice($tag_ids, 0, self::MAX_TAGS_PER_PRODUCT);

        return self::term_names(get_terms(array(
            'taxonomy'   => 'product_tag',
            'include'    => $tag_ids,
            'hide_empty' => false,
        )));
    }

    private static function term_names($terms) {
        if (is_wp_error($terms)) {
            return array();
        }

        return array_map(function ($term) {
            return $term->name;
        }, $terms);
    }

    public static function shop_regular_price($product) {
        return self::as_visitor_without_known_location(function () use ($product) {
            $price = $product->get_regular_price();
            if (empty($price) && $product->is_type('variable')) {
                return self::variation_price_as_shopper_sees_it($product, $product->get_variation_regular_price('min', true));
            }

            return self::price_as_shopper_sees_it($product, $price);
        });
    }

    public static function shop_sale_price($product, $product_id) {
        return self::as_visitor_without_known_location(function () use ($product, $product_id) {
            if ($product->is_type('variable')) {
                return self::variable_sale_price($product);
            }

            $sale_price = get_post_meta($product_id, '_sale_price', true);
            if (empty($sale_price) || !$product->is_on_sale()) {
                return 0.0;
            }

            return self::price_as_shopper_sees_it($product, $sale_price);
        });
    }

    private static function variable_sale_price($product) {
        if (!$product->is_on_sale()) {
            return 0.0;
        }

        $lowest_sale    = $product->get_variation_sale_price('min', true);
        $lowest_regular = $product->get_variation_regular_price('min', true);
        if (empty($lowest_sale) || $lowest_sale >= $lowest_regular) {
            return 0.0;
        }

        return self::variation_price_as_shopper_sees_it($product, $lowest_sale);
    }

    private static $nesting = 0;

    private static function as_visitor_without_known_location($calculation) {
        if (0 === self::$nesting) {
            add_filter('woocommerce_get_tax_location', array(__CLASS__, 'visitor_default_tax_location'), PHP_INT_MAX, 0);
        }
        self::$nesting++;
        try {
            return $calculation();
        } finally {
            self::$nesting--;
            if (0 === self::$nesting) {
                remove_filter('woocommerce_get_tax_location', array(__CLASS__, 'visitor_default_tax_location'), PHP_INT_MAX);
            }
        }
    }

    public static function visitor_default_tax_location() {
        if ('base' === get_option('woocommerce_tax_based_on')) {
            return self::shop_base_location();
        }

        $default_location = self::woocommerce_default_location_without_geolocation();
        if ('' === $default_location['country']) {
            return array();
        }

        return array($default_location['country'], $default_location['state'], '', '');
    }

    private static function woocommerce_default_location_without_geolocation() {
        if (!in_array(get_option('woocommerce_default_customer_address'), array('geolocation', 'geolocation_ajax'), true)) {
            return wc_get_customer_default_location();
        }

        add_filter('pre_option_woocommerce_default_customer_address', array(__CLASS__, 'base_default_customer_address'));
        try {
            return wc_get_customer_default_location();
        } finally {
            remove_filter('pre_option_woocommerce_default_customer_address', array(__CLASS__, 'base_default_customer_address'));
        }
    }

    public static function base_default_customer_address() {
        return 'base';
    }

    private static function shop_base_location() {
        return array(
            WC()->countries->get_base_country(),
            WC()->countries->get_base_state(),
            WC()->countries->get_base_postcode(),
            WC()->countries->get_base_city(),
        );
    }

    public static function combination_expansion_summary() {
        $summary = array(
            'variations' => 0,
            'combinations' => 0,
            'overflow' => 0,
        );

        if (!Neuroon_Widget_Source::serves_product_families()) {
            return $summary;
        }

        $counts = get_option('neuroon_combination_counts', array());

        foreach (is_array($counts) ? $counts : array() as $entry) {
            $summary['variations'] += (int) $entry['variations'];
            $summary['combinations'] += (int) $entry['combinations'];
            $summary['overflow'] += (int) $entry['overflow'];
        }

        return $summary;
    }

    public static function combination_expansion_lines(array $summary) {
        $lines = array();

        if ($summary['variations'] > 0) {
            $lines[] = self::expansion_line($summary['variations'], $summary['combinations']);
        }

        if ($summary['overflow'] > 0) {
            $lines[] = sprintf(
                /* translators: %s: formatted number of products whose combinations exceed the limit and are sold in the store */
                _n('%s product with too many combinations is sold in the store', '%s products with too many combinations are sold in the store', $summary['overflow'], 'neuroon-search'),
                number_format_i18n($summary['overflow'])
            );
        }

        return $lines;
    }

    private static function expansion_line($variations, $combinations) {
        /* translators: %s: formatted number of variations */
        $variation_part = sprintf(_n('%s variation', '%s variations', $variations, 'neuroon-search'), number_format_i18n($variations));
        /* translators: %s: formatted number of combinations for sale that those variations expand into */
        $combination_part = sprintf(_n('%s combination for sale', '%s combinations for sale', $combinations, 'neuroon-search'), number_format_i18n($combinations));

        /* translators: 1: a count of variations, 2: a count of combinations for sale; the arrow separates them */
        $line = sprintf(__('%1$s → %2$s', 'neuroon-search'), self::unbreakable($variation_part), $combination_part);

        return str_replace(' → ', "\xC2\xA0→ ", $line);
    }

    private static function unbreakable($text) {
        return str_replace(' ', "\xC2\xA0", $text);
    }

    public static function get_product_payloads($product_id) {
        $data = self::get_product_data($product_id);

        if (!$data) {
            return array();
        }

        $payloads = self::expanded_payloads($product_id, $data);

        return empty($payloads) ? array($data) : $payloads;
    }

    private static function expanded_payloads($product_id, $data) {
        $product = wc_get_product($product_id);

        if (!$product) {
            return array();
        }

        if ('variation' === $product->get_type()) {
            return self::variation_payloads($product, $data);
        }

        return self::settle_non_variation($product);
    }

    private static function settle_non_variation($product) {
        if ('variable' === $product->get_type()) {
            self::settle_parent_combinations($product);
        } else {
            Neuroon_Combination_Index::retire((int) $product->get_id());
        }

        return array();
    }

    private static function variation_payloads($variation, $data) {
        $variation_id = (int) $variation->get_id();
        $parent_id = (int) $variation->get_parent_id();
        $parent = $parent_id > 0 ? wc_get_product($parent_id) : null;
        $owned = array();

        if ($parent && self::expands_variation($variation)) {
            $family = Neuroon_Product_Combinations::for_family($parent);
            self::remember_family_counts($parent, $family);

            if (!$family['overflow']) {
                $owned = self::owned_combinations($family['combinations'], $variation_id);
            }
        }

        if ($parent) {
            Neuroon_Combination_Index::record($parent_id, $variation_id, array_column($owned, 'external_id'));
        }

        return array_map(function ($combination) use ($data, $parent) {
            return self::combination_payload($data, $parent, $combination);
        }, $owned);
    }

    private static function owned_combinations(array $combinations, $variation_id) {
        return array_values(array_filter($combinations, function ($combination) use ($variation_id) {
            return $combination['expanded'] && $combination['owner_variation_id'] === $variation_id;
        }));
    }

    private static function settle_parent_combinations($parent) {
        $parent_id = (int) $parent->get_id();

        if (!Neuroon_Widget_Source::serves_product_families()) {
            Neuroon_Combination_Index::retire($parent_id);
            self::forget_family_counts($parent_id);

            return;
        }

        $family = Neuroon_Product_Combinations::for_family($parent);
        self::remember_family_counts($parent, $family);

        if ($family['overflow']) {
            Neuroon_Combination_Index::retire($parent_id);
        }
    }

    private static function remember_family_counts($parent, array $family) {
        $parent_id = (int) $parent->get_id();
        $counts = get_option('neuroon_combination_counts', array());
        $counts = is_array($counts) ? $counts : array();
        $owners = array();
        $combinations = 0;

        if (!$family['overflow']) {
            foreach ($family['combinations'] as $combination) {
                if ($combination['expanded']) {
                    $combinations++;
                    $owners[$combination['owner_variation_id']] = true;
                }
            }
        }

        $entry = array(
            'variations' => count($owners),
            'combinations' => $combinations,
            'overflow' => $family['overflow'] ? 1 : 0,
        );

        if (isset($counts[$parent_id]) && $counts[$parent_id] === $entry) {
            return;
        }

        $counts[$parent_id] = $entry;
        update_option('neuroon_combination_counts', $counts, false);
    }

    public static function forget_family_counts($parent_id) {
        $counts = get_option('neuroon_combination_counts', array());

        if (!is_array($counts) || !isset($counts[(int) $parent_id])) {
            return;
        }

        unset($counts[(int) $parent_id]);
        update_option('neuroon_combination_counts', $counts, false);
    }

    public static function failure_key_for($external_id, array $failed_ids) {
        foreach (array_keys($failed_ids) as $failed_id) {
            $failed_id = (string) $failed_id;

            if ($failed_id === $external_id || strpos($failed_id, $external_id . ':') === 0) {
                return $failed_id;
            }
        }

        return null;
    }

    private static function expands_variation($variation) {
        return 'variation' === $variation->get_type() && Neuroon_Widget_Source::serves_product_families() && Neuroon_Product_Options::has_any_option($variation);
    }

    private static function combination_payload($data, $parent, $combination) {
        $payload = $data;
        $payload['externalId'] = $combination['external_id'];

        if ($data['name'] !== null) {
            $payload['name'] = $parent->get_name() . ' - ' . implode(' - ', array_column($combination['selected_options'], 'value'));
        }

        if ($data['url'] !== null) {
            $payload['url'] = add_query_arg($combination['attributes'], get_permalink($parent->get_id()));
        }

        $payload['selectedOptions'] = $combination['selected_options'];

        return $payload;
    }

    private static function option_fields_for($product, $wc_type, $parent_product) {
        $fields = array();

        if ($wc_type === 'variable') {
            $fields = self::variable_option_fields($product);
        }

        if (in_array($wc_type, array('grouped', 'external'), true)) {
            $fields['purchasable'] = false;
        }

        if ($wc_type === 'variation' && $parent_product) {
            $selected = self::selected_options_for_variation($product, $parent_product);

            if ($selected !== null) {
                $fields['selectedOptions'] = $selected;
            }
        }

        return $fields;
    }

    private static function variable_option_fields($product) {
        $fields = array();

        if (!self::exceeds_option_limits($product)) {
            $axes = Neuroon_Product_Options::axes_for($product);

            if (!empty($axes)) {
                $fields['optionAxes'] = self::option_axes_payload($axes);
            }

            $defaults = Neuroon_Product_Options::defaults_for($product);

            if (!empty($defaults)) {
                $fields['defaultOptions'] = $defaults;
            }
        }

        $fields['purchasable'] = false;

        return $fields;
    }

    private static function exceeds_option_limits($product) {
        if (Neuroon_Widget_Source::serves_product_families()) {
            return Neuroon_Product_Combinations::for_family($product)['overflow'];
        }

        return !Neuroon_Product_Options::fits_limits(Neuroon_Product_Options::axes_for($product));
    }

    private static function option_axes_payload(array $axes) {
        return array_map(function ($axis) {
            return array('name' => $axis['label'], 'values' => array_column($axis['values'], 'name'));
        }, $axes);
    }

    private static function selected_options_for_variation($variation, $parent_product) {
        $axes = Neuroon_Product_Options::axes_for($parent_product);

        if (empty($axes)) {
            return null;
        }

        $attributes = $variation->get_variation_attributes();
        $selected = array();

        foreach ($axes as $axis) {
            $wc_value = isset($attributes[$axis['key']]) ? (string) $attributes[$axis['key']] : '';

            if ($wc_value === '') {
                return null;
            }

            $name = Neuroon_Product_Options::name_for_wc_value($axis['values'], $wc_value);
            $selected[] = array('name' => $axis['label'], 'value' => $name !== null ? $name : $wc_value);
        }

        return $selected;
    }

    private static function get_product_data($product_id) {
        if (!function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            return null;
        }

        $sync_fields = self::get_sync_fields_config();

        $wc_type = $product->get_type();
        $parent_external_id = null;
        $parent_product = null;
        $attributes = null;
        $display_name = $product->get_name();

        if ($wc_type === 'variation') {
            $parent_id = $product->get_parent_id();

            // BUG #3 GUARD: do not emit parentExternalId until the parent
            // is SYNCED on the Neuroon side. If we send a variation whose
            // parent isn't indexed yet (e.g. parent was deleted on PRO,
            // or this is a fresh install where neither has been pushed),
            // the API rejects with 400 "parentId does not exist" — a
            // confusing message that leaks API jargon to the user.
            //
            // Behaviour when parent isn't SYNCED:
            // 1. Re-queue the parent so the next batch syncs it.
            // 2. Defer this variation back to PENDING with an actionable
            //    error message so the user knows what's happening.
            // 3. Return null → sync_batch skips this product cleanly.
            $parent_status = self::get_parent_sync_status($parent_id);
            if ($parent_status !== 'SYNCED') {
                // Queue parent first so the next batch picks it up.
                if (function_exists('wc_get_product') && wc_get_product($parent_id)) {
                    if ($parent_status !== 'PENDING' && $parent_status !== 'SYNCING') {
                        Neuroon_Product_Sync_DB::upsert_product_with_parent(
                            $parent_id,
                            'PENDING',
                            null,
                            false
                        );
                    }
                }
                // Mark this variation as PENDING with a clear, human
                // explanation. NOT ERROR — the variation isn't broken,
                // it's just waiting on its parent.
                Neuroon_Product_Sync_DB::upsert_product(
                    $product_id,
                    'PENDING',
                    __('Waiting for parent product to sync first.', 'neuroon-search')
                );
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    neuroon_log(sprintf(
                        'Neuroon: deferring variation %d — parent %d not SYNCED yet (status=%s)',
                        $product_id,
                        $parent_id,
                        $parent_status ?: 'UNTRACKED'
                    ));
                }
                return null;
            }

            $parent_external_id = (string) $parent_id;
            $parent_product = wc_get_product($parent_id);

            $variation_attrs = $product->get_variation_attributes();
            $attributes = array();

            foreach ($variation_attrs as $attr_key => $attr_value) {
                if (empty($attr_value)) continue;

                $clean_key = str_replace(array('attribute_', 'pa_'), '', $attr_key);
                $clean_key = sanitize_key($clean_key);

                $attr_label = $attr_value;
                $taxonomy = str_replace('attribute_', '', $attr_key);
                if (taxonomy_exists($taxonomy)) {
                    $term = get_term_by('slug', $attr_value, $taxonomy);
                    if ($term && !is_wp_error($term)) {
                        $attr_label = $term->name;
                    }
                }

                $attributes[$clean_key] = $attr_label;
            }

            if (!empty($attributes) && $parent_product) {
                $attr_parts = array_values($attributes);
                $display_name = $parent_product->get_name() . ' - ' . implode(' - ', $attr_parts);
            }
        }

        $data = array(
            'externalId' => (string)$product_id,
            'sku' => null,
            'name' => null,
            'description' => null,
            'price' => 0.0,
            'currency' => null,
            'url' => null,
            'imageUrl' => null,
            'category' => null,
            'categories' => array(),
            'brands' => array(),
            'inStock' => null,
            'stockQuantity' => null,
            'rating' => null,
            'reviewCount' => null,
            'isActive' => true,
            'tags' => array(),
            'salePrice' => null,
            'parentExternalId' => $parent_external_id,
            'attributes' => null
        );

        $data['brands'] = self::get_product_brands($product);

        $all_attributes = self::get_product_attributes($product, $parent_product);

        if ($wc_type === 'variation' && !empty($attributes)) {
            $all_attributes = array_merge($all_attributes, $attributes);
        }

        $data['attributes'] = !empty($all_attributes) ? $all_attributes : null;

        $data['isActive'] = self::is_product_publicly_visible($product_id);

        $sku = $product->get_sku();
        $data['sku'] = !empty($sku) ? $sku : null;

        if (!empty($sync_fields['name'])) {
            $data['name'] = $display_name;
        }

        // Priority: short description > long description (truncated to 2000 chars)
        $short_desc = $product->get_short_description();
        $long_desc = $product->get_description();

        if (empty($short_desc) && empty($long_desc) && $parent_product) {
            $short_desc = $parent_product->get_short_description();
            $long_desc = $parent_product->get_description();
        }

        if (!empty($short_desc)) {
            $description = self::html_to_plain_text($short_desc);
        } else if (!empty($long_desc)) {
            $description = self::html_to_plain_text($long_desc);
        } else {
            $description = null;
        }

        if (!empty($description) && mb_strlen($description) > 2000) {
            $original_length = mb_strlen($description);
            $description = mb_substr($description, 0, 2000);
            neuroon_log(sprintf(
                '[Neuroon] Product %d description truncated from %d to 2000 chars',
                $product_id,
                $original_length
            ));
        }

        $data['description'] = $description;

        if (!empty($sync_fields['price'])) {
            $data['price'] = (float) self::shop_regular_price($product);

            $currency = get_woocommerce_currency();
            if (strlen($currency) > 3) {
                $currency = substr($currency, 0, 3);
            }
            $data['currency'] = $currency;
        }

        if (!empty($sync_fields['url'])) {
            $data['url'] = get_permalink($product_id);
        }

        if (!empty($sync_fields['image'])) {
            $image_id = $product->get_image_id();
            $data['imageUrl'] = $image_id ? wp_get_attachment_url($image_id) : null;
        }

        if (!empty($sync_fields['category'])) {
            $category_source = $parent_product ? $parent_product : $product;
            $categories = self::category_names_for_product($category_source);

            $data['categories'] = $categories;

            if (!empty($categories)) {
                $data['category'] = $categories[0];
            }
        }

        $tag_source = $parent_product ? $parent_product : $product;
        $data['tags'] = self::tag_names_for_product($tag_source);

        $sale_price = self::shop_sale_price($product, $product_id);

        if (!empty($sale_price) && $sale_price > 0) {
            $data['salePrice'] = (float)$sale_price;
        }

        if (!empty($sync_fields['stock'])) {
            $data['inStock'] = $product->is_in_stock();
            if ($product->managing_stock()) {
                $data['stockQuantity'] = $product->get_stock_quantity();
            }
        }

        if (!empty($sync_fields['rating'])) {
            $avg_rating = $product->get_average_rating();
            if ($avg_rating !== null && $avg_rating > 0) {
                $data['rating'] = (float)min(5.0, max(0.0, $avg_rating));
            }
        }

        if (!empty($sync_fields['review_count'])) {
            $count = $product->get_review_count();
            if ($count !== null && $count > 0) {
                $data['reviewCount'] = (int)max(0, $count);
            }
        }

        $data = self::with_shop_created_at($data, $product, $parent_product);

        $data = array_merge($data, self::option_fields_for($product, $wc_type, $parent_product));

        return apply_filters('neuroon_product_data', $data, $product);
    }

    /**
     * Process pending products in batches
     * Returns: array with success/failure stats
     *
     * WP-C2 Fix: Uses process lock (mutex) to prevent race conditions
     * between AJAX and cron processes running simultaneously.
     */
    private static function sync_lock_still_ours() {
        if (!class_exists('Neuroon_Process_Lock')) {
            return true;
        }

        return Neuroon_Process_Lock::renew_process_lock('sync', Neuroon_Constants::LOCK_TIMEOUT);
    }

    public static function process_pending_products($max_batches = 10, $force = false, $only_ids = null) {
        $stats = array(
            'batches_processed' => 0,
            'products_synced' => 0,
            'products_failed' => 0,
            'products_skipped' => 0,
            'products_unconfirmed' => 0,
            'products_indexed' => 0,  // New products created
            'products_updated' => 0,  // Existing products updated (drift detected)
            'products_recovered' => 0, // Products recovered from stuck SYNCING
            'products_deferred' => 0,
            'products_not_fitting' => 0,
            'not_fitting_measured' => true,
            'transport_error' => '',
            'probe_mode' => false,
            'errors' => array()
        );

        if (!Neuroon_Product_Sync_DB::acquire_process_lock('sync', Neuroon_Constants::LOCK_TIMEOUT)) {
            neuroon_log('Neuroon: Sync blocked — process lock held by another execution. If persistent, clear with: DELETE FROM wp_neuroon_locks WHERE lock_name="sync";');
            $stats['errors'][] = array(
                'batch' => 0,
                'error' => __('Sync already in progress. Please wait for the current sync to complete.', 'neuroon-search')
            );
            return $stats;
        }
        self::guard_lock_against_fatal();

        self::log_sync_start($max_batches, $force, $only_ids);

        try {
            $run = self::begin_sync_run($max_batches, $force, $only_ids, $stats);
            self::run_sync_batches($run, $stats);
            self::finish_sync_run($run, $stats);
            self::log_sync_result($stats, $run['probe_mode']);

            return $stats;
        } finally {
            self::$lock_owner_run_alive = false;
            Neuroon_Product_Sync_DB::release_process_lock('sync');
        }
    }

    private static function log_sync_start($max_batches, $force, $only_ids) {
        if (!file_exists(NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE)) {
            return;
        }
        require_once NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE;
        $queued_total = (is_array($only_ids) && !empty($only_ids))
            ? count($only_ids)
            : (int) Neuroon_Product_Sync_DB::count_by_status('PENDING');
        if ($queued_total > 0) {
            Neuroon_Activity_Logger::log('sync_started', __('Product sync started', 'neuroon-search'), array(
                'total' => $queued_total,
                'max_batches' => $max_batches,
                'force' => $force,
                'mensaje_autogenerado' => true,
            ));
        }
    }

    private static function begin_sync_run($max_batches, $force, $only_ids, array &$stats) {
        $circuit_open = get_transient('neuroon_autosync_circuit_open');
        $probe_mode   = false;
        if ($circuit_open && !$force) {
            $probe_mode  = true;
            $max_batches = 1;
            $stats['probe_mode'] = true;
            neuroon_log(sprintf('Neuroon: circuit breaker open (pause of %d min); probing Neuroon with a single product instead of a full run. Last error: %s',
                (int) $circuit_open,
                get_option('neuroon_autosync_last_error', 'unknown')
            ));
        }

        $recovered = Neuroon_Product_Sync_DB::recover_stuck_syncing(15);
        if ($recovered > 0) {
            $stats['products_recovered'] = $recovered;
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log(sprintf('Neuroon: Recovered %d products stuck in SYNCING before processing', $recovered));
            }
        }

        return array(
            'max_batches'  => $max_batches,
            'force'        => $force,
            'only_ids'     => $only_ids,
            'probe_mode'   => $probe_mode,
            'circuit_open' => $circuit_open,
        );
    }

    private static function run_sync_batches(array $run, array &$stats) {
        $batch_count     = 0;
        $deferred_counts = array();

        while ($batch_count < $run['max_batches']) {
            if (!self::sync_lock_still_ours()) {
                $stats['errors'][] = array(
                    'batch' => $batch_count + 1,
                    'error' => __('Sync stopped: another process took over the sync lock.', 'neuroon-search')
                );
                break;
            }

            $outcome = self::run_sync_batch($run, $stats, $batch_count + 1, $deferred_counts);
            if (in_array($outcome['status'], array('stop', 'transport'), true)) {
                break;
            }

            $batch_count++;

            if ($outcome['unconfirmed'] > 0 && $outcome['settled'] === 0) {
                /* translators: %d: number of products Neuroon did not confirm as indexed */
                $stalled_msg = __('Neuroon accepted none of the %d products in this batch and they went back to the queue unchanged. Sending them again would repeat the same request, so this run stopped. If your plan has no room left, free up space or upgrade it.', 'neuroon-search');
                $stats['errors'][] = array(
                    'batch' => $batch_count,
                    'error' => sprintf($stalled_msg, $outcome['unconfirmed'])
                );
                neuroon_log(sprintf(
                    'Neuroon: sync stopped after batch %d — %d products came back unconfirmed and nothing else moved, so the next batch would be identical',
                    $batch_count,
                    $outcome['unconfirmed']
                ));
                break;
            }

            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- usleep() can warn if interrupted by signal; throttle is best-effort, not critical.
            @usleep(100000);
        }
    }

    private static function run_sync_batch(array $run, array &$stats, $batch_number, array &$deferred_counts) {
        $product_ids = self::claim_sync_batch($run, $deferred_counts);
        if (empty($product_ids)) {
            return array('status' => 'stop', 'settled' => 0, 'unconfirmed' => 0);
        }

        $sent_ids    = array();
        $result      = self::sync_batch($product_ids, 'INCREMENTAL', $sent_ids);
        $sent_lookup = array_fill_keys($sent_ids, true);

        if (!self::sync_lock_still_ours()) {
            $stats['errors'][] = array(
                'batch' => $batch_number,
                'error' => __('Sync stopped: another process took over the sync lock while this batch was in flight.', 'neuroon-search')
            );
            return array('status' => 'stop', 'settled' => 0, 'unconfirmed' => 0);
        }

        return self::settle_sync_result($stats, $result, $product_ids, $sent_ids, $sent_lookup, $deferred_counts, $batch_number);
    }

    private static function claim_sync_batch(array $run, array $deferred_counts) {
        $batch_limit = $run['probe_mode'] ? 1 : self::get_batch_size();
        $pending     = Neuroon_Product_Sync_DB::get_products_by_status('PENDING', $batch_limit, $run['only_ids']);
        $product_ids = empty($pending) ? array() : array_map(function($row) {
            return $row->product_id;
        }, $pending);

        $product_ids = array_values(array_filter($product_ids, function($pid) use ($deferred_counts) {
            return empty($deferred_counts[$pid]) || $deferred_counts[$pid] < 2;
        }));

        if (!empty($product_ids)) {
            $product_ids = self::order_products_for_sync($product_ids);
            Neuroon_Product_Sync_DB::mark_as_syncing($product_ids);
        }

        return $product_ids;
    }

    private static function settle_sync_result(array &$stats, $result, $product_ids, $sent_ids, $sent_lookup, array &$deferred_counts, $batch_number) {
        if (is_wp_error($result) && $result->get_error_code() === 'no_products') {
            $settled = self::settle_missing_payloads($stats, $product_ids);
            $stats['errors'][] = array(
                'batch' => $batch_number,
                'error' => $result->get_error_message()
            );
            $stats['batches_processed']++;
            return array('status' => 'done', 'settled' => $settled, 'unconfirmed' => 0);
        }

        if (is_wp_error($result)) {
            self::settle_transport_failure($stats, $product_ids, $result, $batch_number);
            return array('status' => 'transport', 'settled' => 0, 'unconfirmed' => 0);
        }

        $api = self::settle_api_response($stats, $result, $product_ids, $sent_ids, $sent_lookup, $deferred_counts, $batch_number);
        $stats['batches_processed']++;
        return array('status' => 'done', 'settled' => $api['settled'], 'unconfirmed' => $api['unconfirmed']);
    }

    private static function settle_missing_payloads(array &$stats, $product_ids) {
        $settled = 0;
        foreach ($product_ids as $product_id) {
            Neuroon_Product_Sync_DB::update_status(
                $product_id,
                'ERROR',
                __('Product data was unavailable when building the sync payload.', 'neuroon-search')
            );
            $stats['products_failed']++;
            $settled++;
        }
        return $settled;
    }

    private static function settle_transport_failure(array &$stats, $product_ids, $result, $batch_number) {
        Neuroon_Product_Sync_DB::release_claim($product_ids);
        $stats['products_deferred'] += count($product_ids);
        self::count_deferred_batch($stats, $result, count($product_ids));
        $stats['transport_error'] = self::stamp_error_message($result);
        $stats['errors'][] = array(
            'batch' => $batch_number,
            'error' => $result->get_error_message()
        );
        $stats['batches_processed']++;
        neuroon_log(sprintf(
            'Neuroon: batch %d was not delivered (%s); %d products went back to the queue without spending a retry and this run stopped',
            $batch_number,
            $result->get_error_code(),
            count($product_ids)
        ));
    }

    private static function settle_api_response(array &$stats, $result, $product_ids, $sent_ids, $sent_lookup, array &$deferred_counts, $batch_number) {
        $new_products     = isset($result['newProducts']) ? (int) $result['newProducts'] : 0;
        $updated_products = isset($result['updatedProducts']) ? (int) $result['updatedProducts'] : 0;
        $errors           = isset($result['errors']) ? $result['errors'] : array();

        $stats['products_indexed'] += $new_products;
        $stats['products_updated'] += $updated_products;

        self::add_not_fitting_to_stats($stats, $result);

        $indexed        = self::index_api_errors($errors);
        $failed_ids     = $indexed['failed_ids'];
        $error_messages = $indexed['error_messages'];
        $limit_ids      = self::products_limit_ids($errors);

        $reconciled = self::reconcile_sync_result($result, count($sent_ids));
        if (!$reconciled) {
            neuroon_log(sprintf(
                'Neuroon: sync response did not reconcile (sent=%d new=%d updated=%d failed=%d skipped=%d) — leaving unaccounted products PENDING for retry instead of marking SYNCED',
                count($sent_lookup),
                $new_products,
                $updated_products,
                count($failed_ids),
                isset($result['skipped']) ? (int) $result['skipped'] : 0
            ));
        }

        $context             = array(
            'sent_lookup'    => $sent_lookup,
            'failed_ids'     => $failed_ids,
            'error_messages' => $error_messages,
            'limit_ids'      => $limit_ids,
            'reconciled'     => $reconciled,
        );
        $settled             = 0;
        $unconfirmed         = 0;
        $synced_product_ids  = array();
        foreach ($product_ids as $product_id) {
            $outcome      = self::settle_product($stats, $product_id, $context, $deferred_counts);
            $settled     += $outcome['settled'];
            $unconfirmed += $outcome['unconfirmed'];
            if ($outcome['synced']) {
                $synced_product_ids[] = strval($product_id);
            }
        }

        if (!empty($synced_product_ids)) {
            self::invalidate_drift_cache($synced_product_ids);
        }

        if (!empty($errors)) {
            $stats['errors'][] = array(
                'batch' => $batch_number,
                'errors' => $errors
            );
        }

        return array('settled' => $settled, 'unconfirmed' => $unconfirmed);
    }

    private static function index_api_errors(array $errors) {
        $failed_ids     = array();
        $error_messages = array();
        foreach ($errors as $error) {
            if (isset($error['externalId'])) {
                $ext_id = $error['externalId'];
                $failed_ids[$ext_id] = true;
                $error_messages[$ext_id] = self::rejection_message($error);
                if (isset($error['error']) && is_scalar($error['error'])) {
                    neuroon_log(sprintf(
                        'Neuroon: product %s rejected by the API. API message: %s',
                        sanitize_text_field((string) $ext_id),
                        substr(sanitize_text_field((string) $error['error']), 0, 300)
                    ));
                }
            }
        }
        return array('failed_ids' => $failed_ids, 'error_messages' => $error_messages);
    }

    private static function settle_product(array &$stats, $product_id, array $context, array &$deferred_counts) {
        $ext_id         = strval($product_id);
        $current_status = Neuroon_Product_Sync_DB::get_product_status($product_id);

        if ($current_status && $current_status->status === 'PENDING_DELETE') {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log(sprintf('Neuroon: Product %d skipped (marked for deletion during sync)', $product_id));
            }
            $stats['products_skipped']++;
            return self::settle_outcome(0, 0, false);
        }

        if (!isset($context['sent_lookup'][$ext_id])) {
            return self::settle_unsent_product($stats, $product_id, $current_status, $deferred_counts);
        }

        return self::settle_sent_product($stats, $product_id, $ext_id, $context);
    }

    private static function settle_outcome($settled, $unconfirmed, $synced) {
        return array('settled' => $settled, 'unconfirmed' => $unconfirmed, 'synced' => $synced);
    }

    private static function settle_unsent_product(array &$stats, $product_id, $current_status, array &$deferred_counts) {
        if ($current_status && $current_status->status === 'PENDING') {
            $deferred_counts[$product_id] = isset($deferred_counts[$product_id]) ? $deferred_counts[$product_id] + 1 : 1;
            $stats['products_skipped']++;
            return self::settle_outcome(0, 0, false);
        }

        Neuroon_Product_Sync_DB::update_status(
            $product_id,
            'ERROR',
            __('Product data was unavailable when building the sync payload.', 'neuroon-search')
        );
        $stats['products_failed']++;
        return self::settle_outcome(1, 0, false);
    }

    private static function settle_sent_product(array &$stats, $product_id, $ext_id, array $context) {
        $failure_key = self::failure_key_for($ext_id, $context['failed_ids']);

        if ($failure_key !== null) {
            Neuroon_Product_Sync_DB::update_status($product_id, 'ERROR', $context['error_messages'][$failure_key]);
            self::count_rejected_product($stats, $context['limit_ids'], $failure_key);
            $outcome = self::settle_outcome(1, 0, false);
        } elseif (!$context['reconciled']) {
            Neuroon_Product_Sync_DB::update_status(
                $product_id,
                'PENDING',
                __('Sync response did not confirm indexing; will retry.', 'neuroon-search')
            );
            $stats['products_unconfirmed']++;
            $outcome = self::settle_outcome(0, 1, false);
        } else {
            $outcome = self::settle_confirmed_product($stats, $product_id);
        }

        return $outcome;
    }

    private static function settle_confirmed_product(array &$stats, $product_id) {
        $outcome = self::settle_outcome(0, 0, false);
        $updated = Neuroon_Product_Sync_DB::update_status($product_id, 'SYNCED');

        if ($updated === 0) {
            $stats['products_skipped']++;
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log(sprintf('Neuroon: Product %d skipped (protected or not found)', $product_id));
            }
        } else {
            $stats['products_synced']++;
            $outcome = self::settle_outcome(1, 0, true);
        }

        return $outcome;
    }

    private static function finish_sync_run(array $run, array &$stats) {
        $circuit_was_open = !empty($run['circuit_open']);

        if ($stats['products_synced'] > 0) {
            self::resume_after_success($stats, $circuit_was_open, $run['probe_mode']);
        } elseif (!$run['force'] && !$circuit_was_open && ($stats['products_failed'] > 0 || $stats['transport_error'] !== '') && $stats['batches_processed'] > 0) {
            self::record_batch_failure($stats);
        }
    }

    private static function resume_after_success(array $stats, $circuit_was_open, $probe_mode) {
        delete_transient('neuroon_autosync_circuit_open');
        delete_transient('neuroon_autosync_circuit_ttl');
        update_option('neuroon_autosync_consecutive_batch_failures', 0);
        if ($circuit_was_open && class_exists('Neuroon_Activity_Logger')) {
            Neuroon_Activity_Logger::log('sync_completed', __('Automatic sending resumed: Neuroon is accepting products again.', 'neuroon-search'), array(
                'synced' => $stats['products_synced'],
                'probe' => $probe_mode,
            ), 'success');
        }

        self::invalidate_shop_info_cache();

        if (!get_option('neuroon_last_drift_detection')) {
            Neuroon_Product_Sync_DB::set_last_drift_detection_date();
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log('Neuroon: Initialized drift detection date after first sync');
            }
        }
    }

    private static function record_batch_failure(array $stats) {
        $consecutive = (int) get_option('neuroon_autosync_consecutive_batch_failures', 0) + 1;
        update_option('neuroon_autosync_consecutive_batch_failures', $consecutive);

        if ($consecutive < self::CIRCUIT_TRIP_AFTER_RUNS) {
            return;
        }

        $current_ttl = (int) get_transient('neuroon_autosync_circuit_ttl');
        $ttl_minutes = $current_ttl > 0 ? min($current_ttl * 2, 240) : 30;
        $last_error  = self::last_error_of($stats);
        update_option('neuroon_autosync_last_error', $last_error !== '' ? $last_error : 'unknown', false);
        set_transient('neuroon_autosync_circuit_open', $ttl_minutes, $ttl_minutes * MINUTE_IN_SECONDS);
        set_transient('neuroon_autosync_circuit_ttl', $ttl_minutes, 24 * HOUR_IN_SECONDS);
        update_option('neuroon_autosync_consecutive_batch_failures', 0);
        neuroon_log(sprintf('Neuroon: Circuit breaker tripped after %d consecutive failures. TTL: %d minutes.', $consecutive, $ttl_minutes));

        if (class_exists('Neuroon_Activity_Logger')) {
            /* translators: 1: minutes paused, 2: consecutive failed runs, 3: last error */
            $paused_msg = esc_html__('Automatic sending paused for %1$d minutes after %2$d failed runs in a row: %3$s. Every run keeps probing Neuroon with one product and sending resumes on its own as soon as it is accepted.', 'neuroon-search');
            Neuroon_Activity_Logger::log('sync_failed', sprintf($paused_msg, $ttl_minutes, $consecutive, $last_error !== '' ? $last_error : __('unknown error', 'neuroon-search')), array(
                'paused_minutes' => $ttl_minutes,
                'consecutive_failures' => $consecutive,
                'last_error' => $last_error,
            ), 'error');
        }
    }

    private static function last_error_of(array $stats) {
        $last_error = $stats['transport_error'];
        if ($last_error === '' && !empty($stats['errors'])) {
            $last_entry = end($stats['errors']);
            $last_error = isset($last_entry['error']) ? substr((string) $last_entry['error'], 0, 300) : '';
        }
        return $last_error;
    }

    private static function log_sync_result(array $stats, $probe_mode) {
        if (!class_exists('Neuroon_Activity_Logger')) {
            return;
        }

        $log_context = array(
            'synced'  => $stats['products_synced'],
            'failed'  => $stats['products_failed'],
            'batches' => $stats['batches_processed'],
            'mensaje_autogenerado' => true,
        );

        if ($stats['transport_error'] !== '' && $stats['products_synced'] === 0) {
            $transport_context = $log_context;
            $transport_context['deferred'] = $stats['products_deferred'];
            $transport_context['transport_error'] = $stats['transport_error'];
            $transport_context['probe'] = $probe_mode;
            unset($transport_context['mensaje_autogenerado']);
            /* translators: 1: error returned by the API or the network, 2: number of products that stay queued */
            $transport_msg = esc_html__('Could not deliver the batch to Neuroon (%1$s). %2$d products stay queued without spending a retry; the next run will try again.', 'neuroon-search');
            Neuroon_Activity_Logger::log('sync_failed', sprintf($transport_msg, $stats['transport_error'], $stats['products_deferred']), $transport_context, 'error');
        } elseif ($stats['products_unconfirmed'] > 0 && $stats['products_synced'] === 0) {
            $unconfirmed_context = $log_context;
            $unconfirmed_context['unconfirmed'] = $stats['products_unconfirmed'];
            unset($unconfirmed_context['mensaje_autogenerado']);
            /* translators: %d: number of products Neuroon received but did not confirm as indexed */
            $unconfirmed_msg = esc_html__('Neuroon received %d products but did not confirm they were indexed. They stay queued and will be sent again on the next run.', 'neuroon-search');
            Neuroon_Activity_Logger::log('sync_failed', sprintf($unconfirmed_msg, $stats['products_unconfirmed']), $unconfirmed_context, 'warning');
        } elseif ($stats['products_failed'] > 0 && $stats['products_synced'] === 0) {
            /* translators: %d: number of products that failed to sync */
            $sync_failed_msg = esc_html__('Sync failed: %d products with errors', 'neuroon-search');
            Neuroon_Activity_Logger::log('sync_failed', sprintf($sync_failed_msg, $stats['products_failed']), $log_context, 'error');
        } elseif ($stats['products_synced'] > 0 || $stats['batches_processed'] > 0) {
            /* translators: 1: products synced phrase, 2: errors phrase */
            $sync_completed_msg = esc_html(__('Sync completed: %1$s, %2$s', 'neuroon-search'));
            $synced_phrase = sprintf(/* translators: %s: number of products synced successfully */ _n('%s product synced', '%s products synced', $stats['products_synced'], 'neuroon-search'), number_format_i18n($stats['products_synced']));
            $failed_phrase = sprintf(/* translators: %s: number of failed products */ _n('%s error', '%s errors', $stats['products_failed'], 'neuroon-search'), number_format_i18n($stats['products_failed']));
            Neuroon_Activity_Logger::log('sync_completed', sprintf($sync_completed_msg, $synced_phrase, $failed_phrase), $log_context, $stats['products_failed'] > 0 ? 'warning' : 'success');
        }
    }

    public static function sync_pending_products($max_batches = 10, $force = false, $only_ids = null) {
        if (self::store_lacks_gem()) {
            return self::empty_pending_stats();
        }

        if (class_exists('Neuroon_Cron_Manager')) {
            Neuroon_Cron_Manager::kick_pending_drain_if_work();
        }

        return self::process_pending_products($max_batches, $force, $only_ids);
    }

    private static function empty_pending_stats() {
        return array(
            'batches_processed' => 0,
            'products_synced' => 0,
            'products_failed' => 0,
            'products_skipped' => 0,
            'products_unconfirmed' => 0,
            'products_indexed' => 0,
            'products_updated' => 0,
            'products_recovered' => 0,
            'products_deferred' => 0,
            'products_not_fitting' => 0,
            'not_fitting_measured' => true,
            'transport_error' => '',
            'probe_mode' => false,
            'errors' => array()
        );
    }

    /**
     * Mark products for sync (add to PENDING queue)
     * Automatically expands variable products to include their variations
     */
    public static function queue_products($product_ids) {
        if (!function_exists('wc_get_product')) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log('Neuroon: queue_products() skipped - WooCommerce not active');
            }
            return;
        }

        $expanded_ids = self::expand_with_variations($product_ids);

        // Prime post caches to avoid N+1 queries
        if (!empty($expanded_ids) && function_exists('_prime_post_caches')) {
            _prime_post_caches($expanded_ids);
            update_meta_cache('post', $expanded_ids);
        }

        foreach ($expanded_ids as $product_id) {
            $product = wc_get_product($product_id);
            if (!$product) continue;

            $parent_id = null;
            $is_variation = false;

            if ($product->is_type('variation')) {
                $parent_id = $product->get_parent_id();
                $is_variation = true;
            }

            Neuroon_Product_Sync_DB::upsert_product_with_parent(
                $product_id,
                'PENDING',
                $parent_id,
                $is_variation
            );

            Neuroon_Product_Sync_DB::update_product_type($product_id, $product->get_type());
        }
    }

    /**
     * Expand product IDs to include variations for variable products
     * Also ensures parent is included when syncing individual variations
     *
     * @param array $product_ids Product IDs to expand
     * @return array Expanded list including parent + variations (parent always first)
     */
    public static function expand_with_variations($product_ids) {
        if (!function_exists('wc_get_product')) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log('Neuroon: expand_with_variations() skipped - WooCommerce not active');
            }
            return $product_ids; // Return original IDs as fallback
        }

        $expanded = array();

        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if (!$product) continue;

            if ($product->is_type('variable')) {
                $expanded[] = $product_id;

                $variation_ids = array_filter($product->get_children(), function($var_id) {
                    return get_post_status($var_id) === 'publish';
                });
                foreach ($variation_ids as $var_id) {
                    $expanded[] = $var_id;
                }

                if (defined('WP_DEBUG') && WP_DEBUG) {
                    neuroon_log(sprintf(
                        'Neuroon: Variable product %d expanded to %d variations',
                        $product_id,
                        count($variation_ids)
                    ));
                }
            } elseif ($product->is_type('variation')) {
                // API requires parent to exist before accepting variations
                $parent_id = $product->get_parent_id();
                if ($parent_id) {
                    $expanded[] = $parent_id;
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        neuroon_log(sprintf(
                            'Neuroon: Variation %d - including parent %d in sync batch',
                            $product_id,
                            $parent_id
                        ));
                    }
                }
                $expanded[] = $product_id;
            } else {
                $expanded[] = $product_id;
            }
        }

        return array_unique($expanded);
    }

    private static function order_products_for_sync($product_ids) {
        if (empty($product_ids)) {
            return $product_ids;
        }

        $parents = array();
        $variations = array();
        $others = array();
        $missing_parents = array();
        $orphan_variations = array();

        foreach ($product_ids as $product_id) {
            $status = Neuroon_Product_Sync_DB::get_product_status($product_id);
            if ($status && $status->is_variation && $status->parent_product_id) {
                $parent_id = $status->parent_product_id;
                $parent_wc = function_exists('wc_get_product') ? wc_get_product($parent_id) : null;
                if (!$parent_wc) {
                    $orphan_variations[] = $product_id;
                    continue;
                }
                $variations[$product_id] = $parent_id;
                if (!in_array($parent_id, $product_ids)) {
                    $parent_status = Neuroon_Product_Sync_DB::get_product_status($parent_id);
                    if (!$parent_status || $parent_status->status !== 'SYNCED') {
                        $missing_parents[] = $parent_id;
                    }
                }
            } else {
                $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
                if ($product && $product->is_type('variable')) {
                    $parents[] = $product_id;
                } elseif ($product && $product->is_type('variation')) {
                    $parent_id = $product->get_parent_id();
                    $parent_wc = $parent_id ? wc_get_product($parent_id) : null;
                    if (!$parent_wc) {
                        $orphan_variations[] = $product_id;
                        continue;
                    }
                    $variations[$product_id] = $parent_id;
                    if (!in_array($parent_id, $product_ids)) {
                        $parent_status = Neuroon_Product_Sync_DB::get_product_status($parent_id);
                        if (!$parent_status || $parent_status->status !== 'SYNCED') {
                            $missing_parents[] = $parent_id;
                        }
                    }
                } else {
                    $others[] = $product_id;
                }
            }
        }

        if (!empty($orphan_variations)) {
            foreach ($orphan_variations as $orphan_id) {
                Neuroon_Product_Sync_DB::delete_product($orphan_id);
            }
            neuroon_log(sprintf(
                'Neuroon: Removed %d orphan variations (parent deleted from WooCommerce) from sync queue',
                count($orphan_variations)
            ));
        }

        $missing_parents = array_unique($missing_parents);
        foreach ($missing_parents as $parent_id) {
            Neuroon_Product_Sync_DB::upsert_product_with_parent($parent_id, 'PENDING', null, false);
            Neuroon_Product_Sync_DB::mark_as_syncing(array($parent_id));
        }

        $ordered = array_merge($missing_parents, $parents, $others, array_keys($variations));
        return array_values(array_unique($ordered));
    }

    /**
     * Check if product needs sync (modified since last sync)
     */
    public static function product_needs_sync($product_id) {
        $sync_status = Neuroon_Product_Sync_DB::get_product_status($product_id);

        if (!$sync_status) {
            return true;
        }

        if ($sync_status->status === 'FAILED' || $sync_status->status === 'PENDING') {
            return true;
        }

        if (!function_exists('wc_get_product')) {
            return false;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            return false;
        }

        $modified = $product->get_date_modified();
        $last_synced = $sync_status->last_synced_at;

        if ($modified && $last_synced) {
            return strtotime($modified->date('Y-m-d H:i:s')) > strtotime($last_synced);
        }

        return false;
    }

    public static function is_product_publicly_visible($product_id) {
        $post = get_post($product_id);
        if (!$post) {
            return false;
        }
        return $post->post_status === 'publish' && empty($post->post_password);
    }

    /**
     * Get product brands from various sources.
     *
     * Supports multiple brand plugins and custom taxonomies:
     * - Perfect Brands for WooCommerce (pwb-brand)
     * - YITH WooCommerce Brands (yith_product_brand)
     * - WooCommerce Brands official (product_brand)
     * - Custom 'brand' or 'marca' product attributes (pa_brand, pa_marca)
     *
     * @param WC_Product $product WooCommerce product object
     * @return array List of brand names
     */
    private static function get_product_brands($product) {
        $brands = array();
        $product_id = $product->get_id();

        if ($product->get_type() === 'variation') {
            $parent_id = $product->get_parent_id();
            if ($parent_id) {
                $product_id = $parent_id;
            }
        }

        $brand_taxonomies = array(
            'pwb-brand',           // Perfect Brands for WooCommerce
            'yith_product_brand',  // YITH WooCommerce Brands
            'product_brand',       // WooCommerce Brands (official)
            'brand',               // Generic custom taxonomy
        );

        foreach ($brand_taxonomies as $taxonomy) {
            if (taxonomy_exists($taxonomy)) {
                $terms = get_the_terms($product_id, $taxonomy);
                if (!is_wp_error($terms) && !empty($terms)) {
                    foreach ($terms as $term) {
                        $brands[] = $term->name;
                    }
                    break;
                }
            }
        }

        if (empty($brands)) {
            $brand_attributes = array('pa_brand', 'pa_marca', 'pa_fabricante', 'pa_manufacturer');

            foreach ($brand_attributes as $attr_name) {
                $attr_value = $product->get_attribute($attr_name);
                if (!empty($attr_value)) {
                    $values = preg_split('/[,|]/', $attr_value);
                    foreach ($values as $value) {
                        $value = trim($value);
                        if (!empty($value)) {
                            $brands[] = $value;
                        }
                    }
                    break;
                }
            }
        }

        $brands = array_unique($brands);
        $brands = array_map(function($brand) {
            return mb_strlen($brand) > 100 ? mb_substr($brand, 0, 100) : $brand;
        }, $brands);
        $brands = array_slice($brands, 0, 10);

        return $brands;
    }

    /**
     * Get all product attributes as key-value pairs.
     * For variations: gets attributes from parent product.
     * For simple/variable products: gets own attributes.
     *
     * @param WC_Product $product WooCommerce product object
     * @param WC_Product|null $parent_product Parent product for variations
     * @return array Map of attribute_name => attribute_value
     */
    private static function get_product_attributes($product, $parent_product = null) {
        $attributes = array();

        $attr_source = $parent_product ? $parent_product : $product;

        $wc_attributes = $attr_source->get_attributes();

        if (empty($wc_attributes)) {
            return $attributes;
        }

        foreach ($wc_attributes as $attr_key => $attribute) {
            if (!is_object($attribute)) {
                continue;
            }

            $attr_name = wc_attribute_label($attr_key);
            $attr_value = '';

            if ($attribute->is_taxonomy()) {
                $terms = wc_get_product_terms($attr_source->get_id(), $attr_key, array('fields' => 'names'));
                if (!empty($terms) && !is_wp_error($terms)) {
                    $attr_value = implode(', ', $terms);
                }
            } else {
                $options = $attribute->get_options();
                if (is_array($options)) {
                    $attr_value = implode(', ', $options);
                } else {
                    $attr_value = (string) $options;
                }
            }

            if (!empty($attr_value)) {
                $attr_name = mb_substr($attr_name, 0, 100);
                $attr_value = mb_substr($attr_value, 0, 500);
                $attributes[$attr_name] = $attr_value;
            }
        }

        return array_slice($attributes, 0, 50, true);
    }

    public static function delete_product_from_api($product_id) {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');

        if (empty($api_key) || empty($shop_id)) {
            return new WP_Error('not_configured', __('Neuroon not configured', 'neuroon-search'));
        }

        $handler = self::get_rate_limit_handler();
        $response = $handler::request(
            neuroon_get_api_url() . self::PLUGIN_SHOPS_PATH . rawurlencode($shop_id) . '/products/' . rawurlencode($product_id),
            array(
                'method' => 'DELETE',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Origin' => get_site_url()
                ),
                'timeout' => 30
            ),
            'delete-product'
        );

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code === 204 || $status_code === 404) {
            return true;
        }

        /* translators: 1: product ID, or combination ID as "variation_id:hash", 2: HTTP status code returned by the Neuroon API */
        $delete_failed_msg = esc_html__('Could not remove product %1$s from Neuroon (HTTP %2$d). Please try again.', 'neuroon-search');
        return new WP_Error(
            'delete_failed',
            sprintf($delete_failed_msg, $product_id, $status_code)
        );
    }

    public static function process_pending_deletions() {
        $results = array(
            'deleted' => 0,
            'failed' => 0,
            'permanently_failed' => 0,
            'held' => 0,
            'errors' => array()
        );

        if (!Neuroon_Product_Sync_DB::acquire_process_lock('sync', Neuroon_Constants::LOCK_TIMEOUT)) {
            neuroon_log('Neuroon: Deletion drain skipped - sync pipeline busy');
            $results['skipped_locked'] = true;
            return $results;
        }
        self::guard_lock_against_fatal();

        try {
            $results = self::process_pending_deletions_locked($results);
            if (!empty($results['deleted'])) {
                self::invalidate_shop_info_cache();
            }
            return $results;
        } finally {
            self::$lock_owner_run_alive = false;
            Neuroon_Product_Sync_DB::release_process_lock('sync');
        }
    }

    private static function log_api_message_for_support_only($operation, $status_code, $data) {
        if (!isset($data['message']) || !is_scalar($data['message'])) {
            return;
        }

        neuroon_log(sprintf(
            'Neuroon: %s failed (HTTP %d). API message: %s',
            $operation,
            $status_code,
            substr(sanitize_text_field((string) $data['message']), 0, 300)
        ));
    }

    private static function invalidate_shop_info_cache() {
        $api_key = neuroon_get_api_key();
        if (!empty($api_key)) {
            delete_transient('neuroon_shop_info_' . md5($api_key));
        }
    }

    private static function process_pending_deletions_locked($results) {
        if (!get_transient('neuroon_ghost_check_done')) {
            self::reconcile_index_once();
        }

        $queued_deletes_total = Neuroon_Product_Sync_DB::get_pending_delete_count();
        if ($queued_deletes_total > 0 && self::should_hold_mass_removal(
            $queued_deletes_total,
            $queued_deletes_total + Neuroon_Product_Sync_DB::count_storefront_syncable_total()
        )) {
            $results['held'] = $queued_deletes_total;
            self::log_mass_removal_hold($queued_deletes_total);
            return $results;
        }

        $pending_deletes = Neuroon_Product_Sync_DB::get_products_by_status('PENDING_DELETE', 100);

        $results = self::retry_error_deletes($results);

        if (empty($pending_deletes)) {
            return $results;
        }

        return self::process_pending_deletes($results, $pending_deletes);
    }

    private static function retry_error_deletes($results) {
        $error_deletes = Neuroon_Product_Sync_DB::get_products_by_status('ERROR_DELETE', 100);
        foreach ($error_deletes as $ed) {
            if (!self::sync_lock_still_ours()) {
                return $results;
            }

            $ed_id = $ed->product_id;
            $ed_estado_actual = Neuroon_Product_Sync_DB::get_product_status($ed_id);
            if (!$ed_estado_actual || $ed_estado_actual->status !== 'ERROR_DELETE') {
                continue;
            }
            if (self::is_on_sale_again($ed_id)) {
                Neuroon_Product_Sync_DB::update_status($ed_id, 'PENDING');
                $results['requeued'] = ($results['requeued'] ?? 0) + 1;
                continue;
            }
            $api_result = self::delete_product_from_api($ed_id);
            $api_gone = !is_wp_error($api_result);
            if ($api_gone) {
                self::retire_sync_row($ed_id);
                $results['deleted']++;
            }
        }

        return $results;
    }

    private static function process_pending_deletes($results, $pending_deletes) {
        foreach ($pending_deletes as $product) {
            if (!self::sync_lock_still_ours()) {
                return $results;
            }

            $product_id = $product->product_id;
            $sync_attempts = isset($product->sync_attempts) ? (int) $product->sync_attempts : 0;

            if ($sync_attempts >= Neuroon_Constants::MAX_RETRY_ATTEMPTS) {
                $results = self::give_up_on_delete($results, $product_id);
                continue;
            }

            $estado_actual = Neuroon_Product_Sync_DB::get_product_status($product_id);
            if (!$estado_actual || $estado_actual->status !== 'PENDING_DELETE') {
                continue;
            }

            self::retire_owned_combinations($product_id, isset($product->parent_product_id) ? (int) $product->parent_product_id : 0);
            $delete_result = self::delete_product_from_api($product_id);

            if (is_wp_error($delete_result)) {
                Neuroon_Product_Sync_DB::increment_sync_attempts($product_id, $delete_result->get_error_message());
                $results['failed']++;
                $results['errors'][] = array(
                    'product_id' => $product_id,
                    'error' => $delete_result->get_error_message()
                );
            } else {
                self::retire_sync_row($product_id);
                $results['deleted']++;
            }
        }

        return $results;
    }

    public static function retire_owned_combinations($product_id, $parent_id = 0) {
        $product_id = (int) $product_id;
        $parent_id = (int) $parent_id;

        if ($parent_id > 0) {
            Neuroon_Combination_Index::retire($parent_id, $product_id);

            return;
        }

        Neuroon_Combination_Index::retire($product_id);
        self::forget_family_counts($product_id);
    }

    private static function give_up_on_delete($results, $product_id) {
        $wc_exists = (bool) wc_get_product($product_id);
        $api_result = self::delete_product_from_api($product_id);
        $api_gone = !is_wp_error($api_result);

        if (!$wc_exists && $api_gone) {
            Neuroon_Product_Sync_DB::delete_product($product_id);
            $results['deleted']++;
        } else {
            Neuroon_Product_Sync_DB::update_status(
                $product_id,
                'ERROR_DELETE',
                __('Max delete attempts reached. Product may still exist in Neuroon.', 'neuroon-search')
            );
            $results['permanently_failed']++;
        }
        if (defined('WP_DEBUG') && WP_DEBUG) {
            neuroon_log(sprintf(
                'Neuroon: Product %d max retries %d reached (wc_exists=%s, api_gone=%s)',
                $product_id,
                Neuroon_Constants::MAX_RETRY_ATTEMPTS,
                $wc_exists ? 'yes' : 'no',
                $api_gone ? 'yes' : 'no'
            ));
        }

        return $results;
    }

    private static function reconcile_index_once() {
        $ghost_ids   = self::mark_ghost_products();
        $unpublished = self::mark_unpublished_products();
        self::log_held_unpublished($unpublished['held']);
        self::log_index_reconciled($unpublished['marked'], $ghost_ids);
        set_transient('neuroon_ghost_check_done', true, HOUR_IN_SECONDS);
    }

    private static function mark_ghost_products() {
        $ghost_ids = Neuroon_Product_Sync_DB::get_ghost_product_ids(200);
        if (!empty($ghost_ids)) {
            foreach ($ghost_ids as $ghost_id) {
                Neuroon_Product_Sync_DB::update_status($ghost_id, 'PENDING_DELETE');
            }
            if (defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log(sprintf('Neuroon: Marked %d ghost products as PENDING_DELETE', count($ghost_ids)));
            }
        }
        return $ghost_ids;
    }

    private static function mark_unpublished_products() {
        $marked = 0;
        $held   = 0;
        if (apply_filters('neuroon_auto_remove_unpublished', true)) {
            $unpublished_total = Neuroon_Product_Sync_DB::get_unpublished_indexed_count();
            $mass_unpublish    = $unpublished_total > 0 && self::should_hold_mass_removal(
                $unpublished_total,
                $unpublished_total + Neuroon_Product_Sync_DB::count_storefront_syncable_total()
            );
            if ($mass_unpublish) {
                $held = $unpublished_total;
            } else {
                foreach (Neuroon_Product_Sync_DB::get_unpublished_indexed_ids(200) as $unpublished_id) {
                    if (Neuroon_Product_Sync_DB::update_status($unpublished_id, 'PENDING_DELETE')) {
                        $marked++;
                    }
                }
            }
        }
        return array('marked' => $marked, 'held' => $held);
    }

    private static function log_held_unpublished($held) {
        if ($held > 0 && file_exists(NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE)) {
            require_once NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE;
            /* translators: %d: number of unpublished products still indexed */
            $held_msg = __('Automatic removal held: %d unpublished products exceed the safety threshold. Review them from the Products tab notice.', 'neuroon-search');
            Neuroon_Activity_Logger::log(
                'index_reconciled',
                sprintf($held_msg, $held),
                array(
                    'held' => $held,
                    'mensaje_autogenerado' => true,
                ),
                'warning'
            );
        }
    }

    private static function log_index_reconciled($marked, $ghost_ids) {
        if ((!empty($ghost_ids) || $marked > 0) && file_exists(NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE)) {
            require_once NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE;
            /* translators: 1: number of unpublished products queued for removal, 2: number of deleted products queued for removal */
            $reconcile_msg = __('Index reconciled: %1$d unpublished and %2$d deleted products queued for removal from Neuroon', 'neuroon-search');
            Neuroon_Activity_Logger::log(
                'index_reconciled',
                sprintf($reconcile_msg, $marked, count($ghost_ids)),
                array(
                    'unpublished' => $marked,
                    'ghosts' => count($ghost_ids),
                    'mensaje_autogenerado' => true,
                ),
                'info'
            );
        }
    }

    private static function should_hold_mass_removal($queued_total, $index_total) {
        if ($queued_total <= 0) {
            return false;
        }
        if (!class_exists('Neuroon_Auto_Sync_Manager')
            && file_exists(NEUROON_PLUGIN_DIR . self::AUTO_SYNC_MANAGER_FILE)) {
            require_once NEUROON_PLUGIN_DIR . self::AUTO_SYNC_MANAGER_FILE;
        }
        if (!class_exists('Neuroon_Auto_Sync_Manager')) {
            return false;
        }
        return Neuroon_Auto_Sync_Manager::should_hold_stale_removal($queued_total, $index_total);
    }

    private static function log_mass_removal_hold($held_total) {
        if (!file_exists(NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE)) {
            return;
        }
        require_once NEUROON_PLUGIN_DIR . self::ACTIVITY_LOGGER_FILE;
        /* translators: %d: number of products queued for removal from the Neuroon index */
        $held_msg = __('Removal held: %d products are queued to leave the search index, more than the safety threshold allows. Nothing was removed. Review them from the Products tab.', 'neuroon-search');
        Neuroon_Activity_Logger::log(
            'index_reconciled',
            sprintf($held_msg, $held_total),
            array(
                'held' => $held_total,
                'mensaje_autogenerado' => true,
            ),
            'warning'
        );
    }

    public static function stamp_error_message($error) {
        $message = $error->get_error_message();
        $data = $error->get_error_data();
        $answer = is_array($data) && isset($data['data']) ? $data['data'] : null;
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 0;
        $tag = (404 === $status && self::is_gem_missing_answer($answer)) ? null : self::error_tag($error, $data);

        return null === $tag ? $message : '[neuroon:' . $tag . '] ' . $message;
    }

    private static function error_tag($error, $data) {
        if ($error->get_error_code() === 'plan_full') {
            return 'quota';
        }

        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 0;
        $tags = array(
            402 => 'quota',
            429 => 'rate_limited',
            401 => 'reconnect',
            403 => 'reconnect',
            404 => 'reconnect',
        );

        return $tags[$status] ?? null;
    }

    private static function guard_lock_against_fatal() {
        self::$lock_owner_run_alive = true;
        if (self::$shutdown_guard_registered) {
            return;
        }
        self::$shutdown_guard_registered = true;
        register_shutdown_function(array(__CLASS__, 'release_lock_if_run_died'));
    }

    public static function release_lock_if_run_died() {
        if (!self::$lock_owner_run_alive) {
            return false;
        }
        self::$lock_owner_run_alive = false;
        Neuroon_Product_Sync_DB::recover_stuck_syncing(0);
        Neuroon_Product_Sync_DB::release_process_lock('sync');
        neuroon_log('Neuroon: the run died while holding the sync lock; lock released and claimed products returned to the queue');
        return true;
    }

    private static function is_on_sale_again($product_id) {
        $product = wc_get_product($product_id);
        if (!$product || $product->get_status() !== 'publish') {
            return false;
        }
        $parent_id = (int) $product->get_parent_id();
        if ($parent_id === 0) {
            return true;
        }
        return get_post_status($parent_id) === 'publish';
    }

    private static function retire_sync_row($product_id) {
        if (get_post($product_id)) {
            Neuroon_Product_Sync_DB::update_status($product_id, 'NOT_SYNCED');
            Neuroon_Product_Sync_DB::clear_last_synced_at($product_id);
            return;
        }
        Neuroon_Product_Sync_DB::delete_product($product_id);
    }

    /**
     * Get count of products that can be selected (respecting quota)
     */
    public static function get_selectable_count() {
        $shop_info = self::get_shop_info();

        if (is_wp_error($shop_info)) {
            return 0;
        }

        $max_products = isset($shop_info['maxProducts']) ? $shop_info['maxProducts'] : 0;
        $current_products = isset($shop_info['productsCount']) ? $shop_info['productsCount'] : 0;

        if ($max_products === -1) {
            return PHP_INT_MAX; // Unlimited
        }

        return max(0, $max_products - $current_products);
    }

    /**
     * Invalidate drift cache for synced products.
     *
     * When products are successfully synced to Neuroon API, their drift cache
     * should be invalidated to ensure next drift detection uses fresh data.
     *
     * @param array $external_ids Array of product external IDs (strings)
     */
    private static function invalidate_drift_cache($external_ids) {
        if (empty($external_ids)) {
            return;
        }

        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');
        $verified = get_option('neuroon_verified', false);

        if (empty($api_key) || empty($shop_id) || !$verified) {
            return;
        }

        try {
            $drift_detector = new Neuroon_Drift_Detector_Facade($shop_id, $api_key);
            $invalidated = $drift_detector->invalidate_cache($external_ids);

            if ($invalidated > 0 && defined('WP_DEBUG') && WP_DEBUG) {
                neuroon_log("Neuroon: Invalidated drift cache for {$invalidated} products after sync");
            }
        } catch (Exception $e) {
            neuroon_log('Neuroon: Failed to invalidate drift cache: ' . $e->getMessage());
        }
    }

    /**
     * Auto-retry failed products (called by cron job)
     * Only retries products with retry_count < 3 and last_retry_at > 5 minutes ago
     *
     * Note: retry_count is incremented by update_status('ERROR') when sync fails,
     * so we don't need to increment it here before attempting.
     *
     * @return array Stats with retried and fixed products
     */
    public static function auto_retry_failed_products() {
        global $wpdb;

        if (get_transient('neuroon_autosync_circuit_open')) {
            return array(
                'retried' => 0,
                'fixed' => 0,
                'still_failing' => 0,
                'paused' => true,
            );
        }

        // Prioritize products with has_changes=1 (user modified while in ERROR state)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- background cron over plugin-owned table; not suitable for object cache
        $products_to_retry = $wpdb->get_results(
            "SELECT product_id, retry_count, has_changes, error_message
             FROM {$wpdb->prefix}neuroon_product_sync
             WHERE status = 'ERROR'
             AND retry_count < 3
             AND (
                 last_retry_at IS NULL
                 OR last_retry_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
             )
             ORDER BY has_changes DESC, (last_retry_at IS NULL) DESC, last_retry_at ASC
             LIMIT 50"
        );

        if (empty($products_to_retry)) {
            return array(
                'retried' => 0,
                'fixed' => 0,
                'still_failing' => 0
            );
        }

        $product_ids = array_map(function($row) {
            return $row->product_id;
        }, $products_to_retry);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            neuroon_log(sprintf(
                'Neuroon: Auto-retry starting for %d products (IDs: %s)',
                count($product_ids),
                implode(', ', array_slice($product_ids, 0, 10)) . (count($product_ids) > 10 ? '...' : '')
            ));
        }

        self::queue_products($product_ids);
        $stats = self::sync_pending_products(1, false, $product_ids);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            neuroon_log(sprintf(
                'Neuroon: Auto-retry completed - %d succeeded, %d failed',
                $stats['products_synced'],
                $stats['products_failed']
            ));
        }

        return array(
            'retried' => count($product_ids),
            'fixed' => $stats['products_synced'],
            'still_failing' => $stats['products_failed'],
            'indexed' => $stats['products_indexed'],
            'updated' => $stats['products_updated']
        );
    }

    /**
     * Get products that have exceeded max retry attempts (for admin notification)
     *
     * @return array Array of product info with persistent failures
     */
    public static function get_permanently_failed_products() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin notice query over plugin-owned table joined with posts; results are session-scoped
        return $wpdb->get_results(
            "SELECT
                s.product_id,
                p.post_title,
                s.error_message,
                s.retry_count,
                s.last_retry_at
             FROM {$wpdb->prefix}neuroon_product_sync s
             INNER JOIN {$wpdb->prefix}posts p ON s.product_id = p.ID
             WHERE s.status = 'ERROR'
             AND s.retry_count >= 3
             ORDER BY s.last_retry_at DESC
             LIMIT 20"
        );
    }

    /**
     * Count permanently failed products (retry_count >= 3)
     *
     * @return int Number of permanently failed products
     */
    public static function get_permanently_failed_count() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin badge counter over plugin-owned table; refreshed on each page load
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}neuroon_product_sync WHERE status = 'ERROR' AND retry_count >= 3"
        );
    }
}
