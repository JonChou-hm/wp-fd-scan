<?php
/**
 * Asset Enqueueing
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SFRAN_Assets {
    
    /**
     * Initialize assets
     */
    public static function init() {
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin']);
    }
    
    /**
     * Enqueue admin assets
     */
    public static function enqueue_admin($hook) {
        // Only load on our admin pages
        // Check by hook or by page parameter
        $is_dashboard = ($hook === 'toplevel_page_sfran-dashboard');
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only page detection for asset loading
        $is_settings = ($hook === 'analytics_page_sfran-settings' || 
                       (isset($_GET['page']) && sanitize_text_field(wp_unslash($_GET['page'])) === 'sfran-settings'));
        $is_campaigns = ($hook === 'analytics_page_sfran-campaigns' ||
                        (isset($_GET['page']) && sanitize_text_field(wp_unslash($_GET['page'])) === 'sfran-campaigns'));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        
        if (!$is_dashboard && !$is_settings && !$is_campaigns) {
            return;
        }
        
        // Admin CSS
        wp_enqueue_style(
            'sfran-analytics-admin-css',
            SFRAN_PLUGIN_URL . 'assets/css/admin.css',
            [],
            SFRAN_VERSION
        );
        
        // Chart.js library (bundled locally - no external dependencies)
        // Using unique handle to avoid conflicts with other plugins
        wp_enqueue_script(
            'sfran-chart-js',
            SFRAN_PLUGIN_URL . 'assets/vendor/chart-js/chart.min.js',
            [],
            '4.5.1', // Version for cache busting
            true
        );
        
        // Admin JavaScript
        // Using unique handle to avoid conflicts with other plugins (e.g., bing-webmaster-tools)
        // Add filemtime for cache busting on live sites (helps with Cloudflare caching)
        $admin_js_path = SFRAN_PLUGIN_DIR . 'assets/js/admin.js';
        $admin_js_version = file_exists($admin_js_path) ? SFRAN_VERSION . '.' . filemtime($admin_js_path) : SFRAN_VERSION;
        
        wp_enqueue_script(
            'sfran-analytics-admin',
            SFRAN_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery', 'wp-util', 'sfran-chart-js'],
            $admin_js_version,
            true
        );
        
        // Localize script
        wp_localize_script('sfran-analytics-admin', 'sfranAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('sfran_admin_nonce'),
            'pluginUrl' => SFRAN_PLUGIN_URL,
            'strings' => [
                'confirmDelete' => __('Are you sure?', 'sfr-analytics'),
                'error' => __('An error occurred', 'sfr-analytics'),
                'showSection' => __('Show Section', 'sfr-analytics'),
                'hideSection' => __('Hide Section', 'sfr-analytics'),
                'checkOnlineNow' => __('Check Online Now', 'sfr-analytics'),
                'checkingOnline' => __('Checking...', 'sfr-analytics'),
                /* translators: %1$d: current online visitor count, %2$d: time window in minutes */
                'onlineNowSummary' => __('Online now: %1$d (window: %2$d min)', 'sfr-analytics'),
                /* translators: %s: date and time when the online count was last checked */
                'checkedAt' => __('Checked: %s', 'sfr-analytics'),
                'onlineCheckFailed' => __('Failed to check online visitors.', 'sfr-analytics'),
                'autoRefreshOff' => __('Online auto-refresh is off', 'sfr-analytics'),
                /* translators: %s: auto-refresh interval label (for example "30s") */
                'autoRefreshOn' => __('Online auto-refresh on (%s)', 'sfr-analytics'),
            ]
        ]);
        
        // Campaign page JavaScript (separate file, depends on sfranCampaigns data from campaigns.php)
        if ( $is_campaigns ) {
            wp_enqueue_script(
                'sfran-campaigns',
                SFRAN_PLUGIN_URL . 'assets/js/campaigns.js',
                [ 'sfran-analytics-admin' ],
                SFRAN_VERSION,
                true
            );
        }
    }
    
}
