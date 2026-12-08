<?php
/**
 * DominoPost Insights Class
 *
 * Handles user data tracking consent and anonymous usage data collection.
 *
 * @package DominoPost
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class DominoPost_Insights
{
    /**
     * API Endpoint for tracking
     */
    private $api_url = 'https://dominopress.com/api/woocommerce/events';

    /**
     * Constructor
     */
    public function __construct()
    {
        // Show admin notice for consent
        add_action('admin_notices', [$this, 'show_tracking_notice']);

        // AJAX handlers for notice response
        add_action('wp_ajax_dominopost_insights_consent', [$this, 'handle_consent_ajax']);

        // Track updates
        add_action('admin_init', [$this, 'track_update']);

        // Check if plugin was just activated and user has consented
        add_action('admin_init', [$this, 'check_for_activation']);
    }

    /**
     * Check if the plugin was just activated and send 'active' event if consented
     */
    public function check_for_activation()
    {
        if (get_option('dominopost_just_activated') === 'yes') {
            if (get_option('dominopost_insights_consent') === 'yes') {
                $this->send_event('active');
                delete_option('dominopost_just_activated');
            }
        }
    }

    /**
     * Display the tracking consent notice
     */
    public function show_tracking_notice()
    {
        // Only show to admins and if consent not yet given or dismissed
        if (!current_user_can('manage_options') || get_option('dominopost_insights_consent') !== false) {
            return;
        }

        // Check if notice was dismissed recently
        if (get_transient('dominopost_insights_notice_dismissed')) {
            return;
        }

        $nonce = wp_create_nonce('dominopost_insights_nonce');
        echo '<script>window.dominoPostData = window.dominoPostData || {}; window.dominoPostData.insightsNonce = "' . $nonce . '";</script>';
        echo '<div id="dominopost-insights-root"></div>';
    }

    /**
     * Handle AJAX consent
     */
    public function handle_consent_ajax()
    {
        check_ajax_referer('dominopost_insights_nonce');

        $consent = isset($_POST['consent']) ? sanitize_text_field($_POST['consent']) : 'no';

        if ($consent === 'yes') {
            update_option('dominopost_insights_consent', 'yes');

            // Send 'active' event when user first consents
            $this->send_event('active');
            
            // Clear activation flag
            delete_option('dominopost_just_activated');

            wp_send_json_success('Consented');
        } else {
            // Dismiss for 30 days
            set_transient('dominopost_insights_notice_dismissed', true, MONTH_IN_SECONDS);
            update_option('dominopost_insights_consent', 'no');
            wp_send_json_success('Dismissed');
        }
    }

    /**
     * Send event data to API
     */
    public function send_event($event_type, $ignore_consent = false)
    {
        if (!$ignore_consent && get_option('dominopost_insights_consent') !== 'yes') {
            return;
        }

        global $wp_version;

        // Get theme info
        $theme = wp_get_theme();

        // Gather system data
        $data = [
            'site_url' => (string) get_site_url(),
            'date' => (string) current_time('mysql'),
            'plugin_slug' => 'dominopost',
            'plugin_version' => defined('DOMINOPOST_VERSION') ? DOMINOPOST_VERSION : '2.6.0',
            'event_type' => (string) $event_type,
            'wp_version' => (string) $wp_version,
            'email'=> get_option('admin_email'),
            'country' => (string) get_option('woocommerce_default_country', ''),
            'meta' => [
                'theme' => $theme->get('Name') . ' ' . $theme->get('Version'),
                'server' => isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '',
                'php_version' => PHP_VERSION,
                'memory_limit' => ini_get('memory_limit'),
                'is_ecommerce' => class_exists('WooCommerce'),
            ]
        ];

        $response = wp_remote_post($this->api_url, [
            'method' => 'POST',
            'timeout' => 15,
            'redirection' => 5,
            'httpversion' => '1.0',
            'blocking' => true,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'Authorization' => 'Bearer z1yN6YtKp3dQw8VhR2cU9mlb7XjA4DFMG0He9qPiDoSrTuWvYlZkBnCfDgEhJiY5',
            ],
            'body' => wp_json_encode($data),
            'cookies' => []
        ]);

        error_log('DominoPost Tracking Response: ' . print_r($response, true));
    }

    /**
     * Track update
     */
    public function track_update()
    {
        $current_version = defined('DOMINOPOST_VERSION') ? DOMINOPOST_VERSION : '2.6.0';
        $saved_version = get_option('dominopost_version_tracked', '1.0.0');

        if (version_compare($current_version, $saved_version, '>')) {
            if (get_option('dominopost_insights_consent') === 'yes') {
                $this->send_event('update');
            }
            update_option('dominopost_version_tracked', $current_version);
        }
    }
    /**
     * Track deactivation
     */
    public function track_deactivation()
    {
        if (get_option('dominopost_insights_consent') === 'yes') {
            $this->send_event('deactive');
        }
    }
}
