<?php
/**
 * IndexNow API Class
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * IndexNow class
 *
 * Implements IndexNow protocol for instant indexing
 * Supported by: Bing, Yandex, Seznam.cz, Naver
 */
class IndexNow
{
    /**
     * IndexNow API endpoint
     *
     * @var string
     */
    private $api_endpoint = 'https://api.indexnow.org/indexnow';

    /**
     * API key
     *
     * @var string
     */
    private $api_key;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->api_key = $this->get_or_create_api_key();

        // Hook into product publish/update
        add_action('transition_post_status', [$this, 'on_post_status_change'], 10, 3);

        // Serve the IndexNow key file virtually (no physical file written to disk)
        add_action('init', [$this, 'add_key_rewrite_rule']);
        add_filter('query_vars', [$this, 'register_key_query_var']);
        add_action('template_redirect', [$this, 'maybe_output_key_file']);
    }

    /**
     * Get or create API key
     *
     * @return string API key
     */
    private function get_or_create_api_key()
    {
        $key = get_option('ruxoseo_indexnow_key');

        if (!$key) {
            // Generate new key (32 hex characters)
            $key = bin2hex(random_bytes(16));
            update_option('ruxoseo_indexnow_key', $key);
            // Ensure the virtual route is available immediately
            update_option('ruxoseo_indexnow_flush_needed', '1');
        }

        return $key;
    }

    /**
     * Register a rewrite rule so /{key}.txt is served by WordPress.
     *
     * @return void
     */
    public function add_key_rewrite_rule()
    {
        add_rewrite_rule('^([a-f0-9]{32})\.txt$', 'index.php?ruxoseo_indexnow_key=$matches[1]', 'top');

        if (get_option('ruxoseo_indexnow_flush_needed')) {
            flush_rewrite_rules(false);
            delete_option('ruxoseo_indexnow_flush_needed');
        }
    }

    /**
     * Register the query var used to detect key-file requests.
     *
     * @param array $vars Existing query vars.
     * @return array
     */
    public function register_key_query_var($vars)
    {
        $vars[] = 'ruxoseo_indexnow_key';
        return $vars;
    }

    /**
     * Output the IndexNow key as plain text when the virtual URL is requested.
     *
     * @return void
     */
    public function maybe_output_key_file()
    {
        $requested = get_query_var('ruxoseo_indexnow_key');
        if (empty($requested)) {
            return;
        }

        if (hash_equals((string) $this->api_key, (string) $requested)) {
            header('Content-Type: text/plain; charset=utf-8');
            echo esc_html($this->api_key);
            exit;
        }
    }

    /**
     * Create key file in WordPress root
     *
     * @param string $key API key
     * @return void
     */
    private function create_key_file($key)
    {
        // Key is served virtually via a rewrite rule (see maybe_output_key_file()).
        // No physical file is written to disk. Method kept for backward compatibility.
        return;
    }

    /**
     * Handle post status change
     *
     * @param string $new_status New status
     * @param string $old_status Old status
     * @param \WP_Post $post Post object
     * @return void
     */
    public function on_post_status_change($new_status, $old_status, $post)
    {
        // Only for products
        if ($post->post_type !== 'product') {
            return;
        }

        // Only when publishing or updating published posts
        if ($new_status !== 'publish') {
            return;
        }

        // Check if IndexNow is enabled
        if (!get_option('ruxoseo_indexnow_enabled')) {
            return;
        }

        // Submit URL
        $this->submit_url(get_permalink($post->ID));
    }

    /**
     * Submit URL to IndexNow
     *
     * @param string|array $urls URL or array of URLs
     * @return bool Success
     */
    public function submit_url($urls)
    {
        if (!is_array($urls)) {
            $urls = [$urls];
        }

        // Prepare request
        $host = wp_parse_url(home_url(), PHP_URL_HOST);

        $body = [
            'host' => $host,
            'key' => $this->api_key,
            'keyLocation' => home_url($this->api_key . '.txt'),
            'urlList' => $urls
        ];

        // Send request
        $response = wp_remote_post($this->api_endpoint, [
            'headers' => [
                'Content-Type' => 'application/json; charset=utf-8'
            ],
            'body' => wp_json_encode($body),
            'timeout' => 10
        ]);

        if (is_wp_error($response)) {
            // error_log('Ruxo SEO IndexNow error: ' . $response->get_error_message());
            return false;
        }

        $status_code = wp_remote_retrieve_response_code($response);

        // 200 = success, 202 = accepted
        if (in_array($status_code, [200, 202])) {
            // Log success
            $this->log_submission($urls, 'success');
            return true;
        } else {
            // Log error
            $this->log_submission($urls, 'error', $status_code);
            return false;
        }
    }

    /**
     * Submit multiple URLs
     *
     * @param array $urls URLs to submit
     * @return bool Success
     */
    public function submit_urls($urls)
    {
        return $this->submit_url($urls);
    }

    /**
     * Log submission
     *
     * @param array $urls URLs submitted
     * @param string $status Status (success/error)
     * @param int $code HTTP status code
     * @return void
     */
    private function log_submission($urls, $status, $code = null)
    {
        $log = get_option('ruxoseo_indexnow_log', []);

        $log[] = [
            'time' => gmdate('Y-m-d H:i:s'),
            'urls' => $urls,
            'status' => $status,
            'code' => $code
        ];

        // Keep only last 100 entries
        $log = array_slice($log, -100);

        update_option('ruxoseo_indexnow_log', $log);
    }

    /**
     * Get submission log
     *
     * @param int $limit Number of entries to return
     * @return array Log entries
     */
    public function get_log($limit = 50)
    {
        $log = get_option('ruxoseo_indexnow_log', []);
        return array_slice($log, -$limit);
    }

    /**
     * Get API key
     *
     * @return string API key
     */
    public function get_api_key()
    {
        return $this->api_key;
    }

    /**
     * Verify key file exists
     *
     * @return bool Key file exists
     */
    public function verify_key_file()
    {
        // The key is served virtually; consider it available whenever a key exists.
        return !empty($this->api_key);
    }
}
