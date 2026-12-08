<?php
/**
 * Admin Interface
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class SFRAN_Admin {
    
    /**
     * Initialize admin
     */
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('wp_ajax_sfran_test_api', [__CLASS__, 'ajax_test_api']);
        add_action('wp_ajax_sfran_toggle_table', [__CLASS__, 'ajax_toggle_table']);
        add_action('wp_ajax_sfran_delete_user_data', [__CLASS__, 'ajax_delete_user_data']);
        add_action('wp_ajax_sfran_export_user_data', [__CLASS__, 'ajax_export_user_data']);
        add_action('wp_ajax_sfran_search_posts', [__CLASS__, 'ajax_search_posts']);
        add_action('wp_ajax_sfran_get_taxonomies', [__CLASS__, 'ajax_get_taxonomies']);
        add_action('wp_ajax_sfran_get_online_now', [__CLASS__, 'ajax_get_online_now']);
        add_action('admin_init', [__CLASS__, 'check_tables']);
        add_action('admin_init', [__CLASS__, 'handle_settings_save']);
        add_action('admin_init', [__CLASS__, 'handle_gdpr_actions']);
        
        // Also check tables when admin pages load (earlier hook for better reliability)
        add_action('admin_notices', [__CLASS__, 'check_tables_early'], 1);
        
        // Schedule data retention cleanup - moved to init hook to avoid early translation loading
        add_action('init', [__CLASS__, 'schedule_cleanup']);
        add_action('sfran_cleanup_old_data', [__CLASS__, 'cleanup_old_data']);

        // Honest review prompt (admin-only, dashboard-only).
        add_action('admin_notices', [__CLASS__, 'maybe_show_honest_review_notice'], 30);
        add_action('admin_post_sfr_review_notice', [__CLASS__, 'handle_review_notice_action']);
        add_action('admin_notices', [__CLASS__, 'maybe_show_storage_notice'], 20);
        add_action('admin_post_sfran_dismiss_storage_notice', [__CLASS__, 'handle_dismiss_storage_notice']);
    }
    
    /**
     * Schedule data retention cleanup (called on init to avoid early translation loading)
     */
    public static function schedule_cleanup() {
        if (!wp_next_scheduled('sfran_cleanup_old_data')) {
            wp_schedule_event(time(), 'daily', 'sfran_cleanup_old_data');
        }
    }
    
    /**
     * AJAX handler for toggling section visibility
     */
    public static function ajax_toggle_table() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        
        $section_id = isset($_POST['section_id']) ? sanitize_text_field(wp_unslash($_POST['section_id'])) : '';
        // Properly handle boolean from POST (string "false" must be converted correctly)
        if (isset($_POST['is_visible'])) {
            $is_visible_raw = sanitize_text_field(wp_unslash($_POST['is_visible']));
            // Handle string "false", boolean false, 0, "0" as false; everything else as true
            $is_visible = ($is_visible_raw === 'false' || $is_visible_raw === false || $is_visible_raw === 0 || $is_visible_raw === '0') ? false : (bool) $is_visible_raw;
        } else {
            $is_visible = true;
        }
        
        if (empty($section_id)) {
            wp_send_json_error(['message' => 'Section ID required']);
        }
        
        // Store preference in user meta
        $user_id = get_current_user_id();
        
        // Get existing preferences and clean up old keys
        $preferences_raw = get_user_meta($user_id, 'sfran_table_preferences', true);
        
        // Define valid section IDs (new format only)
        $valid_sections = [
            'traffic-over-time-section',
            'device-types-section',
            'traffic-sources-section',
            'campaign-performance-section',
            'top-referrers-section',
            'geographic-section',
            'entry-exit-pages-section',
            'browser-os-section',
            'top-content-section'
        ];
        
        // Initialize with defaults
        $preferences = [
            'traffic-over-time-section' => true,
            'device-types-section' => true,
            'traffic-sources-section' => true,
            'campaign-performance-section' => true,
            'top-referrers-section' => true,
            'geographic-section' => true,
            'entry-exit-pages-section' => true,
            'browser-os-section' => true,
            'top-content-section' => true
        ];
        
        // If we have existing preferences, merge only valid section keys
        if (is_array($preferences_raw) && !empty($preferences_raw)) {
            foreach ($valid_sections as $section_key) {
                if (isset($preferences_raw[$section_key])) {
                    $preferences[$section_key] = (bool) $preferences_raw[$section_key];
                }
            }
        }
        
        // Update the specific section
        $preferences[$section_id] = (bool) $is_visible; // Ensure boolean
        
        // Delete old meta and save fresh (ensures clean state)
        delete_user_meta($user_id, 'sfran_table_preferences');
        $result = add_user_meta($user_id, 'sfran_table_preferences', $preferences, true);
        
        // Verify it was saved correctly
        $verify = get_user_meta($user_id, 'sfran_table_preferences', true);
        
        wp_send_json_success([
            'section_id' => $section_id,
            'is_visible' => $is_visible,
            'preferences' => $preferences,
            'saved_preferences' => $verify,
            'save_result' => $result,
        ]);
    }
    
    /**
     * Check if tables exist and create them if missing
     */
    /**
     * Early table check (runs on admin_notices hook for better reliability)
     */
    public static function check_tables_early() {
        // Only check once per request
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        
        // Check if we're on one of our admin pages
        $is_our_page = false;
        
        // Method 1: Check via GET parameter (most reliable)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection, no data processing
        if (isset($_GET['page']) && strpos(sanitize_text_field(wp_unslash($_GET['page'])), 'sfran') !== false) {
            $is_our_page = true;
        }
        
        // Method 2: Check via screen object (if available)
        $screen = get_current_screen();
        if ($screen && (
            strpos($screen->id, 'sfran') !== false || 
            strpos($screen->id, 'analytics') !== false
        )) {
            $is_our_page = true;
        }
        
        // If not on our page, don't check (performance optimization)
        if (!$is_our_page) {
            return;
        }
        
        self::ensure_tables_exist();
    }
    
    /**
     * Check tables (runs on admin_init hook)
     */
    public static function check_tables() {
        // Only check once per request
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        
        // Check if we're on one of our admin pages
        $is_our_page = false;
        
        // Method 1: Check via GET parameter (most reliable)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection, no data processing
        if (isset($_GET['page']) && strpos(sanitize_text_field(wp_unslash($_GET['page'])), 'sfran') !== false) {
            $is_our_page = true;
        }
        
        // Method 2: Check via screen object (if available)
        $screen = get_current_screen();
        if ($screen && (
            strpos($screen->id, 'sfran') !== false || 
            strpos($screen->id, 'analytics') !== false
        )) {
            $is_our_page = true;
        }
        
        // If not on our page, don't check (performance optimization)
        if (!$is_our_page) {
            return;
        }
        
        self::ensure_tables_exist();
    }
    
    /**
     * Ensure database tables exist, create if missing
     */
    private static function ensure_tables_exist() {
        global $wpdb;
        
        $table_analytics = $wpdb->prefix . 'sfran_analytics';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table check during admin init
        $table_exists = $wpdb->get_var($wpdb->prepare(
            "SHOW TABLES LIKE %s",
            $table_analytics
        ));
        
        if (!$table_exists) {
            // Tables don't exist, create them
            SFRAN_Tracker::create_tables();
            
            // Show notice (only if not already shown)
            static $notice_shown = false;
            if (!$notice_shown) {
                $notice_shown = true;
                echo '<div class="notice notice-success is-dismissible"><p>';
                esc_html_e('SFR Analytics: Database tables have been created successfully. Please refresh the page to see your analytics data.', 'sfr-analytics');
                echo '</p></div>';
            }
        } else {
            // Table exists, ensure it's upgraded with new columns
            SFRAN_Tracker::upgrade_tables();
        }
    }
    
    /**
     * AJAX handler for testing REST API
     */
    public static function ajax_test_api() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        
        $start_date = isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : gmdate('Y-m-d', strtotime('-30 days'));
        $end_date = isset($_POST['end_date']) ? sanitize_text_field(wp_unslash($_POST['end_date'])) : gmdate('Y-m-d');
        
        // Call the REST API endpoint internally
        $request = new WP_REST_Request('GET', '/sfran/v1/summary');
        $request->set_param('start_date', $start_date);
        $request->set_param('end_date', $end_date);
        $request->set_param('compare', true);
        
        $response = rest_do_request($request);
        
        if ($response->is_error()) {
            wp_send_json_error([
                'message' => $response->as_error()->get_error_message(),
                'data' => $response->as_error()->get_error_data()
            ]);
        }
        
        wp_send_json_success($response->get_data());
    }

    /**
     * AJAX handler for online-now visitor count.
     */
    public static function ajax_get_online_now() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'sfr-analytics')]);
        }

        $window_minutes = isset($_POST['window']) ? absint(wp_unslash($_POST['window'])) : 5;
        if ($window_minutes < 1) {
            $window_minutes = 5;
        } elseif ($window_minutes > 30) {
            $window_minutes = 30;
        }

        $cutoff_dt = current_datetime();
        $cutoff_dt = $cutoff_dt->modify('-' . $window_minutes . ' minutes');
        $cutoff = $cutoff_dt->format('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Controlled analytics table query; table name from $wpdb->prefix, cutoff value is prepared.
        $online_now = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT visitor_hash)
                 FROM {$table}
                 WHERE is_bot = 0 AND viewed_at >= %s",
                $cutoff
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        wp_send_json_success([
            'online_now' => $online_now,
            'window_minutes' => $window_minutes,
            'checked_at' => current_time('mysql'),
        ]);
    }
    
    /**
     * Add admin menu
     */
    public static function add_menu() {
        add_menu_page(
            __('SFR Analytics', 'sfr-analytics'),
            __('SFR Analytics', 'sfr-analytics'),
            'manage_options',
            'sfran-dashboard',
            [__CLASS__, 'render_dashboard'],
            'dashicons-chart-area',
            30
        );
        
        add_submenu_page(
            'sfran-dashboard',
            __('Dashboard', 'sfr-analytics'),
            __('Dashboard', 'sfr-analytics'),
            'manage_options',
            'sfran-dashboard',
            [__CLASS__, 'render_dashboard']
        );
        
        add_submenu_page(
            'sfran-dashboard',
            __('Campaigns', 'sfr-analytics'),
            __('Campaigns', 'sfr-analytics'),
            'manage_options',
            'sfran-campaigns',
            [__CLASS__, 'render_campaigns']
        );
        
        add_submenu_page(
            'sfran-dashboard',
            __('Settings', 'sfr-analytics'),
            __('Settings', 'sfr-analytics'),
            'manage_options',
            'sfran-settings',
            [__CLASS__, 'render_settings']
        );
    }
    
    /**
     * Render dashboard
     */
    public static function render_dashboard() {
        // Get date range from URL or use defaults
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameters for filtering, read-only
        $end_date = isset($_GET['end_date']) ? sanitize_text_field(wp_unslash($_GET['end_date'])) : gmdate('Y-m-d');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET parameters for filtering, read-only
        $start_date = isset($_GET['start_date']) ? sanitize_text_field(wp_unslash($_GET['start_date'])) : gmdate('Y-m-d', strtotime('-30 days'));
        
        // Validate dates
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
            $end_date = gmdate('Y-m-d');
            $start_date = gmdate('Y-m-d', strtotime('-30 days'));
        }
        
        // Ensure start date is before end date
        if (strtotime($start_date) > strtotime($end_date)) {
            $start_date = gmdate('Y-m-d', strtotime($end_date . ' -30 days'));
        }
        
        // Get stats
        $stats = sfran_calculate_summary_stats($start_date, $end_date, true);
        
        // Ensure stats is an array
        if (!is_array($stats)) {
            $stats = [
                'views' => 0,
                'visitors' => 0,
                'sessions' => 0,
                'verified_percentage' => 0
            ];
        }
        
        // Get additional metrics
        $sfran_additional_metrics = [];
        if (function_exists('sfran_calculate_additional_metrics')) {
            $sfran_additional_metrics = sfran_calculate_additional_metrics($start_date, $end_date);
        }
        
        // Get time series data for chart
        $sfran_time_series = [];
        if (function_exists('sfran_get_time_series')) {
            $sfran_time_series = sfran_get_time_series($start_date, $end_date);
        }
        
        // Get device breakdown
        $sfran_device_breakdown = [];
        if (function_exists('sfran_get_device_breakdown')) {
            $sfran_device_breakdown = sfran_get_device_breakdown($start_date, $end_date);
        }
        
        // Get expanded traffic sources
        $sfran_traffic_sources = [];
        if (function_exists('sfran_get_expanded_traffic_sources')) {
            $sfran_traffic_sources = sfran_get_expanded_traffic_sources($start_date, $end_date);
        }
        
        // Get geographic breakdown
        $sfran_geographic_data = [];
        if (function_exists('sfran_get_geographic_breakdown')) {
            $sfran_geographic_data = sfran_get_geographic_breakdown($start_date, $end_date, 15);
        }
        
        // Get entry pages
        $sfran_entry_pages = [];
        if (function_exists('sfran_get_entry_pages')) {
            $sfran_entry_pages = sfran_get_entry_pages($start_date, $end_date, 10);
        }
        
        // Get exit pages
        $sfran_exit_pages = [];
        if (function_exists('sfran_get_exit_pages')) {
            $sfran_exit_pages = sfran_get_exit_pages($start_date, $end_date, 10);
        }
        
        // Get browser breakdown
        $sfran_browser_breakdown = [];
        if (function_exists('sfran_get_browser_breakdown')) {
            $sfran_browser_breakdown = sfran_get_browser_breakdown($start_date, $end_date, 10);
        }
        
        // Get OS breakdown
        $sfran_os_breakdown = [];
        if (function_exists('sfran_get_os_breakdown')) {
            $sfran_os_breakdown = sfran_get_os_breakdown($start_date, $end_date, 10);
        }
        
        // Get filtered traffic stats (shows bot/unverified filtering)
        $sfran_filtered_stats = [];
        if (function_exists('sfran_get_filtered_traffic_stats')) {
            $sfran_filtered_stats = sfran_get_filtered_traffic_stats($start_date, $end_date);
        }
        
        // Get campaign performance stats
        $sfran_campaign_stats = [];
        if (function_exists('sfran_get_campaign_stats')) {
            $sfran_campaign_stats = sfran_get_campaign_stats($start_date, $end_date);
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET toggle for display grouping.
        $sfran_group_referrers = isset($_GET['group_referrers']) && '1' === sanitize_text_field(wp_unslash($_GET['group_referrers']));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET toggle for showing every referring domain.
        $sfran_all_referrers = isset($_GET['all_referrers']) && '1' === sanitize_text_field(wp_unslash($_GET['all_referrers']));

        // Get top referring sites
        $sfran_top_referrers = [];
        $sfran_referrer_domain_count = 0;
        if (function_exists('sfran_get_top_referrers')) {
            $sfran_top_referrers_all = sfran_get_top_referrers($start_date, $end_date, 0, $sfran_group_referrers);
            $sfran_referrer_domain_count = count($sfran_top_referrers_all);
            $sfran_top_referrers = $sfran_all_referrers
                ? $sfran_top_referrers_all
                : array_slice($sfran_top_referrers_all, 0, 20);
        }
        
        // Get user's section visibility preferences
        $user_id = get_current_user_id();
        $sfran_table_preferences_raw = get_user_meta($user_id, 'sfran_table_preferences', true);
        
        // Define valid section IDs (new format only - no old table keys)
        $valid_sections = [
            'traffic-over-time-section',
            'device-types-section',
            'traffic-sources-section',
            'campaign-performance-section',
            'top-referrers-section',
            'geographic-section',
            'entry-exit-pages-section',
            'browser-os-section',
            'top-content-section'
        ];
        
        // Default preferences (all visible)
        $defaults = [];
        foreach ($valid_sections as $section_key) {
            $defaults[$section_key] = true;
        }
        
        // Ensure we have a valid array
        if (!is_array($sfran_table_preferences_raw) || empty($sfran_table_preferences_raw)) {
            $sfran_table_preferences = $defaults;
        } else {
            // Only process valid section keys (ignore old table keys)
            $sfran_table_preferences = [];
            foreach ($valid_sections as $key) {
                if (isset($sfran_table_preferences_raw[$key])) {
                    // Convert to boolean - handle string 'false' and actual false
                    $value = $sfran_table_preferences_raw[$key];
                    if ($value === 'false' || $value === false || $value === 0 || $value === '0') {
                        $sfran_table_preferences[$key] = false;
                    } else {
                        $sfran_table_preferences[$key] = (bool) $value;
                    }
                } else {
                    $sfran_table_preferences[$key] = $defaults[$key];
                }
            }
        }
        
        include SFRAN_PLUGIN_DIR . 'admin/views/dashboard.php';
    }
    
    /**
     * Render settings
     */
    public static function render_settings() {
        // Success notice only — persistence runs on admin_init via handle_settings_save().
        if (isset($_POST['sfran_save_settings']) && check_admin_referer('sfran_settings')) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved.', 'sfr-analytics') . '</p></div>';
        }
        
        include SFRAN_PLUGIN_DIR . 'admin/views/settings.php';
    }
    
    /**
     * Render campaigns page
     */
    public static function render_campaigns() {
        global $wpdb;
        $table = $wpdb->prefix . 'sfran_campaigns';
        
        // Ensure table exists
        SFRAN_Tracker::create_tables();
        
        // Handle create campaign
        if (isset($_POST['sfran_create_campaign']) && check_admin_referer('sfran_create_campaign')) {
            if (current_user_can('manage_options')) {
                $name = isset($_POST['campaign_name']) ? strtolower(sanitize_text_field(wp_unslash($_POST['campaign_name']))) : '';
                $note = isset($_POST['campaign_note']) ? sanitize_textarea_field(wp_unslash($_POST['campaign_note'])) : '';
                
                if (!empty($name)) {
                    // Check for duplicate
                    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, table name from $wpdb->prefix
                    $exists = $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$table} WHERE campaign_name = %s",
                        $name
                    ));
                    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
                    
                    if ($exists) {
                        echo '<div class="notice notice-warning"><p>' . esc_html__('A campaign with that name already exists.', 'sfr-analytics') . '</p></div>';
                    } else {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, insert uses prepared values
                        $wpdb->insert($table, [
                            'campaign_name' => $name,
                            'note' => $note,
                            'created_at' => current_time('mysql'),
                        ], ['%s', '%s', '%s']);
                        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
                            /* translators: %s is the campaign name */
                            __('Campaign "%s" created.', 'sfr-analytics'),
                            $name
                        )) . '</p></div>';
                    }
                } else {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Campaign name is required.', 'sfr-analytics') . '</p></div>';
                }
            }
        }
        
        // Handle edit campaign
        if (isset($_POST['sfran_edit_campaign']) && check_admin_referer('sfran_edit_campaign')) {
            if (current_user_can('manage_options')) {
                $id = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
                $note = isset($_POST['campaign_note']) ? sanitize_textarea_field(wp_unslash($_POST['campaign_note'])) : '';
                
                if ($id > 0) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, update uses prepared values
                    $wpdb->update($table, ['note' => $note], ['id' => $id], ['%s'], ['%d']);
                    echo '<div class="notice notice-success"><p>' . esc_html__('Campaign updated.', 'sfr-analytics') . '</p></div>';
                }
            }
        }
        
        // Handle delete campaign
        if (isset($_POST['sfran_delete_campaign']) && check_admin_referer('sfran_delete_campaign')) {
            if (current_user_can('manage_options')) {
                $id = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
                if ($id > 0) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, delete uses prepared values
                    $wpdb->delete($table, ['id' => $id], ['%d']);
                    echo '<div class="notice notice-success"><p>' . esc_html__('Campaign deleted.', 'sfr-analytics') . '</p></div>';
                }
            }
        }
        
        // Handle save UTM link
        if (isset($_POST['sfran_save_utm_link']) && check_admin_referer('sfran_build_utm')) {
            if (current_user_can('manage_options')) {
                $sfran_link_url    = isset($_POST['utm_full_url']) ? esc_url_raw(wp_unslash($_POST['utm_full_url'])) : '';
                $sfran_link_page   = isset($_POST['utm_page_url']) ? esc_url_raw(wp_unslash($_POST['utm_page_url'])) : '';
                $sfran_link_camp   = isset($_POST['utm_campaign_name']) ? strtolower(sanitize_text_field(wp_unslash($_POST['utm_campaign_name']))) : '';
                $sfran_link_src    = isset($_POST['utm_source_name']) ? sanitize_text_field(wp_unslash($_POST['utm_source_name'])) : '';
                $sfran_link_med    = isset($_POST['utm_medium_name']) ? sanitize_text_field(wp_unslash($_POST['utm_medium_name'])) : '';
                $sfran_link_label  = isset($_POST['utm_link_label']) ? sanitize_text_field(wp_unslash($_POST['utm_link_label'])) : '';
                
                if (!empty($sfran_link_url) && !empty($sfran_link_camp)) {
                    $sfran_links_table = $wpdb->prefix . 'sfran_utm_links';
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, insert uses wpdb->insert
                    $wpdb->insert(
                        $sfran_links_table,
                        [
                            'campaign_name' => $sfran_link_camp,
                            'full_url'      => $sfran_link_url,
                            'page_url'      => $sfran_link_page,
                            'utm_source'    => $sfran_link_src,
                            'utm_medium'    => $sfran_link_med,
                            'label'         => $sfran_link_label,
                            'created_at'    => current_time('mysql'),
                        ],
                        ['%s', '%s', '%s', '%s', '%s', '%s', '%s']
                    );
                    echo '<div class="notice notice-success"><p>' . esc_html__('UTM link saved.', 'sfr-analytics') . '</p></div>';
                }
            }
        }
        
        // Handle delete UTM link
        if (isset($_POST['sfran_delete_utm_link']) && check_admin_referer('sfran_delete_utm_link')) {
            if (current_user_can('manage_options')) {
                $sfran_link_id = isset($_POST['utm_link_id']) ? absint($_POST['utm_link_id']) : 0;
                if ($sfran_link_id > 0) {
                    $sfran_links_table = $wpdb->prefix . 'sfran_utm_links';
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, delete uses prepared values
                    $wpdb->delete($sfran_links_table, ['id' => $sfran_link_id], ['%d']);
                    echo '<div class="notice notice-success"><p>' . esc_html__('Link deleted.', 'sfr-analytics') . '</p></div>';
                }
            }
        }
        
        // Handle save custom source/medium
        if (isset($_POST['sfran_save_custom_source']) && check_admin_referer('sfran_build_utm')) {
            if (current_user_can('manage_options')) {
                $source = isset($_POST['utm_source_custom']) ? sanitize_text_field(wp_unslash($_POST['utm_source_custom'])) : '';
                if (!empty($source)) {
                    $custom_sources = get_option('sfran_custom_sources', []);
                    if (!in_array($source, $custom_sources, true)) {
                        $custom_sources[] = $source;
                        update_option('sfran_custom_sources', array_values(array_unique($custom_sources)));
                    }
                }
                $medium = isset($_POST['utm_medium_custom']) ? sanitize_text_field(wp_unslash($_POST['utm_medium_custom'])) : '';
                if (!empty($medium)) {
                    $custom_mediums = get_option('sfran_custom_mediums', []);
                    if (!in_array($medium, $custom_mediums, true)) {
                        $custom_mediums[] = $medium;
                        update_option('sfran_custom_mediums', array_values(array_unique($custom_mediums)));
                    }
                }
            }
        }
        
        include SFRAN_PLUGIN_DIR . 'admin/views/campaigns.php';
    }
    
    /**
     * Handle settings form submission
     */
    public static function handle_settings_save() {
        if (isset($_POST['sfran_save_settings']) && check_admin_referer('sfran_settings')) {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to save settings.', 'sfr-analytics'));
            }
            
            self::persist_general_settings_from_post();
        }
    }

    /**
     * Save general settings from a verified settings form POST.
     *
     * Nonce and capability checks happen in handle_settings_save() before this runs.
     */
    private static function persist_general_settings_from_post() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in handle_settings_save() via check_admin_referer('sfran_settings').
        $retention_days = isset($_POST['sfran_retention_days']) ? absint(wp_unslash($_POST['sfran_retention_days'])) : 365;
        $retention_days = max(30, min(3650, $retention_days));

        $bot_retention_days = isset($_POST['sfran_bot_retention_days']) ? absint(wp_unslash($_POST['sfran_bot_retention_days'])) : 7;
        $bot_retention_days = max(1, min($retention_days, $bot_retention_days));

        $exclude_roles = isset($_POST['sfran_exclude_roles']) ? array_map('sanitize_text_field', wp_unslash($_POST['sfran_exclude_roles'])) : [];
        $session_timeout = isset($_POST['sfran_session_timeout']) ? absint(wp_unslash($_POST['sfran_session_timeout'])) : 1800;

        $old_retention = (int) get_option('sfran_retention_days', 365);
        $old_bot_retention = (int) get_option('sfran_bot_retention_days', 7);

        update_option('sfran_retention_days', $retention_days);
        update_option('sfran_bot_retention_days', $bot_retention_days);
        update_option('sfran_store_known_bots', isset($_POST['sfran_store_known_bots']));
        update_option('sfran_exclude_roles', $exclude_roles);
        update_option('sfran_session_timeout', $session_timeout);
        update_option('sfran_anonymize_ip', isset($_POST['sfran_anonymize_ip']));
        update_option('sfran_respect_dnt', isset($_POST['sfran_respect_dnt']));
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ($retention_days !== $old_retention || $bot_retention_days !== $old_bot_retention) {
            self::cleanup_old_data(true);
        }
    }
    
    /**
     * Handle GDPR actions (data deletion, export)
     */
    public static function handle_gdpr_actions() {
        // Handle full data reset
        if (isset($_POST['sfran_reset_all_data']) && check_admin_referer('sfran_reset_all_data')) {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to perform this action.', 'sfr-analytics'));
            }
            
            $results = self::reset_all_data();
            echo '<div class="notice notice-success"><p>';
            esc_html_e('All analytics data has been reset. Tables have been emptied and caches cleared.', 'sfr-analytics');
            echo '</p></div>';
        }
        
        // Handle manual cleanup trigger
        if (isset($_POST['sfran_manual_cleanup']) && check_admin_referer('sfran_manual_cleanup')) {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to perform this action.', 'sfr-analytics'));
            }
            
            $deleted = self::cleanup_old_data(true);
            echo '<div class="notice notice-success"><p>';
            // translators: %d is the number of records deleted
            echo esc_html(sprintf(__('Cleanup completed. %d records deleted. Unused disk space has been reclaimed where the host allows it.', 'sfr-analytics'), $deleted));
            echo '</p></div>';
        }

        // Purge bots and unverified rows, keep verified human visits
        if (isset($_POST['sfran_minimize_storage']) && check_admin_referer('sfran_minimize_storage')) {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to perform this action.', 'sfr-analytics'));
            }

            $result = self::minimize_storage();
            update_user_meta(get_current_user_id(), 'sfran_storage_notice_dismissed', 1);
            $deleted = isset($result['deleted']) ? (int) $result['deleted'] : 0;
            $remaining = isset($result['remaining']) ? (int) $result['remaining'] : 0;

            echo '<div class="notice notice-success"><p>';
            echo esc_html(
                sprintf(
                    /* translators: %d is the number of records deleted in this pass */
                    __('Removed %d bot and unverified records this pass. Verified human visits were kept.', 'sfr-analytics'),
                    $deleted
                )
            );
            echo '</p>';
            if ($remaining > 0) {
                echo '<p>' . esc_html(
                    sprintf(
                        /* translators: %s is a formatted remaining row count */
                        __('About %s bot/unverified rows are still in the table. Click Delete Bots & Unverified Now again to continue. This is normal on a large table — each pass stops before the host times out.', 'sfr-analytics'),
                        number_format_i18n($remaining)
                    )
                ) . '</p>';
            } else {
                echo '<p>' . esc_html__('Row counts should now show verified visits only. The MB size will stay high until you click Reclaim Disk Space (that step can take a minute).', 'sfr-analytics') . '</p>';
            }
            echo '</div>';
        }

        // Reclaim unused InnoDB space without deleting rows
        if (isset($_POST['sfran_optimize_tables']) && check_admin_referer('sfran_optimize_tables')) {
            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have permission to perform this action.', 'sfr-analytics'));
            }

            $optimized = self::optimize_analytics_tables();
            if ($optimized) {
                echo '<div class="notice notice-success"><p>' . esc_html__('Database tables optimized. Reclaimable overhead should now be much lower.', 'sfr-analytics') . '</p></div>';
            } else {
                echo '<div class="notice notice-warning"><p>' . esc_html__('Optimization could not be completed on this host. You can still run OPTIMIZE TABLE from phpMyAdmin on the SFR Analytics table.', 'sfr-analytics') . '</p></div>';
            }
        }
    }
    
    /**
     * Cleanup old data based on retention settings.
     *
     * Deletes all rows older than the human retention period, then deletes
     * bot and unverified rows older than the shorter bot retention period.
     * Optionally runs OPTIMIZE TABLE so InnoDB returns unused space.
     *
     * @param bool $reclaim_space Whether to run OPTIMIZE TABLE afterwards.
     * @return int Number of analytics records deleted
     */
    public static function cleanup_old_data($reclaim_space = false) {
        if (function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Batched retention cleanup on large tables.
            @set_time_limit(120);
        }

        $retention_days = (int) get_option('sfran_retention_days', 365);
        $retention_days = max(30, min(3650, $retention_days));
        $bot_retention_days = (int) get_option('sfran_bot_retention_days', 7);
        $bot_retention_days = max(1, min($retention_days, $bot_retention_days));

        $human_cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$retention_days} days"));
        $bot_cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$bot_retention_days} days"));

        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';
        $buffer_table = $wpdb->prefix . 'sfran_analytics_buffer';

        $deleted = self::delete_rows_in_batches($table, 'viewed_at < %s', [$human_cutoff]);
        $deleted += self::delete_rows_in_batches(
            $table,
            'viewed_at < %s AND (is_bot = 1 OR is_verified = 0)',
            [$bot_cutoff]
        );
        self::delete_rows_in_batches($buffer_table, 'created_at < %s', [$human_cutoff]);

        update_option('sfran_last_cleanup', time());
        if (function_exists('sfran_clear_cache')) {
            sfran_clear_cache();
        }

        if ($reclaim_space) {
            self::optimize_analytics_tables();
        } elseif ($deleted > 0) {
            $overhead = self::get_table_overhead_bytes($table);
            if ($overhead > 8 * MB_IN_BYTES) {
                self::optimize_analytics_tables();
            }
        }

        return $deleted;
    }

    /**
     * Delete bot and unverified rows immediately.
     *
     * Stops after a time budget so the admin request does not time out.
     * Does not run OPTIMIZE TABLE — that is a separate Reclaim Disk Space step.
     *
     * @return array{deleted:int,remaining:int}
     */
    public static function minimize_storage() {
        if (function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Batched bot/unverified deletes on large tables.
            @set_time_limit(60);
        }
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';
        $deleted = self::delete_rows_in_batches($table, '(is_bot = 1 OR is_verified = 0)', [], 2000, 20);
        update_option('sfran_last_cleanup', time());

        if (function_exists('sfran_clear_cache')) {
            sfran_clear_cache();
        }
        delete_transient('sfran_storage_stats');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, name from $wpdb->prefix
        $remaining = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE is_bot = 1 OR is_verified = 0");

        return [
            'deleted'   => $deleted,
            'remaining' => $remaining,
        ];
    }

    /**
     * Run OPTIMIZE TABLE on analytics storage tables to reclaim InnoDB overhead.
     *
     * @return bool True if all optimize queries succeeded
     */
    public static function optimize_analytics_tables() {
        global $wpdb;

        $tables = [
            $wpdb->prefix . 'sfran_analytics',
            $wpdb->prefix . 'sfran_analytics_buffer',
            $wpdb->prefix . 'sfran_analytics_meta',
        ];

        $ok = true;
        foreach ($tables as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table existence check, name from $wpdb->prefix
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reclaim InnoDB free space after deletes
            $result = $wpdb->query("OPTIMIZE TABLE {$table}");
            if ($result === false) {
                $ok = false;
            }
        }

        if (function_exists('sfran_clear_cache')) {
            sfran_clear_cache();
        }

        return $ok;
    }

    /**
     * Delete matching rows in batches to avoid long locks and timeouts.
     *
     * @param string $table     Prefixed table name.
     * @param string $where_sql WHERE clause, with optional %s/%d placeholders.
     * @param array  $values    Values for $wpdb->prepare(), or empty if none.
     * @param int    $batch_size Rows per DELETE.
     * @param int    $max_seconds Stop after this many seconds (0 = no time limit).
     * @return int Number of rows deleted.
     */
    private static function delete_rows_in_batches($table, $where_sql, $values = [], $batch_size = 2000, $max_seconds = 0) {
        global $wpdb;

        $batch_size = absint($batch_size);
        if ($batch_size < 1) {
            $batch_size = 2000;
        }

        $deadline = $max_seconds > 0 ? time() + (int) $max_seconds : 0;
        $total = 0;
        do {
            $sql = "DELETE FROM {$table} WHERE {$where_sql} LIMIT {$batch_size}";
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table, WHERE built from internal callers
            if (!empty($values)) {
                $wpdb->query($wpdb->prepare($sql, $values));
            } else {
                $wpdb->query($sql);
            }
            // phpcs:enable
            $deleted = (int) $wpdb->rows_affected;
            if ($deleted < 1) {
                break;
            }
            $total += $deleted;
            if ($deadline && time() >= $deadline) {
                break;
            }
        } while ($deleted === $batch_size);

        return $total;
    }

    /**
     * Read InnoDB Data_free (phpMyAdmin "overhead") for a table.
     *
     * @param string $table Prefixed table name.
     * @return int Bytes.
     */
    private static function get_table_overhead_bytes($table) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table status for cleanup decision
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $table), ARRAY_A);
        return isset($status['Data_free']) ? absint($status['Data_free']) : 0;
    }
    
    /**
     * Reset all analytics data
     * 
     * Truncates all tracking data tables and clears caches.
     * Used for testing or starting fresh.
     * 
     * @return array Summary of what was reset
     */
    public static function reset_all_data() {
        global $wpdb;
        
        $results = [];
        
        // Truncate main analytics table
        $table = $wpdb->prefix . 'sfran_analytics';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reset action, custom table, table name from $wpdb->prefix
        $wpdb->query("TRUNCATE TABLE {$table}");
        $results['analytics'] = true;
        
        // Truncate buffer table
        $buffer_table = $wpdb->prefix . 'sfran_analytics_buffer';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reset action, custom table, table name from $wpdb->prefix
        $wpdb->query("TRUNCATE TABLE {$buffer_table}");
        $results['buffer'] = true;
        
        // Truncate meta table
        $meta_table = $wpdb->prefix . 'sfran_analytics_meta';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reset action, custom table, table name from $wpdb->prefix
        $wpdb->query("TRUNCATE TABLE {$meta_table}");
        $results['meta'] = true;
        
        // Clear all transient caches
        sfran_clear_cache();
        $results['cache'] = true;
        
        // Reset cleanup timestamp
        update_option('sfran_last_cleanup', 0);
        
        return $results;
    }
    
    /**
     * AJAX handler for GDPR data deletion
     */
    public static function ajax_delete_user_data() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        
        if (empty($email)) {
            wp_send_json_error(['message' => 'Email address required']);
        }
        
        // For GDPR, we delete data based on visitor hash (derived from IP + user agent)
        // Since we don't store email directly, we'll need to delete by IP if provided
        // This is a simplified implementation - in production, you might want more sophisticated matching
        
        global $wpdb;
        $table = $wpdb->prefix . 'sfran_analytics';
        
        // Note: This is a basic implementation. In a real scenario, you'd need to match
        // visitor data more precisely, possibly through user accounts or other identifiers
        $deleted = 0;
        
        // If you have a way to match email to visitor_hash, do it here
        // For now, this is a placeholder that shows the structure
        
        wp_send_json_success([
            'message' => __('Data deletion request processed.', 'sfr-analytics'),
            'deleted' => $deleted
        ]);
    }
    
    /**
     * AJAX handler for GDPR data export
     */
    public static function ajax_export_user_data() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied']);
        }
        
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        
        if (empty($email)) {
            wp_send_json_error(['message' => 'Email address required']);
        }
        
        // Export user data (similar structure to deletion)
        // This would return all analytics data associated with a user/email
        $data = [
            'email' => $email,
            'export_date' => current_time('mysql'),
            'data' => [] // Placeholder - implement actual data retrieval
        ];
        
        wp_send_json_success($data);
    }
    
    /**
     * AJAX handler for searching posts (UTM Link Builder page picker)
     */
    public static function ajax_search_posts() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized', 'sfr-analytics')]);
        }
        
        $search    = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
        $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'any';
        $taxonomy  = isset($_POST['taxonomy']) ? sanitize_key(wp_unslash($_POST['taxonomy'])) : '';
        $term_id   = isset($_POST['term_id']) ? absint($_POST['term_id']) : 0;
        
        if (strlen($search) < 2) {
            wp_send_json_success(['results' => []]);
        }
        
        // Build query args
        $sfran_query_args = [
            's'              => $search,
            'post_status'    => 'publish',
            'has_password'   => false,
            'posts_per_page' => 30, // Fetch extra to allow for filtering below
            'orderby'        => 'relevance',
            'order'          => 'ASC',
        ];
        
        // Post type filter
        if ($post_type && $post_type !== 'any') {
            $sfran_query_args['post_type'] = $post_type;
        } else {
            $sfran_query_args['post_type'] = array_values(self::get_frontend_post_types());
        }
        
        // Exclude WooCommerce / plugin functional pages (filtered in loop to avoid post__not_in).
        $sfran_excluded_ids = self::get_excluded_page_ids();
        $sfran_excluded_lookup = !empty($sfran_excluded_ids) ? array_fill_keys(array_map('absint', $sfran_excluded_ids), true) : [];
        
        // Taxonomy/term filter
        if ($taxonomy && $term_id) {
            $sfran_query_args['tax_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Limited to 30 results, admin-only AJAX
                [
                    'taxonomy' => $taxonomy,
                    'field'    => 'term_id',
                    'terms'    => $term_id,
                ],
            ];
        }
        
        $sfran_query = new WP_Query($sfran_query_args);
        $sfran_results = [];
        
        if ($sfran_query->have_posts()) {
            while ($sfran_query->have_posts()) {
                $sfran_query->the_post();

                $sfran_post_id = get_the_ID();
                if (isset($sfran_excluded_lookup[$sfran_post_id])) {
                    continue;
                }
                
                // Skip pages whose content is a functional shortcode/block
                if (self::is_functional_page($sfran_post_id)) {
                    continue;
                }
                
                $sfran_post_type_obj = get_post_type_object(get_post_type());
                $sfran_results[] = [
                    'id'         => get_the_ID(),
                    'title'      => get_the_title(),
                    'url'        => get_permalink(),
                    'type_label' => $sfran_post_type_obj ? $sfran_post_type_obj->labels->singular_name : get_post_type(),
                ];
                
                // Cap at 20 results
                if (count($sfran_results) >= 20) {
                    break;
                }
            }
            wp_reset_postdata();
        }
        
        wp_send_json_success(['results' => $sfran_results]);
    }
    
    /**
     * Get post types suitable for frontend UTM links.
     *
     * Excludes non-content post types that register as public but are
     * not real visitor-facing content (templates, navigation blocks, etc).
     *
     * @return array Associative array of post type names.
     */
    public static function get_frontend_post_types() {
        $sfran_public_types = get_post_types(['public' => true], 'names');
        
        // Post types that register as public but are not visitor-facing content
        $sfran_excluded_types = [
            'attachment',
            'elementor_library',
            'e-landing-page',
            'wp_template',
            'wp_template_part',
            'wp_navigation',
            'wp_block',
            'wp_global_styles',
            'wp_font_face',
            'wp_font_family',
            'oembed_cache',
            'custom_css',
            'customize_changeset',
            'nav_menu_item',
            'revision',
            'user_request',
            'kadence_element',
            'fl-builder-template',
            'ct_template',
        ];
        
        foreach ($sfran_excluded_types as $sfran_type) {
            unset($sfran_public_types[$sfran_type]);
        }
        
        return $sfran_public_types;
    }
    
    /**
     * Get page IDs that should be excluded from the UTM page picker.
     *
     * These are functional pages created by WooCommerce and other plugins
     * that are technically published but not suitable UTM landing pages.
     *
     * @return array Array of post IDs to exclude.
     */
    public static function get_excluded_page_ids() {
        $sfran_excluded = [];
        
        // WooCommerce functional pages
        $sfran_wc_options = [
            'woocommerce_cart_page_id',
            'woocommerce_checkout_page_id',
            'woocommerce_myaccount_page_id',
            'woocommerce_terms_page_id',
            'woocommerce_checkout_privacy_policy_page_id',
            'woocommerce_checkout_pay_page_id',
            'woocommerce_view_order_page_id',
            'woocommerce_edit_address_page_id',
        ];
        
        foreach ($sfran_wc_options as $sfran_option) {
            $sfran_page_id = get_option($sfran_option);
            if ($sfran_page_id) {
                $sfran_excluded[] = absint($sfran_page_id);
            }
        }
        
        // WooCommerce may also store endpoint pages as children of My Account
        $sfran_myaccount_id = get_option('woocommerce_myaccount_page_id');
        if ($sfran_myaccount_id) {
            $sfran_children = get_children([
                'post_parent' => absint($sfran_myaccount_id),
                'post_type'   => 'page',
                'post_status' => 'publish',
                'fields'      => 'ids',
            ]);
            if (!empty($sfran_children)) {
                $sfran_excluded = array_merge($sfran_excluded, array_map('absint', (array) $sfran_children));
            }
        }
        
        // Privacy policy page
        $sfran_privacy_id = get_option('wp_page_for_privacy_policy');
        if ($sfran_privacy_id) {
            $sfran_excluded[] = absint($sfran_privacy_id);
        }
        
        return array_unique(array_filter($sfran_excluded));
    }
    
    /**
     * Check if a page is a functional/utility page (not real visitor content).
     *
     * Detects pages whose content is primarily a functional shortcode or block
     * from WooCommerce, directory plugins, login/account plugins, etc.
     * These pages are not suitable as UTM campaign landing pages.
     *
     * @param int $sfran_post_id Post ID to check.
     * @return bool True if the page is functional and should be excluded.
     */
    public static function is_functional_page($sfran_post_id) {
        $sfran_content = get_post_field('post_content', $sfran_post_id);
        if (empty($sfran_content)) {
            return false;
        }
        
        $sfran_content_lower = strtolower($sfran_content);
        
        // Functional shortcode patterns (account, checkout, cart, dashboard, login, forms)
        $sfran_functional_shortcodes = [
            // WooCommerce
            '[woocommerce_my_account',
            '[woocommerce_cart',
            '[woocommerce_checkout',
            '[woocommerce_order_tracking',
            'wp:woocommerce/cart',
            'wp:woocommerce/checkout',
            'wp:woocommerce/my-account',
            'wp:woocommerce/order-confirmation',
            // Classified Listing (RTCL)
            '[rtcl_my_account',
            '[rtcl_checkout',
            '[rtcl_listing_form',
            // Directorist
            '[directorist_user_dashboard',
            '[directorist_signin_signup',
            '[directorist_add_listing',
            '[directorist_search_listing',
            '[directorist_search_result',
            // GeoDirectory
            'wp:geodirectory/',
            '[gd_notifications',
            '[gd_simple_archive_item',
            // General patterns (catches many plugins)
            '_my_account]',
            '_signin]',
            '_signup]',
            '_signin_signup]',
            '_user_dashboard]',
            '_login]',
            '_register]',
            '_checkout]',
            '_order_tracking]',
            '_lost_password]',
            '_edit_account]',
            '_edit_address]',
            '_view_order]',
            '_payment_methods]',
            // EDD (Easy Digital Downloads)
            '[edd_login',
            '[edd_register',
            '[edd_profile_editor',
            '[purchase_history',
            // MemberPress
            '[mepr-login-form',
            '[mepr-account-form',
            // WP Job Manager
            '[submit_job_form',
            '[job_dashboard',
            // Licence portal
            '[sfr_licence_portal',
        ];
        
        foreach ($sfran_functional_shortcodes as $sfran_pattern) {
            if (strpos($sfran_content_lower, $sfran_pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * AJAX handler for getting taxonomies and terms for a post type
     */
    public static function ajax_get_taxonomies() {
        check_ajax_referer('sfran_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized', 'sfr-analytics')]);
        }
        
        $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : '';
        
        if (empty($post_type)) {
            wp_send_json_success(['taxonomies' => []]);
        }
        
        $sfran_taxonomies = get_object_taxonomies($post_type, 'objects');
        $sfran_result = [];
        
        foreach ($sfran_taxonomies as $sfran_tax) {
            // Only include hierarchical (category-like) taxonomies with terms
            if (!$sfran_tax->hierarchical || !$sfran_tax->public) {
                continue;
            }
            
            $sfran_terms = get_terms([
                'taxonomy'   => $sfran_tax->name,
                'hide_empty' => true,
                'number'     => 100,
                'orderby'    => 'name',
            ]);
            
            if (is_wp_error($sfran_terms) || empty($sfran_terms)) {
                continue;
            }
            
            $sfran_term_list = [];
            foreach ($sfran_terms as $sfran_term) {
                $sfran_term_list[] = [
                    'id'    => $sfran_term->term_id,
                    'name'  => $sfran_term->name,
                    'count' => $sfran_term->count,
                ];
            }
            
            $sfran_result[] = [
                'name'   => $sfran_tax->name,
                'label'  => $sfran_tax->labels->singular_name,
                'terms'  => $sfran_term_list,
            ];
        }
        
        wp_send_json_success(['taxonomies' => $sfran_result]);
    }

    /**
     * Show a warm "honest review" notice.
     *
     * Requirements:
     * - Only on this plugin's own admin dashboard page
     * - Admin-only
     * - Shared state across both SFR plugins (no notice stacking)
     * - Snooze (14 days) and permanent dismiss
     * - First prompt after 10 days from first activation (seeded once)
     */
    public static function maybe_show_honest_review_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Prevent stacking if both plugins are installed and both hook admin_notices.
        if (
            !empty($GLOBALS['sfran_review_notice_shown'])
            || !empty($GLOBALS['sfr_review_notice_shown'])
            || !empty($GLOBALS['sfranh_review_notice_shown'])
        ) {
            return;
        }

        // Only show on SFR Analytics dashboard.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page slug check.
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if ($page !== 'sfran-dashboard') {
            return;
        }

        $seed_at = (int) get_option('sfr_review_prompt_seed_at', 0);
        if ($seed_at <= 0) {
            // Backfill seed time from earliest stored analytics activity.
            // This avoids the case where the prompt code was added after the plugin was already active.
            global $wpdb;
            $table = $wpdb->prefix . 'sfran_analytics';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table name from $wpdb->prefix; MIN() lookup for review prompt seed.
            $min_viewed_at = $wpdb->get_var("SELECT MIN(viewed_at) FROM {$table}");
            if (!empty($min_viewed_at)) {
                $ts = strtotime((string) $min_viewed_at);
                if ($ts !== false && $ts > 0) {
                    update_option('sfr_review_prompt_seed_at', (int) $ts, false);
                    $seed_at = (int) $ts;
                }
            }
        }
        if ($seed_at <= 0) {
            return;
        }

        $days_after = 10;
        if (time() < ($seed_at + ($days_after * DAY_IN_SECONDS))) {
            return;
        }

        $user_id = get_current_user_id();
        $state_key = 'sfr_review_prompt_state';
        $state = get_user_meta($user_id, $state_key, true);
        if (!is_array($state)) {
            $state = [];
        }

        if (!empty($state['dismissed'])) {
            return;
        }

        if (!empty($state['snoozed_until']) && is_numeric($state['snoozed_until'])) {
            if (time() < (int) $state['snoozed_until']) {
                return;
            }
        }

        $write_review_url = wp_nonce_url(
            admin_url('admin-post.php?action=sfr_review_notice&review_action=review&review_target=analytics'),
            'sfr_review_notice_nonce'
        );
        $dismiss_url = wp_nonce_url(
            admin_url('admin-post.php?action=sfr_review_notice&review_action=dismiss'),
            'sfr_review_notice_nonce'
        );
        $snooze_url = wp_nonce_url(
            admin_url('admin-post.php?action=sfr_review_notice&review_action=snooze'),
            'sfr_review_notice_nonce'
        );

        $GLOBALS['sfran_review_notice_shown'] = true;

        echo '<div class="notice notice-info sfr-review-prompt" style="border-left: 4px solid #2271b1;">';
        echo '<p>' . esc_html__("Hi, I'm Richard — an independent WordPress developer. If SFR Analytics is saving you time, a quick honest review on WordPress.org would mean a lot. Thank you!", 'sfr-analytics') . '</p>';
        echo '<p style="margin: 10px 0 0;">';
        echo '<a class="button button-primary" href="' . esc_url($write_review_url) . '">' . esc_html__('Write an honest review', 'sfr-analytics') . '</a> ';
        echo '<a class="button" href="' . esc_url($snooze_url) . '">' . esc_html__('Maybe later', 'sfr-analytics') . '</a> ';
        echo '<a class="button" href="' . esc_url($dismiss_url) . '">' . esc_html__('No thanks', 'sfr-analytics') . '</a>';
        echo '</p>';
        echo '</div>';
    }

    /**
     * Optional storage cleanup prompt after update.
     *
     * Shown only on this plugin's screens, and only when the analytics table
     * is large or has unused InnoDB overhead. Never deletes data automatically.
     */
    public static function maybe_show_storage_notice() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page slug check.
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (!in_array($page, ['sfran-dashboard', 'sfran-settings', 'sfran-campaigns'], true)) {
            return;
        }

        if (get_user_meta(get_current_user_id(), 'sfran_storage_notice_dismissed', true)) {
            return;
        }

        if (!function_exists('sfran_storage_looks_heavy') || !sfran_storage_looks_heavy()) {
            return;
        }

        $settings_url = admin_url('admin.php?page=sfran-settings#sfran-database-usage');
        $dismiss_url  = wp_nonce_url(
            admin_url('admin-post.php?action=sfran_dismiss_storage_notice'),
            'sfran_dismiss_storage_notice'
        );

        echo '<div class="notice notice-info">';
        echo '<p><strong>' . esc_html__('SFR Analytics: optional storage cleanup', 'sfr-analytics') . '</strong></p>';
        echo '<p>' . esc_html__('Your analytics table is using a lot of disk space. Dashboard stats already ignore bots. To free space, open Settings and use Delete Bots & Unverified Now, then Reclaim Disk Space. Verified human visits are kept. Nothing is deleted unless you choose to.', 'sfr-analytics') . '</p>';
        echo '<p>';
        echo '<a class="button button-primary" href="' . esc_url($settings_url) . '">' . esc_html__('Open Settings', 'sfr-analytics') . '</a> ';
        echo '<a class="button" href="' . esc_url($dismiss_url) . '">' . esc_html__('Dismiss', 'sfr-analytics') . '</a>';
        echo '</p>';
        echo '</div>';
    }

    /**
     * Dismiss the optional storage cleanup notice.
     */
    public static function handle_dismiss_storage_notice() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'sfr-analytics'));
        }

        if (!wp_verify_nonce(
            isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '',
            'sfran_dismiss_storage_notice'
        )) {
            wp_die(esc_html__('Invalid nonce.', 'sfr-analytics'));
        }

        update_user_meta(get_current_user_id(), 'sfran_storage_notice_dismissed', 1);

        $redirect = wp_get_referer();
        if (!$redirect) {
            $redirect = admin_url('admin.php?page=sfran-settings');
        }
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Handle dismiss/snooze for the shared review notice.
     */
    public static function handle_review_notice_action() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'sfr-analytics'));
        }

        $review_action = isset($_GET['review_action']) ? sanitize_text_field(wp_unslash($_GET['review_action'])) : '';
        if (!in_array($review_action, ['dismiss', 'snooze', 'review'], true)) {
            wp_die(esc_html__('Invalid action.', 'sfr-analytics'));
        }

        if (!wp_verify_nonce(
            isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '',
            'sfr_review_notice_nonce'
        )) {
            wp_die(esc_html__('Invalid nonce.', 'sfr-analytics'));
        }

        $review_target = isset($_GET['review_target']) ? sanitize_text_field(wp_unslash($_GET['review_target'])) : '';
        if (!in_array($review_target, ['analytics', 'hub'], true)) {
            // For dismiss/snooze we don't require review_target.
            if ($review_action === 'review') {
                wp_die(esc_html__('Invalid review target.', 'sfr-analytics'));
            }
            $review_target = 'analytics';
        }

        $review_url = ($review_target === 'hub')
            ? 'https://wordpress.org/support/plugin/sfr-analytics-hub/reviews/'
            : 'https://wordpress.org/support/plugin/sfr-analytics/reviews/';

        $user_id = get_current_user_id();
        $state_key = 'sfr_review_prompt_state';
        $state = get_user_meta($user_id, $state_key, true);
        if (!is_array($state)) {
            $state = [];
        }

        if ($review_action === 'dismiss') {
            $state['dismissed'] = true;
            unset($state['snoozed_until']);
        } elseif ($review_action === 'snooze' || $review_action === 'review') {
            $state['dismissed'] = false;
            $state['snoozed_until'] = time() + (14 * DAY_IN_SECONDS);
        }

        update_user_meta($user_id, $state_key, $state);

        if ($review_action === 'review') {
            $parsed = wp_parse_url($review_url);
            $host = $parsed['host'] ?? '';
            $scheme = $parsed['scheme'] ?? '';
            if ($host !== 'wordpress.org' || $scheme !== 'https') {
                wp_die(esc_html__('Invalid redirect URL.', 'sfr-analytics'));
            }
            add_filter(
                'allowed_redirect_hosts',
                static function ($hosts) {
                    $hosts[] = 'wordpress.org';
                    return $hosts;
                }
            );
            wp_safe_redirect($review_url);
            exit;
        }

        $redirect = admin_url('admin.php?page=sfran-dashboard');
        if (!empty($_SERVER['HTTP_REFERER'])) {
            $redirect = esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
        }
        wp_safe_redirect($redirect);
        exit;
    }
}
