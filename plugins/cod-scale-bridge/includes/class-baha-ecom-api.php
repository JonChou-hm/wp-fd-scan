<?php

/**
 * COD Scale Bridge - API Client
 *
 * Handles all communication with the COD Scale Laravel SaaS API.
 * Uses wp_remote_post/wp_remote_get for safe HTTP requests.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Api
{
    const CHECKOUT_SCHEMA_TRANSIENT = 'baha_checkout_schema';

    const CHECKOUT_SCHEMA_CACHE_VERSION = 'v4';

    const CHECKOUT_SCHEMA_CACHE_TTL = 60;

    const CHECKOUT_SCHEMA_STALE_CACHE_TTL = 86400;

    /**
     * Last checkout schema fetch details for admin-only runtime debugging.
     *
     * @var array
     */
    private static $last_checkout_schema_debug = [];

    /**
     * Get the configured API base URL (trimmed, no trailing slash).
     *
     * The user enters the full API prefix, e.g. http://127.0.0.1:8080/api/v1
     * Endpoints are appended directly: /health, /orders, etc.
     *
     * @return string
     */
    public static function get_base_url()
    {
        $configured = self::normalize_base_url(get_option('baha_ecom_api_url', ''));

        if ($configured !== '') {
            return $configured;
        }

        $default = defined('BAHA_ECOM_DEFAULT_API_URL')
            ? BAHA_ECOM_DEFAULT_API_URL
            : 'https://app.codscale.io/api/v1';

        if (function_exists('apply_filters')) {
            $default = apply_filters('baha_ecom_default_api_url', $default);
        }

        return self::normalize_base_url($default);
    }

    /**
     * Normalize a merchant-entered API URL without accepting non-HTTP schemes.
     *
     * @param  string  $base_url
     * @return string
     */
    public static function normalize_base_url($base_url)
    {
        $base_url = esc_url_raw(trim((string) $base_url));

        if ($base_url === '') {
            return '';
        }

        $parts = wp_parse_url($base_url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return '';
        }

        $host = (string) $parts['host'];

        if (strpos($host, ':') !== false && strpos($host, '[') !== 0) {
            $host = '['.$host.']';
        }

        $port = isset($parts['port']) ? ':'.absint($parts['port']) : '';
        $path = isset($parts['path']) ? '/'.trim((string) $parts['path'], '/') : '';
        $base_url = untrailingslashit($scheme.'://'.$host.$port.$path);

        // Normalize common admin input mistakes like saving a concrete endpoint.
        return preg_replace('#/(health|orders|checkout/schema|products/bulk-sync)$#i', '', $base_url) ?: '';
    }

    /**
     * Build a full endpoint URL from the base URL + a path.
     *
     * @param  string  $path  Endpoint path, e.g. '/health' or '/orders'.
     * @return string Full URL.
     */
    public static function build_url($path)
    {
        return self::get_base_url().'/'.ltrim($path, '/');
    }

    /**
     * Exchange a short, expiring COD Scale code for this site's complete
     * connection package. The returned secrets are persisted only by the
     * settings handler and are never rendered back into the admin page.
     *
     * @param  string  $pairing_code
     * @return array
     */
    public static function redeem_pairing_code($pairing_code)
    {
        $site_url = function_exists('home_url') ? (string) home_url('/') : '';
        $response = wp_remote_post(
            self::build_url('bridge/pair'),
            [
                'timeout' => 20,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                'body' => wp_json_encode([
                    'pairing_code' => trim((string) $pairing_code),
                    'site_url' => $site_url,
                ]),
            ]
        );

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => __('COD Scale could not be reached. Check the site connection and try again.', 'cod-scale-bridge'),
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $package = is_array($body) ? ($body['data']['connection_package'] ?? null) : null;

        if ($code === 201 && ! empty($body['success']) && is_array($package)) {
            return [
                'success' => true,
                'connection_package' => $package,
            ];
        }

        $message = is_array($body)
            ? ($body['errors']['pairing_code'][0] ?? $body['errors']['site_url'][0] ?? $body['message'] ?? null)
            : null;

        return [
            'success' => false,
            'message' => is_string($message) && $message !== ''
                ? wp_strip_all_tags($message)
                : __('The connection code is invalid or expired. Generate a fresh code in COD Scale.', 'cod-scale-bridge'),
        ];
    }

    /**
     * Get the configured API key.
     *
     * @return string
     */
    public static function get_api_key()
    {
        return trim(get_option('baha_ecom_api_key', ''));
    }

    /**
     * Check if the plugin is properly configured.
     *
     * @return bool
     */
    public static function is_configured()
    {
        return ! empty(self::get_base_url()) && ! empty(self::get_api_key());
    }

    /**
     * Proxy a customer checkout request without exposing the merchant API key.
     *
     * @param  string  $method  HTTP method.
     * @param  string  $path  Laravel checkout endpoint path.
     * @param  array  $payload  Sanitized customer payload.
     * @param  array  $files  Uploaded file parameters.
     * @return array
     */
    public static function proxy_checkout_request($method, $path, $payload = [], $files = [])
    {
        if (! self::is_configured()) {
            return [
                'status' => 503,
                'body' => ['success' => false, 'message' => __('Checkout is temporarily unavailable.', 'cod-scale-bridge')],
            ];
        }

        $method = strtoupper((string) $method);
        $url = self::build_url($path);
        $headers = [
            'Accept' => 'application/json',
            'X-BAHA-API-KEY' => self::get_api_key(),
        ];
        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => $headers,
        ];

        if ($method === 'GET') {
            $url = add_query_arg(is_array($payload) ? $payload : [], $url);
        } elseif (! empty($files)) {
            $multipart = self::checkout_multipart_body(is_array($payload) ? $payload : [], $files);
            $args['headers']['Content-Type'] = 'multipart/form-data; boundary='.$multipart['boundary'];
            $args['body'] = $multipart['body'];
        } else {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode(is_array($payload) ? $payload : []);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            return [
                'status' => 502,
                'body' => ['success' => false, 'message' => __('The checkout service could not be reached. Please try again.', 'cod-scale-bridge')],
            ];
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        return [
            'status' => $status > 0 ? $status : 502,
            'body' => is_array($body) ? $body : ['success' => false, 'message' => __('Invalid checkout service response.', 'cod-scale-bridge')],
        ];
    }

    /** Historical replication is not shopper checkout creation. */
    public static function import_native_order($snapshot)
    {
        return self::proxy_checkout_request('POST', 'bridge/orders/import', $snapshot);
    }

    /** @return array{boundary: string, body: string} */
    private static function checkout_multipart_body($payload, $files)
    {
        $boundary = 'baha-'.wp_generate_password(32, false, false);
        $eol = "\r\n";
        $body = '';

        foreach ($payload as $key => $value) {
            $body .= '--'.$boundary.$eol;
            $body .= 'Content-Disposition: form-data; name="'.sanitize_key((string) $key).'"'.$eol.$eol;
            $body .= (is_array($value) || is_object($value) ? wp_json_encode($value) : (string) $value).$eol;
        }

        foreach ($files as $field => $entries) {
            if (isset($entries['tmp_name']) && is_array($entries['tmp_name'])) {
                $expanded = [];
                foreach ($entries['tmp_name'] as $index => $tmp_name) {
                    $expanded[] = [
                        'tmp_name' => $tmp_name,
                        'name' => $entries['name'][$index] ?? 'upload',
                        'type' => $entries['type'][$index] ?? 'application/octet-stream',
                    ];
                }
                $entries = $expanded;
            } else {
                $entries = isset($entries['tmp_name']) ? [$entries] : (array) $entries;
            }

            foreach ($entries as $entry) {
                if (! is_array($entry) || empty($entry['tmp_name']) || ! is_readable($entry['tmp_name'])) {
                    continue;
                }

                $name = sanitize_file_name((string) ($entry['name'] ?? 'upload'));
                $type = sanitize_mime_type((string) ($entry['type'] ?? 'application/octet-stream'));
                $body .= '--'.$boundary.$eol;
                $body .= 'Content-Disposition: form-data; name="'.esc_attr((string) $field).'"; filename="'.$name.'"'.$eol;
                $body .= 'Content-Type: '.$type.$eol.$eol;
                $body .= file_get_contents($entry['tmp_name']).$eol; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            }
        }

        $body .= '--'.$boundary.'--'.$eol;

        return ['boundary' => $boundary, 'body' => $body];
    }

    /**
     * Test the connection to the COD Scale API.
     *
     * Sends a public health check, then validates the configured API key against
     * the checkout schema endpoint so store mapping issues are caught early.
     *
     * @return array { success: bool, message: string, debug_url?: string }
     */
    public static function test_connection()
    {
        $base_url = self::get_base_url();

        if (empty($base_url)) {
            return [
                'success' => false,
                'message' => __('API Base URL is not configured.', 'cod-scale-bridge'),
            ];
        }

        if (self::get_api_key() === '') {
            return [
                'success' => false,
                'message' => __('Store connection key is missing.', 'cod-scale-bridge'),
            ];
        }

        $health_url = self::build_url('health');
        $schema_url = self::build_url('checkout/schema');

        $response = wp_remote_get(
            $health_url,
            [
                'timeout' => 15,
                'headers' => [
                    'Accept' => 'application/json',
                ],
            ]
        );

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => sprintf(
                    /* translators: %s: error message */
                    __('Connection failed: %s', 'cod-scale-bridge'),
                    $response->get_error_message()
                ),
                'debug_url' => $health_url,
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['status']) && $body['status'] === 'ok') {
            $api_key = self::get_api_key();

            $auth_response = wp_remote_get(
                $schema_url,
                [
                    'timeout' => 15,
                    'headers' => [
                        'Accept' => 'application/json',
                        'X-BAHA-API-KEY' => $api_key,
                    ],
                ]
            );

            if (is_wp_error($auth_response)) {
                return [
                    'success' => false,
                    'message' => sprintf(
                        /* translators: %s: error message */
                        __('API is reachable, but authenticated schema check failed: %s', 'cod-scale-bridge'),
                        $auth_response->get_error_message()
                    ),
                    'debug_url' => $schema_url,
                ];
            }

            $auth_code = wp_remote_retrieve_response_code($auth_response);
            $auth_body = json_decode(wp_remote_retrieve_body($auth_response), true);

            if ($auth_code === 200 && is_array($auth_body) && ! empty($auth_body['success'])) {
                $heartbeat = self::report_bridge_heartbeat('connection_test');

                if (empty($heartbeat['success'])) {
                    return $heartbeat;
                }

                return [
                    'success' => true,
                    'message' => __('Connection successful! API key, store mapping, and bridge heartbeat are verified.', 'cod-scale-bridge'),
                    'debug_url' => $schema_url,
                ];
            }

            if (in_array($auth_code, [401, 403], true)) {
                return [
                    'success' => false,
                    'message' => __('API is reachable, but the API key was rejected. Regenerate the key in COD Scale and save it again.', 'cod-scale-bridge'),
                    'debug_url' => $schema_url,
                ];
            }

            return [
                'success' => false,
                'message' => sprintf(
                    /* translators: %d: HTTP status code */
                    __('API is reachable, but the authenticated store mapping check returned HTTP %d.', 'cod-scale-bridge'),
                    $auth_code
                ),
                'debug_url' => $schema_url,
            ];
        }

        return [
            'success' => false,
            'message' => sprintf(
                /* translators: %d: HTTP status code */
                __('Unexpected response (HTTP %d). Please check the API URL.', 'cod-scale-bridge'),
                $code
            ),
            'debug_url' => $health_url,
        ];
    }

    /**
     * Report an authenticated, store-scoped bridge heartbeat.
     *
     * @param  string  $event
     * @return array { success: bool, message: string, debug_url?: string }
     */
    public static function report_bridge_heartbeat($event = 'connection_test')
    {
        $heartbeat_url = self::build_url('bridge/heartbeat');
        $api_key = self::get_api_key();
        $woocommerce_version = defined('WC_VERSION') ? (string) WC_VERSION : '';
        $site_url = function_exists('home_url') ? (string) home_url('/') : '';
        $wordpress_version = function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '';
        $plugin_version = defined('BAHA_ECOM_BRIDGE_VERSION') ? (string) BAHA_ECOM_BRIDGE_VERSION : 'unknown';
        $payload = array_filter(
            [
                'event' => sanitize_key((string) $event),
                'plugin_version' => $plugin_version,
                'wordpress_version' => $wordpress_version,
                'woocommerce_version' => $woocommerce_version,
                'site_url' => $site_url,
            ],
            static fn ($value) => $value !== ''
        );

        // Report actual WooCommerce settings, never infer destinations from
        // the COD Scale workspace or the store's billing address.
        if (class_exists('Baha_Ecom_Catalog_Worker')) {
            $payload['catalog_sync'] = Baha_Ecom_Catalog_Worker::health();
        }
        if (class_exists('Baha_Ecom_Native_Order_Worker')) {
            $payload['native_order_sync'] = Baha_Ecom_Native_Order_Worker::health();
        }
        if (function_exists('WC') && is_object(WC()) && isset(WC()->countries)
            && is_callable([WC()->countries, 'get_shipping_countries'])
            && is_callable([WC()->countries, 'get_allowed_countries'])) {
            $base_location = function_exists('wc_get_base_location') ? wc_get_base_location() : [];
            $shipping = WC()->countries->get_shipping_countries();
            $selling = WC()->countries->get_allowed_countries();
            if (is_array($shipping) && is_array($selling)) {
                $payload['country_configuration'] = [
                    'home_country_code' => (string) ($base_location['country'] ?? ''),
                    'currency_code' => function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '',
                    'shipping_country_codes' => array_values(array_filter(array_keys($shipping), static fn ($code) => is_string($code) && preg_match('/^[A-Z]{2}$/D', $code))),
                    'selling_country_codes' => array_values(array_filter(array_keys($selling), static fn ($code) => is_string($code) && preg_match('/^[A-Z]{2}$/D', $code))),
                ];
            }
        }

        $response = wp_remote_post(
            $heartbeat_url,
            [
                'timeout' => 15,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'X-BAHA-API-KEY' => $api_key,
                ],
                'body' => wp_json_encode($payload),
            ]
        );

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => __('The API key is valid, but COD Scale could not record the bridge verification. Try again.', 'cod-scale-bridge'),
                'debug_url' => $heartbeat_url,
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && is_array($body) && ! empty($body['success'])) {
            return [
                'success' => true,
                'message' => __('Bridge heartbeat recorded.', 'cod-scale-bridge'),
                'debug_url' => $heartbeat_url,
            ];
        }

        if ($code === 422 && is_array($body) && ($body['error_code'] ?? '') === 'store_scoped_api_key_required') {
            return [
                'success' => false,
                'message' => __('This key is not linked to a store. Generate a store-scoped key in COD Scale and save it here.', 'cod-scale-bridge'),
                'debug_url' => $heartbeat_url,
            ];
        }

        return [
            'success' => false,
            'message' => sprintf(
                /* translators: %d: HTTP status code */
                __('The API key is valid, but bridge verification returned HTTP %d.', 'cod-scale-bridge'),
                $code
            ),
            'debug_url' => $heartbeat_url,
        ];
    }

    /**
     * Request a short-lived one-time SaaS dashboard SSO URL.
     *
     * The API key identifies the tenant while the separate embed credential
     * signs this request for the bound dashboard user.
     *
     * @param  array  $context
     * @return array { success: bool, sso_url?: string, expires_at?: string, message?: string }
     */
    public static function create_dashboard_sso_url($context = [])
    {
        $base_url = self::get_base_url();
        $api_key = self::get_api_key();

        if (empty($base_url) || empty($api_key)) {
            return [
                'success' => false,
                'message' => __('Plugin is not configured. Save the API URL and key first.', 'cod-scale-bridge'),
            ];
        }

        if (! Baha_Ecom_Embed_Signer::is_configured()) {
            return [
                'success' => false,
                'message' => __('Secure dashboard sign-in is not configured. Generate a new one-time WordPress connection code in COD Scale and paste it into Bridge Settings.', 'cod-scale-bridge'),
            ];
        }

        $credential_id = Baha_Ecom_Embed_Signer::credential_id();
        $private_jwk = Baha_Ecom_Embed_Signer::private_jwk();
        $credential_package = json_decode($private_jwk, true);
        $tenant_user_id = is_array($credential_package) ? trim((string) ($credential_package['tenant_user_id'] ?? '')) : '';

        if (! is_array($credential_package)
            || ($credential_package['credential_id'] ?? '') !== $credential_id
            || ($credential_package['adapter'] ?? '') !== 'wordpress'
            || ! preg_match('/^[1-9][0-9]*$/', $tenant_user_id)) {
            return [
                'success' => false,
                'message' => __('The saved dashboard sign-in credential is invalid. Generate and paste a new one-time WordPress connection code.', 'cod-scale-bridge'),
            ];
        }

        $payload = [
            'tenant_user_id' => $tenant_user_id,
            'issued_at' => time(),
            'nonce' => Baha_Ecom_Embed_Signer::generate_nonce(),
            'adapter' => 'wordpress',
            'adapter_context' => [
                'embedded' => ! empty($context['embedded']),
                'site_url' => home_url('/'),
            ],
        ];
        $raw_body = wp_json_encode($payload);

        if (! is_string($raw_body) || $raw_body === '') {
            return [
                'success' => false,
                'message' => __('Could not prepare a secure dashboard sign-in request. Please try again.', 'cod-scale-bridge'),
            ];
        }

        $envelope = Baha_Ecom_Embed_Signer::build_envelope(
            'POST',
            '/api/v1/bridge/sso-token',
            $credential_id,
            $raw_body
        );
        $signature = Baha_Ecom_Embed_Signer::sign($envelope, $private_jwk);

        if ($signature === null) {
            return [
                'success' => false,
                'message' => __('The saved dashboard sign-in credential cannot be used. Generate and paste a new one-time WordPress connection code.', 'cod-scale-bridge'),
            ];
        }

        $response = wp_remote_post(
            self::build_url('bridge/sso-token'),
            [
                'timeout' => 15,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-BAHA-API-KEY' => $api_key,
                    'X-BAHA-EMBED-CREDENTIAL-ID' => $credential_id,
                    'X-BAHA-EMBED-SIGNATURE' => $signature,
                ],
                'body' => $raw_body,
            ]
        );

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => sprintf(
                    /* translators: %s: error message */
                    __('Could not create secure dashboard sign-in link: %s', 'cod-scale-bridge'),
                    $response->get_error_message()
                ),
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $sso_url = is_array($body) ? (string) ($body['data']['sso_url'] ?? '') : '';

        if (in_array($code, [200, 201], true) && is_array($body) && ! empty($body['success']) && $sso_url !== '') {
            return [
                'success' => true,
                'sso_url' => esc_url_raw($sso_url),
                'expires_at' => sanitize_text_field((string) ($body['data']['expires_at'] ?? '')),
            ];
        }

        if (in_array($code, [401, 403], true)) {
            return [
                'success' => false,
                'message' => __('Secure dashboard sign-in could not be verified. Generate and paste a new one-time WordPress connection code.', 'cod-scale-bridge'),
            ];
        }

        return [
            'success' => false,
            'message' => sprintf(
                /* translators: %d: HTTP status code */
                __('Dashboard sign-in link request returned HTTP %d. Open COD Scale and sign in normally.', 'cod-scale-bridge'),
                $code
            ),
        ];
    }

    /**
     * Fetch the SaaS-owned checkout render schema.
     *
     * GET /api/v1/checkout/schema with X-BAHA-API-KEY header.
     *
     * @return array|null Parsed schema response, or null when unavailable.
     */
    public static function get_checkout_schema($context = [])
    {
        $context = self::sanitize_checkout_schema_context($context);
        $cache_key = self::checkout_schema_cache_key($context);
        $cached = get_transient($cache_key);

        self::$last_checkout_schema_debug = [
            'cache_key' => $cache_key,
            'cache_hit' => is_array($cached),
            'request_url' => add_query_arg($context, self::build_url('checkout/schema')),
            'context' => $context,
        ];

        if (is_array($cached)) {
            return $cached;
        }

        $base_url = self::get_base_url();
        $api_key = self::get_api_key();

        if (empty($base_url) || empty($api_key)) {
            self::$last_checkout_schema_debug['error'] = 'missing_api_configuration';

            return null;
        }

        $response = wp_remote_get(
            add_query_arg($context, self::build_url('checkout/schema')),
            [
                'timeout' => 15,
                'headers' => [
                    'Accept' => 'application/json',
                    'X-BAHA-API-KEY' => $api_key,
                ],
            ]
        );

        if (is_wp_error($response)) {
            self::log_checkout_schema_error($response->get_error_message());

            return self::stale_checkout_schema_or_null($cache_key);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && is_array($body) && isset($body['success']) && $body['success'] === true) {
            set_transient($cache_key, $body, self::CHECKOUT_SCHEMA_CACHE_TTL);
            set_transient(self::stale_checkout_schema_cache_key($cache_key), $body, self::CHECKOUT_SCHEMA_STALE_CACHE_TTL);
            self::$last_checkout_schema_debug['response_code'] = $code;
            self::$last_checkout_schema_debug['product_resolved'] = ! empty($body['data']['checkout']['product']);
            self::$last_checkout_schema_debug['fallback_reason'] = $body['data']['checkout']['fallback_reason'] ?? null;

            return $body;
        }

        self::log_checkout_schema_error(sprintf('Unexpected schema response HTTP %d.', $code));
        self::$last_checkout_schema_debug['response_code'] = $code;
        self::$last_checkout_schema_debug['error'] = 'unexpected_schema_response';

        return self::stale_checkout_schema_or_null($cache_key);
    }

    /**
     * Return the last checkout schema fetch debug details.
     *
     * @return array
     */
    public static function get_last_checkout_schema_debug()
    {
        return self::$last_checkout_schema_debug;
    }

    /**
     * Clear every context-specific checkout schema transient.
     */
    public static function clear_checkout_schema_cache()
    {
        global $wpdb;

        delete_transient(self::CHECKOUT_SCHEMA_TRANSIENT);

        if (! isset($wpdb)) {
            return;
        }

        $prefix = '_transient_'.self::CHECKOUT_SCHEMA_TRANSIENT;
        $timeout_prefix = '_transient_timeout_'.self::CHECKOUT_SCHEMA_TRANSIENT;

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like($prefix).'%',
                $wpdb->esc_like($timeout_prefix).'%'
            )
        );
    }

    /**
     * Keep only supported product-context query keys for checkout schema calls.
     *
     * @param  array  $context
     * @return array
     */
    private static function sanitize_checkout_schema_context($context)
    {
        if (! is_array($context)) {
            return [];
        }

        $allowed = [
            'connected_store_id',
            'placement_mode',
            'baha_product_id',
            'baha_product_variant_id',
            'external_product_id',
            'external_variant_id',
        ];
        $sanitized = [];

        foreach ($allowed as $key) {
            if (! isset($context[$key]) || $context[$key] === '') {
                continue;
            }

            $sanitized[$key] = sanitize_text_field((string) $context[$key]);
        }

        ksort($sanitized);

        return $sanitized;
    }

    /**
     * Build separate transient keys for settings-only and product-specific schemas.
     *
     * @param  array  $context
     * @return string
     */
    private static function checkout_schema_cache_key($context)
    {
        $identity = [
            'version' => self::CHECKOUT_SCHEMA_CACHE_VERSION,
            'base_url_hash' => md5(self::get_base_url()),
            'api_key_hash' => md5(self::get_api_key()),
            'context' => $context,
        ];

        return self::CHECKOUT_SCHEMA_TRANSIENT.'_'.md5(wp_json_encode($identity));
    }

    /**
     * Return a cached checkout schema if one is available.
     *
     * @return array|null
     */
    private static function stale_checkout_schema_cache_key($cache_key)
    {
        return $cache_key.'_stale';
    }

    /**
     * Return the last known good schema after a temporary API failure.
     *
     * @return array|null
     */
    private static function stale_checkout_schema_or_null($cache_key)
    {
        $cached = get_transient(self::stale_checkout_schema_cache_key($cache_key));

        if (is_array($cached)) {
            self::$last_checkout_schema_debug['stale_cache_hit'] = true;
        }

        return is_array($cached) ? $cached : null;
    }

    /**
     * Log schema fetch issues only when WordPress debugging is enabled.
     *
     * @param  string  $message
     */
    private static function log_checkout_schema_error($message)
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[COD Scale Bridge] Checkout schema fetch failed: '.$message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Submit an order to the COD Scale API.
     *
     * POST /api/v1/orders with X-BAHA-API-KEY header.
     *
     * @param  array  $payload  Order data matching the Laravel endpoint's expected format.
     * @param  string  $idempotency_key  Stable submission key used to prevent duplicate orders.
     * @param  array  $files  Optional validated WordPress upload arrays. When
     *                        present, the compatibility endpoint stores the
     *                        actual bytes on COD Scale's private attachment disk.
     * @return array { success: bool, message: string, data?: array }
     */
    public static function create_order($payload, $idempotency_key = '', $files = [])
    {
        $base_url = self::get_base_url();
        $api_key = self::get_api_key();

        if (empty($base_url) || empty($api_key)) {
            return [
                'success' => false,
                'message' => __('Plugin is not configured. Please set the API URL and key in COD Scale > Bridge Settings.', 'cod-scale-bridge'),
            ];
        }

        $headers = [
            'Accept' => 'application/json',
            'X-BAHA-API-KEY' => $api_key,
        ];

        if (! empty($idempotency_key)) {
            $headers['Idempotency-Key'] = $idempotency_key;
        }

        $endpoint = 'orders';
        $body = wp_json_encode($payload);
        if (! empty($files)) {
            $endpoint = 'orders/create';
            $payload['idempotency_key'] = $idempotency_key;
            $multipart = self::checkout_multipart_body($payload, $files);
            $headers['Content-Type'] = 'multipart/form-data; boundary='.$multipart['boundary'];
            $body = $multipart['body'];
        } else {
            $headers['Content-Type'] = 'application/json';
        }

        $response = wp_remote_post(self::build_url($endpoint), [
            'timeout' => 30,
            'headers' => $headers,
            'body' => $body,
        ]);

        if (is_wp_error($response)) {
            self::log_order_error($response->get_error_message());

            return [
                'success' => false,
                'message' => __('Your order was not confirmed. Please check your connection and try again.', 'cod-scale-bridge'),
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (in_array($code, [200, 201], true) && isset($body['success']) && $body['success'] === true) {
            return [
                'success' => true,
                'message' => sprintf(
                    /* translators: %d: order ID */
                    __('Order #%d created successfully!', 'cod-scale-bridge'),
                    $body['data']['order_id'] ?? 0
                ),
                'data' => $body['data'] ?? [],
            ];
        }

        // Handle validation/product availability errors (422)
        if ($code === 422 && is_array($body) && isset($body['error_code'])) {
            $safe_messages = [
                'phone_invalid' => __('Please enter a valid Algerian mobile phone number.', 'cod-scale-bridge'),
                'checkout_product_not_found' => __('This product is not available right now. Please refresh and try again.', 'cod-scale-bridge'),
                'checkout_product_not_visible' => __('This product is not available right now. Please contact the store owner.', 'cod-scale-bridge'),
                'checkout_variant_not_found' => __('Please choose an available product option.', 'cod-scale-bridge'),
                'checkout_variant_not_visible' => __('The selected product option is not available right now.', 'cod-scale-bridge'),
                'product_price_unavailable' => __('This product price is not available right now. Please contact the store owner.', 'cod-scale-bridge'),
            ];

            return [
                'success' => false,
                'message' => $safe_messages[$body['error_code']] ?? __('Please check the form and try again.', 'cod-scale-bridge'),
                'data' => $body['data'] ?? [],
            ];
        }

        if ($code === 422 && isset($body['errors'])) {
            return [
                'success' => false,
                'message' => __('Please check the form and try again.', 'cod-scale-bridge'),
            ];
        }

        if ($code === 409 && is_array($body) && ($body['error_code'] ?? '') === 'product_price_changed') {
            return [
                'success' => false,
                'message' => __('The product price changed. Please refresh the page and review the total before ordering.', 'cod-scale-bridge'),
                'data' => $body['data'] ?? [],
            ];
        }

        if ($code === 403 && is_array($body) && ($body['error_code'] ?? '') === 'fraud_blocked') {
            return [
                'success' => false,
                'message' => __('We could not accept this order. Please contact the store owner.', 'cod-scale-bridge'),
                'data' => $body['data'] ?? [],
            ];
        }

        if ($code === 403) {
            return [
                'success' => false,
                'message' => __('Checkout is temporarily unavailable. Please contact the store owner.', 'cod-scale-bridge'),
            ];
        }

        if ($code === 429) {
            return [
                'success' => false,
                'message' => __('Too many attempts. Please wait a moment and try again.', 'cod-scale-bridge'),
            ];
        }

        // Handle auth errors (401)
        if ($code === 401) {
            return [
                'success' => false,
                'message' => __('Checkout is temporarily unavailable. Please contact the store owner.', 'cod-scale-bridge'),
            ];
        }

        return [
            'success' => false,
            'message' => $code >= 500
                ? __('The checkout service is temporarily unavailable. Please try again shortly.', 'cod-scale-bridge')
                : __('Order submission failed. Please check the form and try again.', 'cod-scale-bridge'),
        ];
    }

    /**
     * Link a locally mirrored WooCommerce order back to its COD Scale order.
     * Checkout remains successful if this bounded reconciliation call fails;
     * the Woo order keeps the COD Scale id in its private metadata for retry.
     */
    public static function link_external_order($order_id, $external_order_id)
    {
        $order_id = absint($order_id);
        $external_order_id = trim((string) $external_order_id);

        if ($order_id < 1 || $external_order_id === '') {
            return ['success' => false, 'reason' => 'invalid_reference'];
        }

        // Keep the WooCommerce resource ID for synchronization, and separately
        // preserve its readable number (including sequential-number plugins).
        $woo_order = function_exists('wc_get_order') ? wc_get_order((int) $external_order_id) : null;
        $order_number = is_object($woo_order) && method_exists($woo_order, 'get_order_number')
            ? (string) $woo_order->get_order_number()
            : $external_order_id;

        $result = self::proxy_checkout_request(
            'PATCH',
            'baha-oms/intake/orders/'.$order_id,
            [
                'external_order_id' => $external_order_id,
                'metadata' => [
                    'external_reference_source' => 'woocommerce_mirror',
                    'wordpress_order_number' => $order_number,
                ],
            ]
        );

        return [
            'success' => (int) ($result['status'] ?? 0) === 200
                && ! empty($result['body']['success']),
            'status' => (int) ($result['status'] ?? 0),
        ];
    }

    /**
     * Project a supported WooCommerce lifecycle state into COD Scale.
     */
    public static function update_external_order_status($order_id, $status, $woocommerce_status = '')
    {
        $order_id = absint($order_id);
        $status = sanitize_key((string) $status);

        if ($order_id < 1 || $status === '') {
            return ['success' => false, 'reason' => 'invalid_status_reference'];
        }

        $result = self::proxy_checkout_request(
            'PATCH',
            'baha-oms/intake/orders/'.$order_id,
            [
                'status' => $status,
                'metadata' => [
                    'status_source' => 'woocommerce',
                    'woocommerce_status' => sanitize_key((string) $woocommerce_status),
                ],
            ]
        );

        return [
            'success' => (int) ($result['status'] ?? 0) === 200
                && ! empty($result['body']['success']),
            'status' => (int) ($result['status'] ?? 0),
        ];
    }

    /** @return array */
    public static function unacknowledged_status_events()
    {
        return self::proxy_checkout_request('GET', 'baha-oms/sync/events', [
            'event_type' => 'order.status_changed',
            'projection_target' => 'wordpress',
            'unacked' => 1,
            'per_page' => 50,
        ]);
    }

    /** @return array */
    public static function acknowledge_status_event($event_id, $woocommerce_order_id)
    {
        $event_id = absint($event_id);

        if ($event_id < 1) {
            return ['status' => 422, 'body' => ['success' => false]];
        }

        return self::proxy_checkout_request(
            'POST',
            'baha-oms/sync/events/'.$event_id.'/ack',
            [
                'consumer' => 'cod-scale-wordpress-bridge',
                'external_ack_id' => 'woocommerce-order-'.absint($woocommerce_order_id),
            ]
        );
    }

    /**
     * Log order submission details only in WordPress debug mode.
     *
     * @param  string  $message
     */
    private static function log_order_error($message)
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[COD Scale Bridge] Order submission failed: '.$message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Sync a batch of normalized products to COD Scale SaaS.
     *
     * @param  array  $payload  Bulk sync payload.
     * @return array { success: bool, message: string, data?: array }
     */
    public static function bulk_sync_products($payload)
    {
        $base_url = self::get_base_url();
        $api_key = self::get_api_key();

        if (empty($base_url) || empty($api_key)) {
            return [
                'success' => false,
                'message' => __('Plugin is not configured. Please set the API URL and key in COD Scale > Bridge Settings.', 'cod-scale-bridge'),
            ];
        }

        $response = wp_remote_post(
            self::build_url('products/bulk-sync'),
            [
                'timeout' => 60,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'X-BAHA-API-KEY' => $api_key,
                ],
                'body' => wp_json_encode($payload),
            ]
        );

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'message' => sprintf(
                    /* translators: %s: error message */
                    __('Failed to sync products: %s', 'cod-scale-bridge'),
                    $response->get_error_message()
                ),
            ];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && is_array($body) && isset($body['success']) && $body['success'] === true) {
            return [
                'success' => true,
                'message' => __('Product sync completed.', 'cod-scale-bridge'),
                'data' => $body['data'] ?? [],
            ];
        }

        if ($code === 207 && is_array($body)) {
            return [
                'success' => false,
                'message' => __('Product sync completed with errors.', 'cod-scale-bridge'),
                'data' => $body['data'] ?? [],
            ];
        }

        if ($code === 422 && isset($body['errors'])) {
            return [
                'success' => false,
                'message' => __('Product sync payload was rejected by COD Scale.', 'cod-scale-bridge'),
                'data' => ['errors' => $body['errors']],
            ];
        }

        return [
            'success' => false,
            'message' => sprintf(
                /* translators: %d: HTTP status code */
                __('Product sync failed (HTTP %d). Please try again.', 'cod-scale-bridge'),
                $code
            ),
            'data' => is_array($body) ? $body : [],
        ];
    }
}
