<?php

if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Notice
{

    private static $instance = null;
    private $api_base = 'https://dominopress.com/api/woocommerce';
    private $plugin_slug = 'dominopost';

    public static function instance()
    {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct()
    {
        add_action('wp_footer', [$this, 'render_notice']);
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_dominopost_close_notice', [$this, 'ajax_close_notice']);
        add_action('wp_ajax_nopriv_dominopost_close_notice', [$this, 'ajax_close_notice']);
        add_action('wp_ajax_dominopost_notice_interaction', [$this, 'noticeInteraction']);
        add_action('wp_ajax_nopriv_dominopost_notice_interaction', [$this, 'noticeInteraction']);
    }

    public function enqueue_assets()
    {
        wp_enqueue_script('jquery');
    }

    public function render_notice()
    {
        $cached = get_transient('dominopost_shop_notice_data');
        $site_url = get_site_url();
        $shop_url = parse_url($site_url, PHP_URL_HOST);

        if (false === $cached) {
            $api_url = add_query_arg([
                'shop_url'    => $shop_url,
                'plugin_slug' => $this->plugin_slug,
            ], $this->api_base . '/shop/notice');

            $response = wp_remote_get($api_url, [
                'timeout' => 10,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer z1yN6YtKp3dQw8VhR2cU9mlb7XjA4DFMG0He9qPiDoSrTuWvYlZkBnCfDgEhJiY5',
                ],
            ]);

            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                set_transient('dominopost_shop_notice_data', 'empty', 15 * MINUTE_IN_SECONDS);
                return;
            }

            $body_content = wp_remote_retrieve_body($response);
            $data = json_decode($body_content, true);

            $api_is_enabled = false;
            if (isset($data['notice']['is_enabled'])) {
                $api_is_enabled = (bool) $data['notice']['is_enabled'];
            } elseif (isset($data['is_enabled'])) {
                $api_is_enabled = (bool) $data['is_enabled'];
            }

            if (!isset($data['notice']) || empty($data['notice']) || !$api_is_enabled) {
                set_transient('dominopost_shop_notice_data', 'empty', 15 * MINUTE_IN_SECONDS);
                return;
            }

            $cached = $data['notice'];
            set_transient('dominopost_shop_notice_data', $cached, HOUR_IN_SECONDS);
        }

        if (empty($cached) || !is_array($cached) || $cached === 'empty') {
            return;
        }

        $notice = $cached;
        $nonce = wp_create_nonce('dominopost_notice_nonce');
        
        // Pass data to React
        echo '<script>
            window.dominoPostData = window.dominoPostData || {};
            window.dominoPostData.shopNotice = ' . wp_json_encode($notice) . ';
            window.dominoPostData.noticeNonce = "' . $nonce . '";
            window.dominoPostData.siteUrl = "' . esc_url($site_url) . '";
        </script>';

        echo '<div id="dominopost-shop-notice-root"></div>';
    }

    public function ajax_close_notice()
    {
        check_ajax_referer('dominopost_notice_nonce', 'nonce');

        $shop_url_raw = isset($_POST['shop_url']) ? sanitize_text_field((string) $_POST['shop_url']) : '';
        // Strip protocol if present, otherwise use as-is
        $shop_url = parse_url($shop_url_raw, PHP_URL_HOST) ?: $shop_url_raw;
        $plugin_slug = isset($_POST['plugin_slug']) ? sanitize_text_field((string) $_POST['plugin_slug']) : '';
        $body = isset($_POST['body']) ? wp_kses_post((string) $_POST['body']) : '';
        $is_enabled = isset($_POST['is_enabled']) ? (int) $_POST['is_enabled'] : 0;

        $api_url = $this->api_base . '/save/notice';

        wp_remote_post($api_url, [
            'body' => json_encode([
                'shop_url' => $shop_url,
                'plugin_slug' => $plugin_slug,
                'body' => $body,
                'is_enabled' => (bool) $is_enabled,
            ]),
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => 'Bearer z1yN6YtKp3dQw8VhR2cU9mlb7XjA4DFMG0He9qPiDoSrTuWvYlZkBnCfDgEhJiY5',
            ],
            'timeout' => 5,
            'blocking' => false, // No need to wait for response
        ]);

        delete_transient('dominopost_shop_notice_data');

        wp_send_json_success();
    }

    public function noticeInteraction()
    {
        check_ajax_referer('dominopost_notice_nonce', 'nonce');

        $shop_url_raw = isset($_POST['shop_url']) ? sanitize_text_field((string) $_POST['shop_url']) : '';
        $shop_url = parse_url($shop_url_raw, PHP_URL_HOST) ?: $shop_url_raw;
        $plugin_slug = isset($_POST['plugin_slug']) ? sanitize_text_field((string) $_POST['plugin_slug']) : '';

        $type = isset($_POST['type']) ? sanitize_text_field((string) $_POST['type']) : '';
        $notice_id = isset($_POST['notice_id']) ? (int) $_POST['notice_id'] : 0;

        $api_url = $this->api_base . '/shop/notice/interaction';

        $payload = [
            'shop_url'    => $shop_url,
            'plugin_slug' => $plugin_slug,
            'notice_id'   => $notice_id,
            'view'        => ($type === 'view' ? 1 : 0),
            'click'       => ($type === 'click' ? 1 : 0),
            'close'       => ($type === 'close' ? 1 : 0),
            'date'        => current_time('Y-m-d'),
        ];

        wp_remote_post($api_url, [
            'body'    => json_encode($payload),
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer z1yN6YtKp3dQw8VhR2cU9mlb7XjA4DFMG0He9qPiDoSrTuWvYlZkBnCfDgEhJiY5',
            ],
            'timeout'  => 5,
            'blocking' => false,
        ]);

        wp_send_json_success();
    }
}
