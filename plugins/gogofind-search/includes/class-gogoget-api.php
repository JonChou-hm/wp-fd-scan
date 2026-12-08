<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * HTTP helpers for GOGO Auth / Platform / public APIs.
 * Never embeds service Basic credentials — uses connect token or merchant API key.
 */
class GogoGet_Api
{
    /** Same-request duplicates of hub reads. */
    private static array $readMemo = [];

    private const READ_TTL = 30;

    /**
     * Drop cached hub reads after a write or disconnect so the next view is fresh.
     */
    public static function forget_read_cache(): void
    {
        self::$readMemo = [];
        $keys = get_option('gogoget_read_keys', []);
        if (is_array($keys)) {
            foreach ($keys as $key) {
                if (is_string($key) && $key !== '') {
                    delete_transient($key);
                }
            }
        }
        delete_option('gogoget_read_keys');
    }

    /**
     * @param callable():array $loader
     */
    private static function cached_read(string $key, callable $loader, int $ttl = self::READ_TTL): array
    {
        if (isset(self::$readMemo[$key]) && is_array(self::$readMemo[$key])) {
            return self::$readMemo[$key];
        }

        if ($ttl > 0) {
            $stored = get_transient($key);
            if (is_array($stored)) {
                self::$readMemo[$key] = $stored;
                return $stored;
            }
        }

        $value = $loader();
        if (!is_array($value)) {
            $value = ['error' => 'Invalid API response.'];
        }
        self::$readMemo[$key] = $value;
        if ($ttl > 0 && !isset($value['error'])) {
            set_transient($key, $value, $ttl);
            $keys = get_option('gogoget_read_keys', []);
            if (!is_array($keys)) {
                $keys = [];
            }
            if (!in_array($key, $keys, true)) {
                $keys[] = $key;
                update_option('gogoget_read_keys', $keys, false);
            }
        }
        return $value;
    }

    public static function get_public_api_key_config(string $api_key): array
    {
        if ($api_key === '') {
            return ['error' => 'Missing API key.'];
        }

        $url = GogoGet_Env::platform_api_origin() . '/public/api-key/key?apiKey=' . rawurlencode($api_key);
        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            return ['error' => 'Unable to fetch API key configuration.', 'status' => $code];
        }

        return is_array($body) ? $body : ['error' => 'Invalid API response.'];
    }

    public static function get_connection_status(): array
    {
        $token = GogoGet_Options::get_connect_token();
        if ($token === '') {
            return ['error' => 'Not connected.', 'linked' => false];
        }

        return self::cached_read('gogoget_read_conn', function () use ($token) {
        $url = GogoGet_Env::auth_api_origin() . '/wordpress/dashboard/status';
        $response = wp_remote_get($url, [
            'timeout' => 15,
            'headers' => [
                'Accept' => 'application/json',
                'X-GOGO-Connect-Token' => $token,
            ],
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message(), 'linked' => false];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($body)) {
            return ['error' => 'Unable to load connection status.', 'linked' => false, 'status' => $code];
        }

        return $body;
        });
    }

    public static function disconnect_remote(): array
    {
        $token = GogoGet_Options::get_connect_token();
        if ($token === '') {
            return ['error' => 'Not connected.'];
        }

        $url = GogoGet_Env::auth_api_origin() . '/wordpress/dashboard/disconnect';
        $response = wp_remote_post($url, [
            'timeout' => 15,
            'headers' => [
                'Accept' => 'application/json',
                'X-GOGO-Connect-Token' => $token,
            ],
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return ['error' => 'Unable to disconnect from ' . GogoGet_Env::brand_name() . '.', 'status' => $code];
        }

        return ['ok' => true];
    }

    public static function get_analytics(int $days = 30): array
    {
        $token = GogoGet_Options::get_connect_token();
        if ($token === '') {
            return ['error' => 'Not connected.'];
        }

        $days = max(1, min(90, $days));
        return self::cached_read('gogoget_read_analytics_' . $days, function () use ($token, $days) {
        $url = add_query_arg(
            ['days' => $days],
            GogoGet_Env::platform_api_origin() . '/wordpress/analytics'
        );

        $response = wp_remote_get($url, [
            'timeout' => 20,
            'headers' => [
                'Accept' => 'application/json',
                'X-GOGO-Connect-Token' => $token,
            ],
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($body)) {
            return ['error' => 'Unable to load analytics.', 'status' => $code];
        }

        return $body;
        });
    }

    /**
     * Compact analytics KPIs for the Overview dashboard teaser.
     *
     * @param int      $days       7, 30, or 90.
     * @param int|null $api_key_id Optional API key scope.
     */
    public static function get_analytics_summary(int $days = 30, ?int $api_key_id = null): array
    {
        $token = GogoGet_Options::get_connect_token();
        if ($token === '') {
            return ['error' => 'Not connected.'];
        }

        $query = ['days' => max(1, min(90, $days))];
        if ($api_key_id !== null && $api_key_id > 0) {
            $query['apiKeyId'] = $api_key_id;
        }

        $cache_key = 'gogoget_read_summary_' . $query['days'] . '_' . (int) $api_key_id;
        return self::cached_read($cache_key, function () use ($token, $query) {
        $url = add_query_arg($query, GogoGet_Env::platform_api_origin() . '/wordpress/analytics/summary');

        $response = wp_remote_get($url, [
            'timeout' => 20,
            'headers' => [
                'Accept' => 'application/json',
                'X-GOGO-Connect-Token' => $token,
            ],
        ]);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300 || !is_array($body)) {
            return ['error' => 'Unable to load analytics summary.', 'status' => $code];
        }

        return $body;
        });
    }

    /**
     * Shared HTTP helper for the `/wordpress/sites-pages/*` facade. Adds the Connect token
     * header, JSON-encodes the body (unless multipart), and normalizes the response into
     * either the decoded payload or an `['error' => ...]` array.
     *
     * @param string $method HTTP method (GET, POST, PUT, DELETE).
     * @param string $path   Path appended to the platform API origin, e.g. '/wordpress/sites-pages'.
     * @param mixed  $body   Associative array to JSON-encode, or a raw `$_FILES`-style array when $is_multipart is true.
     * @return array
     */
    private static function request(string $method, string $path, $body = null, bool $is_multipart = false, int $timeout = 30): array
    {
        if (strtoupper($method) !== 'GET') {
            self::forget_read_cache();
        }

        $token = GogoGet_Options::get_connect_token();
        if ($token === '') {
            return ['error' => 'Not connected.'];
        }

        $args = [
            'method' => $method,
            'timeout' => $timeout,
            'headers' => [
                'Accept' => 'application/json',
                'X-GOGO-Connect-Token' => $token,
            ],
        ];

        if ($is_multipart && is_array($body)) {
            $boundary = wp_generate_password(24, false);
            $args['headers']['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
            $args['body'] = self::build_multipart_body($body, $boundary);
        } elseif ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request(GogoGet_Env::platform_api_origin() . $path, $args);

        if (is_wp_error($response)) {
            return ['error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $raw = wp_remote_retrieve_body($response);
        $decoded = $raw !== '' ? json_decode($raw, true) : null;

        if ($code < 200 || $code >= 300) {
            $message = (is_array($decoded) && !empty($decoded['message']))
                ? (string) $decoded['message']
                : 'Request failed (' . $code . ').';
            return ['error' => $message, 'status' => $code];
        }

        if ($decoded === null) {
            return ['success' => true];
        }

        return $decoded;
    }

    /**
     * Build a multipart/form-data body for a single "file" field from a $_FILES-style array.
     *
     * @param array $file Array with 'name', 'type', and 'tmp_name' keys.
     */
    private static function build_multipart_body(array $file, string $boundary): string
    {
        $filename = isset($file['name']) ? basename((string) $file['name']) : 'upload';
        $mime = !empty($file['type']) ? (string) $file['type'] : 'application/octet-stream';
        $contents = '';
        if (!empty($file['tmp_name']) && is_string($file['tmp_name']) && file_exists($file['tmp_name'])) {
            $contents = (string) file_get_contents($file['tmp_name']);
        }

        $body = '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="file"; filename="' . $filename . '"' . "\r\n";
        $body .= 'Content-Type: ' . $mime . "\r\n\r\n";
        $body .= $contents . "\r\n";
        $body .= '--' . $boundary . "--\r\n";

        return $body;
    }

    public static function list_sites_pages(): array
    {
        return self::cached_read('gogoget_read_sites', function () {
            return self::request('GET', '/wordpress/sites-pages');
        });
    }

    public static function get_compliance_summary(): array
    {
        return self::cached_read('gogoget_read_compliance', function () {
            return self::request('GET', '/wordpress/sites-pages/compliance-summary');
        });
    }

    public static function get_org_setup_details(): array
    {
        return self::request('GET', '/wordpress/sites-pages/org-setup-details');
    }

    public static function create_site(array $request): array
    {
        return self::request('POST', '/wordpress/sites-pages', $request);
    }

    public static function update_site(int $site_id, array $request): array
    {
        return self::request('PUT', '/wordpress/sites-pages/' . $site_id, $request);
    }

    public static function delete_site(int $site_id): array
    {
        return self::request('DELETE', '/wordpress/sites-pages/' . $site_id);
    }

    public static function recrawl_check(int $site_id): array
    {
        return self::request('PUT', '/wordpress/sites-pages/recrawl-check/' . $site_id);
    }

    public static function recrawl(int $site_id): array
    {
        return self::request('PUT', '/wordpress/sites-pages/recrawl/' . $site_id);
    }

    /**
     * @param int[] $page_ids
     */
    public static function activate_pages(int $crawl_site_id, array $page_ids): array
    {
        return self::request('POST', '/wordpress/sites-pages/activate-pages', [
            'crawlSiteId' => $crawl_site_id,
            'activatePageIds' => array_map('intval', $page_ids),
        ]);
    }

    /**
     * @param int[] $page_ids
     */
    public static function deactivate_pages(int $crawl_site_id, array $page_ids): array
    {
        return self::request('POST', '/wordpress/sites-pages/deactivate-pages', [
            'crawlSiteId' => $crawl_site_id,
            'activatePageIds' => array_map('intval', $page_ids),
        ]);
    }

    public static function update_page(int $page_id, array $request): array
    {
        return self::request('PUT', '/wordpress/sites-pages/page/' . $page_id, $request);
    }

    /**
     * @param string[] $keywords
     */
    public static function update_page_keywords(int $page_id, array $keywords): array
    {
        return self::request('PUT', '/wordpress/sites-pages/page/' . $page_id . '/keywords', [
            'keywords' => array_values(array_map('strval', $keywords)),
        ]);
    }

    public static function update_page_category(int $page_id, ?int $category_id): array
    {
        return self::request('PUT', '/wordpress/sites-pages/page/' . $page_id . '/category', [
            'categoryId' => $category_id,
        ]);
    }

    /**
     * @param array $file $_FILES-style array with 'name', 'type', 'tmp_name'.
     */
    public static function upload_page_snapshot(int $page_id, array $file): array
    {
        return self::request('PUT', '/wordpress/sites-pages/page/' . $page_id . '/snapshot', $file, true);
    }

    public static function add_external_page(int $crawl_site_id, string $url): array
    {
        return self::request('POST', '/wordpress/sites-pages/external-page', [
            'crawlSiteId' => $crawl_site_id,
            'url' => $url,
        ]);
    }

    public static function list_categories(): array
    {
        return self::request('GET', '/wordpress/sites-pages/categories');
    }

    public static function create_category(string $name, ?int $parent_id = null): array
    {
        $body = ['name' => $name];
        if ($parent_id !== null) {
            $body['parentId'] = $parent_id;
        }
        return self::request('POST', '/wordpress/sites-pages/categories', $body);
    }

    public static function update_category(int $category_id, string $name, ?int $parent_id = null): array
    {
        $body = ['name' => $name];
        if ($parent_id !== null) {
            $body['parentId'] = $parent_id;
        }
        return self::request('PUT', '/wordpress/sites-pages/categories/' . $category_id, $body);
    }

    public static function delete_category(int $category_id): array
    {
        return self::request('DELETE', '/wordpress/sites-pages/categories/' . $category_id);
    }

    /**
     * @param array<string,mixed> $request
     */
    public static function start_onboarding(array $request = []): array
    {
        return self::request('POST', '/wordpress/onboarding/start', $request);
    }

    /**
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    public static function content_sync(array $request): array
    {
        return self::request('POST', '/wordpress/content-sync', $request, false, 120);
    }

    public static function get_onboarding_status(): array
    {
        $site_url = home_url('/');
        // Request-only. Setup polls this while a scan is running, so it must not stick for the TTL.
        return self::cached_read('gogoget_read_onboarding', function () use ($site_url) {
            return self::request('GET', '/wordpress/onboarding/status?siteUrl=' . rawurlencode($site_url));
        }, 0);
    }

    /**
     * @param array<string,mixed> $request
     */
    public static function save_search_config(array $request): array
    {
        return self::request('POST', '/wordpress/search-config', $request);
    }

    /**
     * @param array<string,mixed> $request
     */
    public static function update_setup_preferences(array $request): array
    {
        return self::request('PUT', '/wordpress/setup-preferences', $request);
    }
}
