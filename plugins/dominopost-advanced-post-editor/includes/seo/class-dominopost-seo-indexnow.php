<?php
/**
 * DominoPost SEO IndexNow Service
 *
 * Implements real-time search engine notification via the IndexNow protocol
 * for Bing, Yandex, Naver, and other participating engines.
 *
 * @package DominoPost
 */

if (!defined('ABSPATH') && !defined('DOMINOPOST_CLI_TEST')) {
    define('DOMINOPOST_CLI_TEST', true);
}

class DominoPost_SEO_IndexNow {

    const ENDPOINT = 'https://api.indexnow.org/indexnow';
    const MAX_LOGS = 20;

    /**
     * Generate a cryptographically secure 32-char hex key.
     *
     * @return string
     */
    public static function generate_key() {
        if (function_exists('random_bytes')) {
            try {
                return bin2hex(random_bytes(16));
            } catch (Exception $e) { /* fallback */ }
        }
        return substr(md5(uniqid(wp_rand(), true)), 0, 32);
    }

    /**
     * Get or initialize the site's IndexNow key.
     *
     * @return string
     */
    public static function get_key() {
        if (!function_exists('get_option')) {
            return self::generate_key();
        }

        $opts = get_option('dominopost_seo_options', []);
        if (empty($opts['indexnow_key']) || 32 !== strlen($opts['indexnow_key'])) {
            $key = self::generate_key();
            $opts['indexnow_key'] = $key;
            update_option('dominopost_seo_options', $opts);
            return $key;
        }

        return $opts['indexnow_key'];
    }

    /**
     * Build the IndexNow JSON payload.
     *
     * @param string $host Hostname (e.g. example.com).
     * @param string $key  32-character key.
     * @param array  $urls Array of full URLs.
     * @return array
     */
    public static function build_payload($host, $key, array $urls) {
        $scheme = (isset($_SERVER['HTTPS']) && 'on' === $_SERVER['HTTPS']) ? 'https' : 'http';
        return [
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => "{$scheme}://{$host}/{$key}.txt",
            'urlList'     => array_values(array_unique(array_filter($urls))),
        ];
    }

    /**
     * Append a log entry and keep only the latest MAX_LOGS entries.
     *
     * @param array $existing Existing log entries.
     * @param array $new_entry New entry to prepend.
     * @return array
     */
    public static function append_log(array $existing, array $new_entry) {
        array_unshift($existing, $new_entry);
        return array_slice($existing, 0, self::MAX_LOGS);
    }

    /**
     * Get rolling submission logs.
     *
     * @return array
     */
    public static function get_logs() {
        if (!function_exists('get_option')) {
            return [];
        }
        $opts = get_option('dominopost_seo_options', []);
        return isset($opts['indexnow_logs']) && is_array($opts['indexnow_logs']) ? $opts['indexnow_logs'] : [];
    }

    /**
     * Save updated logs.
     *
     * @param array $logs
     */
    public static function save_logs(array $logs) {
        if (!function_exists('get_option')) {
            return;
        }
        $opts = get_option('dominopost_seo_options', []);
        $opts['indexnow_logs'] = $logs;
        update_option('dominopost_seo_options', $opts);
    }

    /**
     * Initialize WordPress hooks.
     */
    public static function init() {
        // 1. Virtual <key>.txt verification route
        add_action('init', [__CLASS__, 'handle_key_request'], 1);

        // 2. Auto-ping on post publish / update
        add_action('transition_post_status', [__CLASS__, 'on_post_status_transition'], 10, 3);
    }

    /**
     * Intercept request for /<key>.txt and serve plain text key.
     */
    public static function handle_key_request() {
        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }

        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        if (!$uri) {
            return;
        }

        $key = self::get_key();
        if ($uri === "/{$key}.txt") {
            status_header(200);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo esc_html($key);
            exit;
        }
    }

    /**
     * Listen for post status transitions to publish and submit URL.
     *
     * @param string  $new_status
     * @param string  $old_status
     * @param WP_Post $post
     */
    public static function on_post_status_transition($new_status, $old_status, $post) {
        if ('publish' !== $new_status || wp_is_post_revision($post) || wp_is_post_autosave($post)) {
            return;
        }

        // Check if module is enabled
        $opts = get_option('dominopost_seo_options', []);
        $modules = isset($opts['modules']) && is_array($opts['modules']) ? $opts['modules'] : [];
        if (isset($modules['instant_indexing']) && '1' !== (string) $modules['instant_indexing']) {
            return;
        }

        // Check public post types
        $post_type = get_post_type($post);
        $public_types = get_post_types(['public' => true]);
        if (!in_array($post_type, $public_types, true)) {
            return;
        }

        $permalink = get_permalink($post);
        if ($permalink) {
            self::submit_urls([$permalink]);
        }
    }

    /**
     * Submit an array of URLs to the IndexNow API.
     *
     * @param array $urls List of URLs.
     * @return array ['success' => bool, 'code' => int, 'message' => string]
     */
    public static function submit_urls(array $urls) {
        $urls = array_filter(array_map('trim', $urls));
        if (empty($urls)) {
            return ['success' => false, 'code' => 400, 'message' => 'No valid URLs provided.'];
        }

        if (!function_exists('wp_remote_post')) {
            return ['success' => false, 'code' => 500, 'message' => 'wp_remote_post unavailable.'];
        }

        $first_url = reset($urls);
        $host = wp_parse_url($first_url, PHP_URL_HOST);
        if (!$host) {
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
        }

        $key = self::get_key();
        $payload = self::build_payload($host, $key, $urls);

        $response = wp_remote_post(self::ENDPOINT, [
            'headers'     => ['Content-Type' => 'application/json; charset=utf-8'],
            'body'        => wp_json_encode($payload),
            'timeout'     => 15,
            'data_format' => 'body',
        ]);

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $success = in_array((int) $code, [200, 202], true);

        // Append to logs
        $logs = self::get_logs();
        $logs = self::append_log($logs, [
            'time'    => time(),
            'urls'    => array_values($urls),
            'code'    => (int) $code,
            'success' => $success,
            'message' => $success ? 'Submitted successfully' : ($body ?: "HTTP {$code}"),
        ]);
        self::save_logs($logs);

        return [
            'success' => $success,
            'code'    => (int) $code,
            'message' => $success ? 'Submitted successfully to IndexNow' : ($body ?: "Failed with HTTP {$code}"),
        ];
    }
}
