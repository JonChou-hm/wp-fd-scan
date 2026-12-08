<?php
/**
 * HandyPal Widget Injection
 *
 * @package HandyPal_Accessibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Widget injection class
 */
class HandyPal_Widget {

    /**
     * Inject widget script into page head
     */
    public static function inject_widget() {
        // Don't inject in admin
        if (is_admin()) {
            return;
        }

        // Don't inject in customizer preview (can cause issues)
        if (is_customize_preview()) {
            return;
        }

        // Check if we should inject
        if (!HandyPal_API::should_inject_widget()) {
            return;
        }

        // Check if current page is excluded
        if (self::is_page_excluded()) {
            return;
        }

        $settings = get_option('handypal_settings', array());
        $api_key = isset($settings['api_key']) ? $settings['api_key'] : '';

        if (empty($api_key)) {
            return;
        }

        // Build script and CSS URLs
        $script_url = HANDYPAL_CDN_URL . '/prod/handypal.min.js';
        $css_url = HANDYPAL_CDN_URL . '/prod/handypal.min.css';

        // Enqueue CSS via wp_enqueue_style
        wp_enqueue_style('handypal-widget', $css_url, array(), HANDYPAL_VERSION);

        // Enqueue script via wp_enqueue_script
        wp_enqueue_script('handypal-widget', $script_url, array(), HANDYPAL_VERSION, array('strategy' => 'async', 'in_footer' => false));

        // Add data-api-key attribute to the script tag
        add_filter('script_loader_tag', function($tag, $handle) use ($api_key) {
            if ('handypal-widget' === $handle) {
                $tag = str_replace(' src=', ' data-api-key="' . esc_attr($api_key) . '" src=', $tag);
            }
            return $tag;
        }, 10, 2);

        // Add filter for caching plugin compatibility
        self::add_cache_exclusions();
    }

    /**
     * Add exclusions for popular caching plugins
     */
    private static function add_cache_exclusions() {
        // WP Rocket - exclude from JS minification/combination
        add_filter('rocket_exclude_js', array(__CLASS__, 'exclude_from_wp_rocket'));

        // WP Super Cache - no specific filter needed, external scripts excluded by default

        // W3 Total Cache - no specific filter needed, external scripts excluded by default

        // LiteSpeed Cache - exclude from JS optimization
        add_filter('litespeed_optimize_js_excludes', array(__CLASS__, 'exclude_from_litespeed'));

        // Autoptimize - exclude from JS aggregation
        add_filter('autoptimize_filter_js_exclude', array(__CLASS__, 'exclude_from_autoptimize'));
    }

    /**
     * Exclude HandyPal script from WP Rocket optimization
     *
     * @param array $excluded Already excluded scripts.
     * @return array Modified exclusion list.
     */
    public static function exclude_from_wp_rocket($excluded) {
        $excluded[] = 'cdn.handypal.net';
        $excluded[] = 'handypal.min.js';
        return $excluded;
    }

    /**
     * Exclude HandyPal script from LiteSpeed optimization
     *
     * @param array $excluded Already excluded scripts.
     * @return array Modified exclusion list.
     */
    public static function exclude_from_litespeed($excluded) {
        if (!is_array($excluded)) {
            $excluded = array();
        }
        $excluded[] = 'cdn.handypal.net';
        return $excluded;
    }

    /**
     * Exclude HandyPal script from Autoptimize aggregation
     *
     * @param string $exclude Comma-separated list of exclusions.
     * @return string Modified exclusion list.
     */
    public static function exclude_from_autoptimize($exclude) {
        if (!empty($exclude)) {
            $exclude .= ',';
        }
        $exclude .= 'cdn.handypal.net,handypal.min.js';
        return $exclude;
    }

    /**
     * Check if current page should be filtered out
     *
     * @return bool True if widget should NOT be shown on this page.
     */
    private static function is_page_excluded() {
        $settings = get_option('handypal_settings', array());
        if (HandyPal_API::visibility_is_synced($settings)) { return false; }
        $filtered_pages = isset($settings['excluded_pages']) ? $settings['excluded_pages'] : '';
        $filter_mode = isset($settings['page_filter_mode']) ? $settings['page_filter_mode'] : 'exclude';

        $filtered_ids = array_map('absint', array_filter(explode(',', $filtered_pages)));

        // Get current page ID
        $current_id = self::get_current_page_id();

        // Include mode: show only on listed pages
        if ($filter_mode === 'include') {
            // If no pages are listed in include mode, don't show anywhere
            if (empty($filtered_ids)) {
                return true;
            }
            // Show only if current page is in the list
            return !in_array($current_id, $filtered_ids, true);
        }

        // Exclude mode (default): show on all pages except listed ones
        if (empty($filtered_ids)) {
            return false;
        }

        return in_array($current_id, $filtered_ids, true);
    }

    /**
     * Get the current page ID, handling front page and blog page
     *
     * @return int Current page ID or 0 if not determinable.
     */
    private static function get_current_page_id() {
        // Check for front page
        if (is_front_page() && get_option('page_on_front')) {
            return (int) get_option('page_on_front');
        }

        // Check for blog page
        if (is_home() && get_option('page_for_posts')) {
            return (int) get_option('page_for_posts');
        }

        // Check if we're on a singular page/post
        if (is_singular()) {
            return (int) get_the_ID();
        }

        return 0;
    }
}
