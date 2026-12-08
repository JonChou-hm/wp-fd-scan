<?php
/**
 * Content Protection Module
 *
 * Handles content protection, overlay CPT, teaser logic, and settings.
 *
 * @package MemberMagix
 */

declare(strict_types=1);

namespace MemberMagix\Module;

if (!defined('ABSPATH')) {
    exit;
}

class ContentProtection {

    /**
     * Plugin activation: create tables, CPT, default overlay, options.
     */
    public static function activate(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Base table: mmax_tokens (magic link tokens)
        $db_tables = [
            'mmax_tokens' => "CREATE TABLE {$wpdb->prefix}mmax_tokens (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                user_id bigint(20) DEFAULT NULL,
                token varchar(255) NOT NULL,
                expires_at datetime NOT NULL,
                redirect_url text,
                used tinyint(1) DEFAULT 0,
                used_count int(10) UNSIGNED NOT NULL DEFAULT 0,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY token (token),
                KEY expires_at (expires_at),
                KEY used (used),
                UNIQUE KEY user_active_token (user_id, used, expires_at)
            ) $charset_collate;",
        ];

        // Allow add-ons to register additional tables during activation.
        $db_tables = apply_filters('mmax_db_tables', $db_tables);

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        foreach ($db_tables as $sql) {
            dbDelta($sql);
        }

        // Upgrade existing tables if needed
        self::upgrade_database();

        // Migrate from old prefixes if applicable
        self::migrate_from_ssm();
        self::migrate_from_mmx();

        // Set default options
        add_option('mmax_overlay_settings', [
            'teaser_height' => 300,
            'blur_start' => 400,
            'blur_radius' => 5,
            'blur_gradient_height' => 150,
        ]);

        // Record first activation time (used for review prompt delay)
        if (!get_option('mmax_installed_at')) {
            add_option('mmax_installed_at', time());
        }

        // Schedule cron for token cleanup
        if (!wp_next_scheduled('mmax_cleanup_expired_tokens')) {
            wp_schedule_event(time(), 'hourly', 'mmax_cleanup_expired_tokens');
        }

        // Flush rewrite rules for CPT
        flush_rewrite_rules();
    }

    /**
     * Migrate data from old ssm_ prefix to new mmax_ prefix.
     * Runs on activation for existing installations upgrading from v2.x.
     */
    private static function migrate_from_ssm(): void {
        // Skip if already migrated
        if (get_option('mmax_migrated_from_ssm')) {
            return;
        }

        global $wpdb;

        // Check if old tables exist
        $old_tokens = $wpdb->prefix . 'ssm_tokens';
        $new_tokens = $wpdb->prefix . 'mmax_tokens';
        $old_levels = $wpdb->prefix . 'ssm_levels';
        $new_levels = $wpdb->prefix . 'mmax_levels';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration check, table name from $wpdb->prefix.
        $old_tokens_exists = $wpdb->get_var("SHOW TABLES LIKE '$old_tokens'") === $old_tokens;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration check, table name from $wpdb->prefix.
        $new_tokens_has_data = (int) $wpdb->get_var("SELECT COUNT(*) FROM $new_tokens") > 0;

        // Rename tables if old exists and new is empty
        if ($old_tokens_exists && !$new_tokens_has_data) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration, table names from $wpdb->prefix.
            $wpdb->query("INSERT INTO $new_tokens SELECT * FROM $old_tokens");
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration cleanup.
            $wpdb->query("DROP TABLE IF EXISTS $old_tokens");
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration check, table name from $wpdb->prefix.
        $old_levels_exists = $wpdb->get_var("SHOW TABLES LIKE '$old_levels'") === $old_levels;
        if ($old_levels_exists) {
            // Migrate any data from old levels table (old schema was simpler)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration, table name from $wpdb->prefix.
            $old_data = $wpdb->get_results("SELECT * FROM $old_levels");
            if (!empty($old_data)) {
                foreach ($old_data as $row) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
                    $wpdb->replace($new_levels, [
                        'id' => $row->id,
                        'name' => $row->name,
                        'description' => $row->description ?? '',
                        'access_rank' => 0,
                        'is_free' => 1,
                        'status' => 'active',
                    ], ['%d', '%s', '%s', '%d', '%d', '%s']);
                }
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration cleanup.
            $wpdb->query("DROP TABLE IF EXISTS $old_levels");
        }

        // Migrate post meta keys: ssm_* -> mmax_*
        $ssm_post_meta_keys = [
            'ssm_protection_enabled' => 'mmax_protection_enabled',
            'ssm_overlay_id' => 'mmax_overlay_id',
            'ssm_teaser_height' => 'mmax_teaser_height',
            'ssm_blur_start' => 'mmax_blur_start',
            'ssm_blur_radius' => 'mmax_blur_radius',
            'ssm_protected_custom_fields' => 'mmax_protected_custom_fields',
            '_ssm_is_default' => '_mmax_is_default',
        ];

        foreach ($ssm_post_meta_keys as $old_key => $new_key) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
                $new_key,
                $old_key
            ));
        }

        // Migrate user meta keys: ssm_* -> mmax_*
        $ssm_user_meta_keys = [
            'ssm_terms_accepted' => 'mmax_terms_accepted',
            'ssm_last_login' => 'mmax_last_login',
            'ssm_admin_log' => 'mmax_admin_log',
        ];

        foreach ($ssm_user_meta_keys as $old_key => $new_key) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->usermeta} SET meta_key = %s WHERE meta_key = %s",
                $new_key,
                $old_key
            ));
        }

        // Migrate options: ssm_* -> mmax_*
        $ssm_options = [
            'ssm_overlay_settings' => 'mmax_overlay_settings',
            'ssm_terms_page_url' => 'mmax_terms_page_url',
            'ssm_from_email' => 'mmax_from_email',
            'ssm_from_name' => 'mmax_from_name',
        ];

        foreach ($ssm_options as $old_key => $new_key) {
            $old_value = get_option($old_key);
            if ($old_value !== false) {
                update_option($new_key, $old_value);
                delete_option($old_key);
            }
        }

        // Migrate CPT: post_type = 'ssm_overlay' -> 'mmax_overlay'
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
        $wpdb->query("UPDATE {$wpdb->posts} SET post_type = 'mmax_overlay' WHERE post_type = 'ssm_overlay'");

        // Clear old cron hook
        wp_clear_scheduled_hook('ssm_cleanup_expired_tokens');

        // Delete old transients
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration cleanup.
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_ssm\_%' OR option_name LIKE '\_transient\_timeout\_ssm\_%'");

        // Flag migration as complete
        update_option('mmax_migrated_from_ssm', true);
    }

    /**
     * Migrate data from mmx_ prefix to mmax_ prefix.
     * Runs on activation for existing installations upgrading from pre-WP.org versions.
     */
    private static function migrate_from_mmx(): void {
        if (get_option('mmax_migrated_from_mmx')) {
            return;
        }

        global $wpdb;

        // Check if old mmx_ tables exist
        $old_tokens = $wpdb->prefix . 'mmx_tokens';
        $new_tokens = $wpdb->prefix . 'mmax_tokens';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration check.
        $old_exists = $wpdb->get_var("SHOW TABLES LIKE '$old_tokens'") === $old_tokens;

        if ($old_exists) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration check.
            $new_has_data = (int) $wpdb->get_var("SELECT COUNT(*) FROM $new_tokens") > 0;

            if (!$new_has_data) {
                // Rename tables: mmx_* -> mmax_*
                $tables = ['tokens', 'levels', 'subscriptions'];
                foreach ($tables as $table) {
                    $old_table = $wpdb->prefix . 'mmx_' . $table;
                    $new_table = $wpdb->prefix . 'mmax_' . $table;
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration.
                    $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$old_table'") === $old_table;
                    if ($table_exists) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Migration.
                        $wpdb->query("RENAME TABLE `$old_table` TO `$new_table`");
                    }
                }
            }
        }

        // Migrate post meta keys: mmx_* -> mmax_*
        $mmx_post_meta_keys = [
            'mmx_protection_enabled' => 'mmax_protection_enabled',
            'mmx_overlay_id' => 'mmax_overlay_id',
            'mmx_blur_radius' => 'mmax_blur_radius',
            'mmx_required_level_id' => 'mmax_required_level_id',
            '_mmx_is_default' => '_mmax_is_default',
        ];

        foreach ($mmx_post_meta_keys as $old_key => $new_key) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
                $new_key,
                $old_key
            ));
        }

        // Migrate user meta keys: mmx_* -> mmax_*
        $mmx_user_meta_keys = [
            'mmx_terms_accepted' => 'mmax_terms_accepted',
            '_mmx_terms_accepted' => '_mmax_terms_accepted',
            'mmx_stripe_customer_id' => 'mmax_stripe_customer_id',
            'mmx_session_replaced' => 'mmax_session_replaced',
            'mmx_manual_tier_override' => 'mmax_manual_tier_override',
        ];

        foreach ($mmx_user_meta_keys as $old_key => $new_key) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->usermeta} SET meta_key = %s WHERE meta_key = %s",
                $new_key,
                $old_key
            ));
        }

        // Migrate options: mmx_* -> mmax_*
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration, bulk option rename.
        $mmx_options = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'mmx\_%'"
        );

        foreach ($mmx_options as $option) {
            $new_name = 'mmax_' . substr($option->option_name, 4); // Strip 'mmx_', prepend 'mmax_'
            if (get_option($new_name) === false) {
                update_option($new_name, maybe_unserialize($option->option_value));
            }
            delete_option($option->option_name);
        }

        // Migrate CPT: post_type = 'mmx_overlay' -> 'mmax_overlay'
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration.
        $wpdb->query("UPDATE {$wpdb->posts} SET post_type = 'mmax_overlay' WHERE post_type = 'mmx_overlay'");

        // Clear old cron hook and reschedule
        wp_clear_scheduled_hook('mmx_cleanup_expired_tokens');

        // Migrate transients
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Migration cleanup.
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_mmx\_%' OR option_name LIKE '\_transient\_timeout\_mmx\_%'");

        update_option('mmax_migrated_from_mmx', true);
    }

    /**
     * Upgrade database schema for existing installations.
     */
    private static function upgrade_database(): void {
        global $wpdb;
        
        $tokens_table = $wpdb->prefix . 'mmax_tokens';
        
        // Check if 'used' column exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INFORMATION_SCHEMA query.
        $column_exists = $wpdb->get_results($wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'used'",
            DB_NAME,
            $tokens_table
        ));
        
        if (empty($column_exists)) {
            // Add 'used' column to existing table
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Database upgrade, table name from $wpdb->prefix.
            $wpdb->query("ALTER TABLE $tokens_table ADD COLUMN used tinyint(1) DEFAULT 0");
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Database upgrade, table name from $wpdb->prefix.
            $wpdb->query("ALTER TABLE $tokens_table ADD INDEX used (used)");
        }
        
        // Check if 'used_count' column exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INFORMATION_SCHEMA query.
        $used_count_exists = $wpdb->get_results($wpdb->prepare(
            "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'used_count'",
            DB_NAME,
            $tokens_table
        ));

        if (empty($used_count_exists)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Database upgrade, table name from $wpdb->prefix.
            $wpdb->query("ALTER TABLE $tokens_table ADD COLUMN used_count int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER used");
        }

        // Check if unique constraint exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INFORMATION_SCHEMA query.
        $constraint_exists = $wpdb->get_results($wpdb->prepare(
            "SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND CONSTRAINT_NAME = 'user_active_token'",
            DB_NAME,
            $tokens_table
        ));
        
        if (empty($constraint_exists)) {
            // Add unique constraint to prevent duplicate active tokens
            try {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Database upgrade, table name from $wpdb->prefix.
                $wpdb->query("ALTER TABLE $tokens_table ADD UNIQUE KEY user_active_token (user_id, used, expires_at)");
            } catch (Exception $e) {
                // If constraint fails (e.g., duplicate data exists), clean up duplicates first
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Database upgrade cleanup, table name from $wpdb->prefix.
                $wpdb->query("DELETE t1 FROM $tokens_table t1 INNER JOIN $tokens_table t2 WHERE t1.id > t2.id AND t1.user_id = t2.user_id AND t1.used = t2.used AND t1.expires_at = t2.expires_at");
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Database upgrade, table name from $wpdb->prefix.
                $wpdb->query("ALTER TABLE $tokens_table ADD UNIQUE KEY user_active_token (user_id, used, expires_at)");
            }
        }
    }

    /**
     * Plugin deactivation: cleanup if needed.
     */
    public static function deactivate(): void {
        // Clear scheduled cron hooks
        wp_clear_scheduled_hook('mmax_cleanup_expired_tokens');

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Initialize module: hooks, CPT, meta boxes, settings, REST API.
     */
    public static function init(): void {
        // Register CPT for overlays
        add_action('init', [__CLASS__, 'register_overlay_cpt']);

        // Register [mmax_cutoff] shortcode — renders empty for authenticated users with access
        add_shortcode('mmax_cutoff', [__CLASS__, 'render_cutoff_shortcode']);
        
        // Create default overlay on init if it doesn't exist
        add_action('init', [__CLASS__, 'create_default_overlay'], 20);
        
        // Meta box for content protection
        add_action('add_meta_boxes', [__CLASS__, 'add_protection_meta_box']);
        add_action('save_post', [__CLASS__, 'save_protection_meta_box']);
        
        // Settings registration (page is handled by top-level menu in membermagix.php)
        add_action('admin_init', [__CLASS__, 'register_settings']);
        
        // Overlay injection
        add_action('template_redirect', [__CLASS__, 'inject_overlay']);

        // REST API for JavaScript-rendered pages
        add_action('rest_api_init', [__CLASS__, 'register_rest_routes']);

        // Filter REST API responses for protected content
        add_filter('rest_prepare_post', [__CLASS__, 'filter_rest_content'], 10, 2);
        add_filter('rest_prepare_page', [__CLASS__, 'filter_rest_content'], 10, 2);
        
        // Register admin tabs via filter
        add_filter('mmax_admin_tabs', [__CLASS__, 'register_admin_tabs']);

        // WP-Cron: token cleanup
        add_action('mmax_cleanup_expired_tokens', ['MemberMagix\\Module\\MagicLink', 'cleanup_expired_tokens']);
    }

    /**
     * Register the mmax_overlay custom post type.
     */
    public static function register_overlay_cpt(): void {
        $labels = [
            'name' => __('MemberMagix Overlays', 'membermagix'),
            'singular_name' => __('MemberMagix Overlay', 'membermagix'),
            'menu_name' => __('Overlays', 'membermagix'),
            'add_new' => __('Add New Overlay', 'membermagix'),
            'add_new_item' => __('Add New MemberMagix Overlay', 'membermagix'),
            'edit_item' => __('Edit MemberMagix Overlay', 'membermagix'),
            'new_item' => __('New MemberMagix Overlay', 'membermagix'),
            'view_item' => __('View MemberMagix Overlay', 'membermagix'),
            'search_items' => __('Search MemberMagix Overlays', 'membermagix'),
            'not_found' => __('No overlays found', 'membermagix'),
            'not_found_in_trash' => __('No overlays found in trash', 'membermagix'),
        ];

        $args = [
            'labels' => $labels,
            'public' => false,
            'show_ui' => true,
            'show_in_menu' => 'mmax-settings', // Submenu under MemberMagix
            'capability_type' => 'post',
            'hierarchical' => false,
            'rewrite' => false,
            'supports' => ['title', 'editor'],
            'show_in_rest' => true, // Enable block editor
        ];

        register_post_type('mmax_overlay', $args);
    }

    /**
     * Create default overlay if it doesn't exist.
     */
    public static function create_default_overlay(): void {
        $default_overlay = get_posts([
            'post_type' => 'mmax_overlay',
            'post_status' => 'publish',
            'numberposts' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to find default overlay.
            'meta_query' => [
                [
                    'key' => '_mmax_is_default',
                    'value' => '1',
                    'compare' => '='
                ]
            ]
        ]);

        if (empty($default_overlay)) {
            $overlay_content = '<!-- wp:group {"style":{"spacing":{"blockGap":"30px"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
    <!-- wp:heading {"textAlign":"center","level":2} -->
    <h2 class="wp-block-heading has-text-align-center">Join to keep reading.</h2>
    <!-- /wp:heading -->

    <!-- wp:paragraph {"align":"center"} -->
    <p class="has-text-align-center">Sign up in seconds to access exclusive content and join the community. No password required.</p>
    <!-- /wp:paragraph -->

    <!-- wp:shortcode -->
    [mmax_membership_form]
    <!-- /wp:shortcode -->

    <!-- wp:paragraph {"align":"center","fontSize":"small"} -->
    <p class="has-text-align-center has-small-font-size">Already a member? Check your email for your magic login link.</p>
    <!-- /wp:paragraph -->
</div>
<!-- /wp:group -->';

            $post_id = wp_insert_post([
                'post_title' => __('Default Overlay', 'membermagix'),
                'post_content' => $overlay_content,
                'post_status' => 'publish',
                'post_type' => 'mmax_overlay',
            ]);

            if (!is_wp_error($post_id)) {
                update_post_meta($post_id, '_mmax_is_default', '1');
            }
        }
    }

    /**
     * Add meta box for content protection settings.
     */
    public static function add_protection_meta_box(): void {
        $post_types = apply_filters('mmax_protection_post_types', get_post_types(['public' => true]));

        foreach ($post_types as $post_type) {
            add_meta_box(
                'mmax_content_protection',
                __('Content Protection', 'membermagix'),
                [__CLASS__, 'render_protection_meta_box'],
                $post_type,
                'side',
                'high'
            );
        }
    }

    /**
     * Render the protection meta box.
     */
    public static function render_protection_meta_box($post): void {
        wp_nonce_field('mmax_protection_meta_box', 'mmax_protection_nonce');

        $protection_enabled = get_post_meta($post->ID, 'mmax_protection_enabled', true);
        $access_mode = ($protection_enabled === '1') ? 'protected' : 'public';

        ?>
        <div class="mmax-meta-box">
            <fieldset>
                <legend class="screen-reader-text"><?php esc_html_e('Content Access', 'membermagix'); ?></legend>
                <p>
                    <label>
                        <input type="radio" name="mmax_content_access" value="public" <?php checked($access_mode, 'public'); ?> />
                        <?php esc_html_e('Public', 'membermagix'); ?>
                        <span class="description">&mdash; <?php esc_html_e('visible to everyone', 'membermagix'); ?></span>
                    </label>
                </p>
                <p>
                    <label>
                        <input type="radio" name="mmax_content_access" value="protected" <?php checked($access_mode, 'protected'); ?> />
                        <?php esc_html_e('Protected', 'membermagix'); ?>
                        <span class="description">&mdash; <?php esc_html_e('free members only', 'membermagix'); ?></span>
                    </label>
                </p>
            </fieldset>
        </div>
        <?php
    }

    /**
     * Save the protection meta box data.
     */
    public static function save_protection_meta_box($post_id): void {
        // Security checks
        if (!isset($_POST['mmax_protection_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mmax_protection_nonce'])), 'mmax_protection_meta_box')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Save protection settings based on content access radio
        $access_mode = sanitize_text_field(wp_unslash($_POST['mmax_content_access'] ?? 'public'));

        if ($access_mode === 'public') {
            delete_post_meta($post_id, 'mmax_protection_enabled');
        } elseif ($access_mode === 'protected') {
            update_post_meta($post_id, 'mmax_protection_enabled', '1');
        }
    }

    /**
     * Add settings page for global defaults.
     */
    public static function add_settings_page(): void {
        add_options_page(
            __('Content Protection Settings', 'membermagix'),
            __('Content Protection', 'membermagix'),
            'manage_options',
            'mmax-content-protection',
            [__CLASS__, 'render_settings_page']
        );
    }

    /**
     * Register settings fields.
     */
    public static function register_settings(): void {
        register_setting('mmax_overlay_settings', 'mmax_overlay_settings', [
            'sanitize_callback' => [__CLASS__, 'sanitize_settings']
        ]);

        add_settings_section(
            'mmax_overlay_defaults',
            __('Default Overlay Settings', 'membermagix'),
            [__CLASS__, 'render_settings_section'],
            'mmax-content-protection'
        );

        // NOTE: teaser_height and blur_start are intentionally hidden from the UI.
        // They are still used in the backend and settings for legacy/compatibility reasons.
        // Do not remove from code unless you refactor all overlay/teaser logic.

        // add_settings_field for teaser_height and blur_start is omitted on purpose.

        add_settings_field(
            'blur_radius',
            __('Default Blur Radius (px)', 'membermagix'),
            [__CLASS__, 'render_blur_radius_field'],
            'mmax-content-protection',
            'mmax_overlay_defaults'
        );

        add_settings_field(
            'blur_gradient_height',
            __('Blur Gradient Height (px)', 'membermagix'),
            [__CLASS__, 'render_blur_gradient_height_field'],
            'mmax-content-protection',
            'mmax_overlay_defaults'
        );

        // Style tab settings
        register_setting('mmax_style_settings', 'mmax_style_settings', [
            'sanitize_callback' => [__CLASS__, 'sanitize_style_settings'],
        ]);

        add_settings_section(
            'mmax_style_section',
            __('Brand Colors', 'membermagix'),
            [__CLASS__, 'render_style_section'],
            'mmax-style-settings'
        );

        $color_fields = [
            'primary_color' => [__('Primary Button', 'membermagix'), '#E5A73D'],
            'primary_hover' => [__('Primary Hover', 'membermagix'), '#CC7E30'],
            'accent_color'  => [__('Accent', 'membermagix'), '#2BB5A0'],
            'accent_hover'  => [__('Accent Hover', 'membermagix'), '#1A6B60'],
            'text_color'    => [__('Text', 'membermagix'), '#1F1F1F'],
            'input_bg'      => [__('Input Background', 'membermagix'), '#F5F3EF'],
            'border_color'  => [__('Border', 'membermagix'), '#EBE3D8'],
            'panel_color'   => [__('Panel Background', 'membermagix'), '#ffffff'],
        ];

        foreach ($color_fields as $key => [$label, $default]) {
            add_settings_field(
                'mmax_style_' . $key,
                $label,
                function () use ($key, $default) {
                    self::render_color_field($key, $default);
                },
                'mmax-style-settings',
                'mmax_style_section'
            );
        }

        // Branding section on Style tab (opt-in, Guideline 10 compliant)
        // Registered in same settings group so it's saved with the Style form.
        register_setting('mmax_style_settings', 'mmax_show_branding', [
            'type' => 'boolean',
            'default' => false,
            'sanitize_callback' => 'rest_sanitize_boolean',
        ]);

        add_settings_section(
            'mmax_branding_section',
            __('Branding', 'membermagix'),
            function () {
                echo '<p>' . esc_html__('Optionally show a "Powered by MemberMagix" link on your overlays and emails.', 'membermagix') . '</p>';
            },
            'mmax-style-settings'
        );

        add_settings_field(
            'mmax_show_branding',
            __('Show Branding', 'membermagix'),
            function () {
                $checked = get_option('mmax_show_branding', false);
                ?>
                <label>
                    <input type="checkbox" name="mmax_show_branding" value="1" <?php checked($checked); ?> />
                    <?php esc_html_e('Display "Powered by MemberMagix" on overlays and emails', 'membermagix'); ?>
                </label>
                <?php
            },
            'mmax-style-settings',
            'mmax_branding_section'
        );

        // Blur settings section on Style tab
        add_settings_section(
            'mmax_blur_section',
            __('Overlay Blur', 'membermagix'),
            function () {
                echo '<p>' . esc_html__('Configure the blur effect applied to protected content behind the overlay.', 'membermagix') . '</p>';
            },
            'mmax-style-settings'
        );

        add_settings_field(
            'mmax_style_blur_radius',
            __('Blur Radius (px)', 'membermagix'),
            function () {
                $settings = get_option('mmax_style_settings', []);
                $defaults = get_option('mmax_overlay_settings', []);
                $value = $settings['blur_radius'] ?? $defaults['blur_radius'] ?? 5;
                ?>
                <input type="number" name="mmax_style_settings[blur_radius]" value="<?php echo esc_attr($value); ?>" min="0" max="20" />
                <p class="description"><?php esc_html_e('Blur intensity in pixels (0-20). Default: 5.', 'membermagix'); ?></p>
                <?php
            },
            'mmax-style-settings',
            'mmax_blur_section'
        );

        add_settings_field(
            'mmax_style_blur_gradient_height',
            __('Blur Gradient Height (px)', 'membermagix'),
            function () {
                $settings = get_option('mmax_style_settings', []);
                $defaults = get_option('mmax_overlay_settings', []);
                $value = $settings['blur_gradient_height'] ?? $defaults['blur_gradient_height'] ?? 150;
                ?>
                <input type="number" name="mmax_style_settings[blur_gradient_height]" value="<?php echo esc_attr($value); ?>" min="50" max="500" step="10" />
                <p class="description"><?php esc_html_e('Height of the blur transition zone (50-500). Default: 150.', 'membermagix'); ?></p>
                <?php
            },
            'mmax-style-settings',
            'mmax_blur_section'
        );
    }

    /**
     * Render the settings page.
     */
    public static function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Content Protection Settings', 'membermagix'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('mmax_overlay_settings');
                do_settings_sections('mmax-content-protection');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render settings section description.
     */
    public static function render_settings_section(): void {
        echo '<p>' . esc_html__('Configure default settings for content protection overlays. These settings will be used when no custom values are specified for individual posts.', 'membermagix') . '</p>';
    }

    /**
     * Render blur radius field.
     */
    public static function render_blur_radius_field(): void {
        $options = get_option('mmax_overlay_settings', []);
        $value = $options['blur_radius'] ?? 5;
        ?>
        <input type="number" name="mmax_overlay_settings[blur_radius]" value="<?php echo esc_attr($value); ?>" min="0" max="20" />
        <p class="description"><?php esc_html_e('Blur radius in pixels (0-20).', 'membermagix'); ?></p>
        <?php
    }

    /**
     * Render blur gradient height field.
     */
    public static function render_blur_gradient_height_field(): void {
        $options = get_option('mmax_overlay_settings', []);
        $value = $options['blur_gradient_height'] ?? 150;
        ?>
        <input type="number" name="mmax_overlay_settings[blur_gradient_height]" value="<?php echo esc_attr($value); ?>" min="50" max="500" step="10" />
        <p class="description"><?php esc_html_e('Height in pixels of the blur transition zone (50-500, default: 150).', 'membermagix'); ?></p>
        <?php
    }

    /**
     * Render the tabbed settings page (top-level menu callback).
     */
    /**
     * Register ContentProtection tabs via mmax_admin_tabs filter.
     *
     * @param array $tabs Existing tabs.
     * @return array Modified tabs.
     */
    public static function register_admin_tabs(array $tabs): array {
        $tabs['general'] = [
            'label'    => __('General', 'membermagix'),
            'callback' => [__CLASS__, 'render_tab_general'],
            'priority' => 20,
        ];
        $tabs['style'] = [
            'label'    => __('Style', 'membermagix'),
            'callback' => [__CLASS__, 'render_tab_style'],
            'priority' => 30,
        ];

        return $tabs;
    }

    /**
     * Render the General tab content.
     */
    public static function render_tab_general(): void {
        ?>
        <form method="post" action="options.php">
            <?php
            settings_fields('mmax_membership_forms');
            do_settings_sections('mmax-membership-forms');
            submit_button();
            ?>
        </form>
        <?php
    }

    /**
     * Render the Style tab content.
     */
    public static function render_tab_style(): void {
        ?>
        <form method="post" action="options.php">
            <?php
            settings_fields('mmax_style_settings');
            do_settings_sections('mmax-style-settings');

            submit_button();
            ?>
        </form>
        <?php
    }

    /**
     * Render style settings section description.
     */
    public static function render_style_section(): void {
        echo '<p>' . esc_html__('Customize the brand colors used by MemberMagix on the frontend. Leave blank to use defaults.', 'membermagix') . '</p>';
    }

    /**
     * Render a color picker field.
     */
    public static function render_color_field(string $key, string $default): void {
        $options = get_option('mmax_style_settings', []);
        $value = $options[$key] ?? '';
        ?>
        <input type="text" name="mmax_style_settings[<?php echo esc_attr($key); ?>]"
               value="<?php echo esc_attr($value); ?>"
               class="mmax-color-picker"
               data-default-color="<?php echo esc_attr($default); ?>" />
        <?php
    }

    /**
     * Sanitize style settings (validate hex colors).
     */
    public static function sanitize_style_settings(array $input): array {
        $sanitized = [];
        $allowed_keys = [
            'primary_color', 'primary_hover', 'accent_color', 'accent_hover',
            'text_color', 'input_bg', 'border_color', 'panel_color',
        ];

        foreach ($allowed_keys as $key) {
            if (!empty($input[$key])) {
                $color = sanitize_hex_color($input[$key]);
                if ($color) {
                    $sanitized[$key] = $color;
                }
            }
        }

        // Blur settings (saved alongside colors in style settings)
        if (isset($input['blur_radius'])) {
            $sanitized['blur_radius'] = max(0, min(20, absint($input['blur_radius'])));
        }
        if (isset($input['blur_gradient_height'])) {
            $sanitized['blur_gradient_height'] = max(50, min(500, absint($input['blur_gradient_height'])));
        }

        return $sanitized;
    }

    /**
     * Sanitize settings.
     */
    public static function sanitize_settings($input): array {
        $sanitized = [];
        $sanitized['teaser_height'] = absint($input['teaser_height'] ?? 300);
        $sanitized['blur_start'] = absint($input['blur_start'] ?? 400);
        $sanitized['blur_radius'] = absint($input['blur_radius'] ?? 5);
        $sanitized['blur_gradient_height'] = max(50, min(500, absint($input['blur_gradient_height'] ?? 150)));
        return $sanitized;
    }

    /**
     * Render the [mmax_cutoff] shortcode.
     *
     * For authenticated users with access, inject_overlay() returns early and
     * this handler runs — the marker vanishes. For unauthenticated users,
     * content is split server-side before shortcodes process, so this never fires.
     *
     * @return string Empty string.
     */
    public static function render_cutoff_shortcode(): string {
        return '';
    }

    /**
     * Extract a teaser from post content using block parsing.
     *
     * @param string $content Raw post_content.
     * @param int    $post_id Post ID.
     * @return string Rendered teaser HTML.
     */
    public static function extract_teaser(string $content, int $post_id): string {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with mmax_.
        $paragraph_count = (int) apply_filters('mmax_teaser_paragraph_count', 3, $post_id);

        // Try block parsing (WP 5.0+)
        $blocks = parse_blocks($content);
        $has_blocks = false;
        foreach ($blocks as $block) {
            if (!empty($block['blockName'])) {
                $has_blocks = true;
                break;
            }
        }

        if ($has_blocks) {
            $media_types = ['core/image', 'core/video', 'core/embed', 'core/cover', 'core/gallery'];
            $text_types = ['core/paragraph', 'core/heading', 'core/list', 'core/quote'];
            $collected = [];
            $text_count = 0;
            $found_media = false;

            foreach ($blocks as $block) {
                if (empty($block['blockName'])) {
                    continue;
                }
                // Collect first media block if in first few blocks
                if (!$found_media && in_array($block['blockName'], $media_types, true) && count($collected) < 5) {
                    $collected[] = $block;
                    $found_media = true;
                    continue;
                }
                // Collect text blocks
                if (in_array($block['blockName'], $text_types, true) && $text_count < $paragraph_count) {
                    $collected[] = $block;
                    $text_count++;
                }
                if ($text_count >= $paragraph_count) {
                    break;
                }
            }

            if (!empty($collected)) {
                $teaser_html = '';
                foreach ($collected as $block) {
                    $teaser_html .= render_block($block);
                }
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with mmax_.
                return apply_filters('mmax_teaser_content', $teaser_html, $post_id);
            }
        }

        // Classic editor fallback: split on double newlines
        $paragraphs = preg_split('/\n\s*\n/', $content);
        if (!empty($paragraphs)) {
            $teaser_paragraphs = array_slice($paragraphs, 0, $paragraph_count);
            $teaser_html = '';
            foreach ($teaser_paragraphs as $p) {
                $p = trim($p);
                if (!empty($p)) {
                    $teaser_html .= wpautop($p);
                }
            }
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with mmax_.
            return apply_filters('mmax_teaser_content', $teaser_html, $post_id);
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with mmax_.
        return apply_filters('mmax_teaser_content', '', $post_id);
    }

    /**
     * Extract teaser by splitting content at the [mmax_cutoff] shortcode marker.
     *
     * Runs on raw post_content before block rendering. If the marker is found,
     * everything above it is rendered as the teaser. If not found, returns false
     * to signal the caller to fall back to extract_teaser().
     *
     * @param string $content Raw post_content.
     * @param int    $post_id Post ID.
     * @return string|false Rendered teaser HTML, or false if no marker found.
     */
    private static function extract_teaser_at_cutoff(string $content, int $post_id) {
        $pos = strpos($content, '[mmax_cutoff]');
        if ($pos === false) {
            return false;
        }

        $teaser_raw = substr($content, 0, $pos);

        // Render the teaser through the standard WordPress content pipeline
        // without triggering the_content filters (which would cause recursion).
        $teaser_html = do_blocks($teaser_raw);
        $teaser_html = wptexturize($teaser_html);
        $teaser_html = do_shortcode($teaser_html);
        $teaser_html = wpautop($teaser_html);
        $teaser_html = shortcode_unautop($teaser_html);

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook is prefixed with mmax_.
        return apply_filters('mmax_teaser_content', $teaser_html, $post_id);
    }

    /**
     * Get overlay content from the default overlay.
     *
     * @param int $post_id The protected post ID (passed for filter context).
     * @return string Rendered overlay HTML.
     */
    public static function get_overlay_content(int $post_id): string {
        $overlay_content = '';
        $default_overlay = get_posts([
            'post_type' => 'mmax_overlay',
            'post_status' => 'publish',
            'numberposts' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to find default overlay.
            'meta_query' => [
                [
                    'key' => '_mmax_is_default',
                    'value' => '1',
                    'compare' => '='
                ]
            ]
        ]);
        if (!empty($default_overlay)) {
            // Process blocks and shortcodes only — skip text formatting filters
            // (wpautop, wptexturize, etc.) that corrupt shortcode HTML attributes.
            $overlay_content = do_shortcode(do_blocks($default_overlay[0]->post_content));
        }

        return $overlay_content;
    }

    /**
     * Sanitize HTML allowing post content tags plus Alpine.js directives and SVG icons.
     *
     * Used instead of wp_kses_post() for overlay/teaser content that contains
     * Alpine.js reactive attributes (x-data, x-show, @click, :class, etc.).
     *
     * @param string $html HTML to sanitize.
     * @return string Sanitized HTML.
     */
    public static function kses_overlay_content(string $html): string {
        // Alpine.js directive attributes to allow on all elements.
        $alpine_attrs = [
            'x-data' => true, 'x-show' => true, 'x-bind' => true, 'x-on' => true,
            'x-text' => true, 'x-html' => true, 'x-model' => true, 'x-ref' => true,
            'x-cloak' => true, 'x-init' => true, 'x-effect' => true, 'x-transition' => true,
            'x-if' => true, 'x-for' => true, 'x-id' => true, 'x-ignore' => true,
            'x-teleport' => true, 'x-modelable' => true,
            // Longhand x-on: directives (wp_kses cannot parse @ shorthand — @ is not
            // in the attribute name regex [a-zA-Z_:]). Use x-on: in templates instead.
            'x-on:click' => true, 'x-on:submit' => true, 'x-on:submit.prevent' => true,
            'x-on:click.prevent' => true, 'x-on:input' => true, 'x-on:change' => true,
            'x-on:keydown' => true, 'x-on:keyup' => true, 'x-on:focus' => true, 'x-on:blur' => true,
            // Shorthand :attr (colon IS valid as first char in kses attribute regex)
            ':class' => true, ':style' => true, ':disabled' => true, ':value' => true,
            ':href' => true, ':src' => true, ':id' => true, ':aria-label' => true,
        ];

        $allowed = wp_kses_allowed_html('post');

        // Add Alpine attributes to every allowed element.
        foreach ($allowed as $tag => $attrs) {
            if (is_array($attrs)) {
                $allowed[$tag] = array_merge($attrs, $alpine_attrs);
            }
        }

        // Form elements (rendered by shortcodes inside overlay content).
        $form_attrs = [
            'class' => true, 'id' => true, 'style' => true, 'data-*' => true,
            'aria-label' => true, 'aria-describedby' => true, 'role' => true,
        ];
        $allowed['form'] = array_merge($form_attrs, $alpine_attrs, [
            'method' => true, 'action' => true, 'autocomplete' => true,
            'enctype' => true, 'novalidate' => true, 'data-mmax-form' => true,
        ]);
        $allowed['input'] = array_merge($form_attrs, $alpine_attrs, [
            'type' => true, 'name' => true, 'value' => true, 'placeholder' => true,
            'required' => true, 'disabled' => true, 'checked' => true, 'readonly' => true,
            'maxlength' => true, 'minlength' => true, 'pattern' => true,
            'autocomplete' => true, 'tabindex' => true, 'autofocus' => true,
            'inputmode' => true, 'step' => true, 'min' => true, 'max' => true,
        ]);
        $allowed['button'] = array_merge($form_attrs, $alpine_attrs, [
            'type' => true, 'name' => true, 'value' => true, 'disabled' => true,
        ]);
        $allowed['select'] = array_merge($form_attrs, $alpine_attrs, [
            'name' => true, 'multiple' => true, 'disabled' => true, 'required' => true,
        ]);
        $allowed['option'] = array_merge($alpine_attrs, [
            'value' => true, 'selected' => true, 'disabled' => true,
        ]);
        $allowed['label'] = array_merge($form_attrs, $alpine_attrs, ['for' => true]);
        $allowed['textarea'] = array_merge($form_attrs, $alpine_attrs, [
            'name' => true, 'rows' => true, 'cols' => true, 'placeholder' => true,
            'required' => true, 'disabled' => true, 'readonly' => true,
            'maxlength' => true, 'minlength' => true,
        ]);

        // SVG support for icons (branding, success checkmark).
        $allowed['svg'] = array_merge([
            'xmlns' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true,
            'stroke-width' => true, 'style' => true, 'class' => true,
            'width' => true, 'height' => true,
        ], $alpine_attrs);
        $allowed['path'] = [
            'd' => true, 'fill' => true, 'stroke' => true,
            'stroke-linecap' => true, 'stroke-linejoin' => true, 'stroke-width' => true,
        ];

        return wp_kses($html, $allowed);
    }

    /**
     * Get the overlay footer HTML, filterable via mmax_overlay_footer_content.
     * Default: branding link if opt-in enabled via mmax_show_branding option.
     */
    private static function get_branding_footer(): string {
        $show_branding = get_option('mmax_show_branding', false);

        $html = '';
        if ($show_branding) {
            $html = '<div style="text-align:center;padding:18px 0 4px;opacity:.45;font:11px/1 -apple-system,BlinkMacSystemFont,sans-serif;pointer-events:auto">'
                . '<a href="https://membermagix.com/?utm_source=plugin&amp;utm_medium=branding&amp;utm_campaign=free-tier&amp;utm_content=overlay-footer" target="_blank" rel="noopener" style="color:inherit;text-decoration:none;display:inline-flex;align-items:center;gap:4px">'
                . 'Powered by <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:11px;height:11px"><path d="M8.03 4.46c-.29 1.28.55 3.46 1.97 3.46 1.41 0 2.25-2.18 1.96-3.46-.22-.98-1.08-1.63-1.96-1.63-.89 0-1.74.65-1.97 1.63zm-4.13.9c-.25 1.08.47 2.93 1.67 2.93s1.92-1.85 1.67-2.93c-.19-.83-.92-1.39-1.67-1.39s-1.48.56-1.67 1.39zm8.86 0c-.25 1.08.47 2.93 1.66 2.93 1.2 0 1.92-1.85 1.67-2.93-.19-.83-.92-1.39-1.67-1.39-.74 0-1.47.56-1.66 1.39zm-.59 11.43l1.25-4.3C14.2 10 12.71 8.47 10 8.47c-2.72 0-4.21 1.53-3.44 4.02l1.26 4.3C8.05 17.51 9 18 10 18c.98 0 1.94-.49 2.17-1.21zm-6.1-7.63c-.49.67-.96 1.83-.42 3.59l1.12 3.79c-.34.2-.77.31-1.2.31-.85 0-1.65-.41-1.85-1.03l-1.07-3.65c-.65-2.11.61-3.4 2.92-3.4.27 0 .54.02.79.06-.1.1-.2.22-.29.33zm8.35-.39c2.31 0 3.58 1.29 2.92 3.4l-1.07 3.65c-.2.62-1 1.03-1.85 1.03-.43 0-.86-.11-1.2-.31l1.11-3.77c.55-1.78.08-2.94-.42-3.61-.08-.11-.18-.23-.28-.33.25-.04.51-.06.79-.06z"/></svg> membermagix.com</a></div>';
        }

        return self::kses_overlay_content(apply_filters('mmax_overlay_footer_content', $html));
    }

    /**
     * Inject overlay for protected content.
     * Replaces full content with teaser for unauthenticated users (server-side).
     * For logged-in users, checks access via the mmax_user_has_access filter.
     */
    public static function inject_overlay(): void {
        // Always send no-cache headers for protected content
        \MemberMagix\Module\MagicLink::set_no_cache_headers();
        if (is_admin()) {
            return;
        }

        global $post;
        if (!$post) {
            return;
        }

        $protection_enabled = get_post_meta($post->ID, 'mmax_protection_enabled', true);
        if (!$protection_enabled) {
            return;
        }

        // For logged-in users, check access via filterable hook.
        // Base grants access to any logged-in user; add-ons can override via this filter.
        $is_logged_in_no_access = false;
        if (is_user_logged_in()) {
            $has_access = apply_filters('mmax_user_has_access', true, get_current_user_id(), $post->ID);
            if ($has_access) {
                return;
            }
            $is_logged_in_no_access = true;
        }

        // Get blur settings from Style tab, falling back to legacy overlay settings
        $style = get_option('mmax_style_settings', []);
        $defaults = get_option('mmax_overlay_settings', []);
        $blur_radius = $style['blur_radius'] ?? $defaults['blur_radius'] ?? 5;
        $blur_gradient_height = $style['blur_gradient_height'] ?? $defaults['blur_gradient_height'] ?? 150;
        $panel_color = $defaults['panel_color'] ?? '#ffffff';
        $panel_padding = $defaults['panel_padding'] ?? '2rem';
        $protected_post_id = $post->ID;

        $overlay_content = apply_filters(
            'mmax_overlay_panel',
            self::get_overlay_content($post->ID),
            $post->ID,
            $is_logged_in_no_access
        );

        if ($overlay_content) {
            // Inject overlay CSS via wp_add_inline_style for WP.org compliance.
            // Priority 11: runs after mmax-subscription-form is enqueued at default priority 10.
            add_action('wp_enqueue_scripts', function() use ($blur_radius, $blur_gradient_height, $panel_color, $panel_padding) {
                $css = ':root {'
                    . '--mmax-blur-radius:' . esc_attr($blur_radius) . 'px;'
                    . '--mmax-blur-gradient-height:' . esc_attr($blur_gradient_height) . 'px;'
                    . '--mmax-panel-color:' . esc_attr($panel_color) . ';'
                    . '--mmax-panel-padding:' . esc_attr($panel_padding) . ';'
                    . '--mmax-layer-blur:calc(var(--mmax-blur-radius) / 2);'
                    . '}'
                    . '.mmax-protected-content{position:relative;display:flow-root}'
                    . '.mmax-blur-zone{position:absolute;bottom:0;left:0;right:0;height:var(--mmax-blur-gradient-height);pointer-events:none}'
                    . '.mmax-blur-layer{position:absolute;left:0;right:0;bottom:0;backdrop-filter:blur(var(--mmax-layer-blur));-webkit-backdrop-filter:blur(var(--mmax-layer-blur));-webkit-mask-image:linear-gradient(to bottom,transparent,black);mask-image:linear-gradient(to bottom,transparent,black)}'
                    . '.mmax-blur-layer-0{height:100%}'
                    . '.mmax-blur-layer-1{height:75%}'
                    . '.mmax-blur-layer-2{height:50%}'
                    . '.mmax-blur-layer-3{height:25%}'
                    . '.mmax-blur-fade{display:none}'
                    . '.mmax-protection-panel{background-color:var(--mmax-panel-color);position:relative;left:50%;transform:translateX(-50%);width:100vw;margin-top:-30px;padding-top:30px}'
                    . '.mmax-protection-panel::before{content:\'\';position:absolute;bottom:100%;left:0;right:0;height:var(--mmax-blur-gradient-height);background:linear-gradient(to bottom,transparent 50%,var(--mmax-panel-color));pointer-events:none}'
                    . '.mmax-protection-panel-inner{padding:var(--mmax-panel-padding);max-width:600px;margin:0 auto}';
                wp_add_inline_style('mmax-subscription-form', $css);
            }, 11);

            // SERVER-SIDE content replacement: replace full content with teaser + inline panel
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WP filter.
            add_filter('the_content', function($content) use ($protected_post_id, $overlay_content) {
                // Guard: only filter the protected post, not overlay content
                if (get_the_ID() !== $protected_post_id) {
                    return $content;
                }
                $raw_content = get_post_field('post_content', $protected_post_id);

                // Try cutoff marker first, fall back to block-count teaser
                $teaser = self::extract_teaser_at_cutoff($raw_content, $protected_post_id);
                if ($teaser === false) {
                    $teaser = self::extract_teaser($raw_content, $protected_post_id);
                }

                $blur_zone = '<div class="mmax-blur-zone">'
                    . '<div class="mmax-blur-layer mmax-blur-layer-0"></div>'
                    . '<div class="mmax-blur-layer mmax-blur-layer-1"></div>'
                    . '<div class="mmax-blur-layer mmax-blur-layer-2"></div>'
                    . '<div class="mmax-blur-layer mmax-blur-layer-3"></div>'
                    . '<div class="mmax-blur-fade"></div>'
                    . '</div>';

                // Sanitize: teaser is post content (wp_kses_post), overlay allows Alpine.js + forms.
                return '<div class="mmax-protection-wrapper">'
                    . '<div class="mmax-protected-content">' . wp_kses_post($teaser) . $blur_zone . '</div>'
                    . '<div class="mmax-protection-panel"><div class="mmax-protection-panel-inner">' . self::kses_overlay_content($overlay_content) . self::get_branding_footer() . '</div></div>'
                    . '</div>';
            }, 999);
        }
    }

    /**
     * Filter REST API responses for protected content.
     *
     * @param \WP_REST_Response $response The response object.
     * @param \WP_Post          $post     The post object.
     * @return \WP_REST_Response
     */
    public static function filter_rest_content(\WP_REST_Response $response, \WP_Post $post): \WP_REST_Response {
        $protection_enabled = get_post_meta($post->ID, 'mmax_protection_enabled', true);
        if (!$protection_enabled) {
            return $response;
        }

        // Check access for logged-in users (mirrors inject_overlay logic)
        if (is_user_logged_in()) {
            $has_access = apply_filters('mmax_user_has_access', true, get_current_user_id(), $post->ID);
            if ($has_access) {
                return $response; // User has access, return full content
            }
            // User is logged in but lacks access — fall through to teaser
        }

        $data = $response->get_data();
        $raw_teaser = self::extract_teaser_at_cutoff($post->post_content, $post->ID);
        if ($raw_teaser === false) {
            $raw_teaser = self::extract_teaser($post->post_content, $post->ID);
        }

        $teaser = wp_kses_post($raw_teaser);
        if (isset($data['content'])) {
            $data['content']['rendered'] = $teaser;
            $data['content']['protected'] = true;
        }

        $response->set_data($data);
        return $response;
    }

    /**
     * Register REST API routes for JavaScript-rendered pages.
     */
    public static function register_rest_routes(): void {
        // Public: serves overlay styling/content for JS-rendered pages. Access control enforced in callback.
        register_rest_route('mmax/v1', '/overlay/(?P<post_id>\d+)', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'get_overlay_data'],
            'permission_callback' => '__return_true',
        ]);

    }

    /**
     * Get overlay data for REST API.
     */
    public static function get_overlay_data($request): \WP_REST_Response {
        $post_id = (int) $request->get_param('post_id');

        if (!get_post($post_id)) {
            return new \WP_REST_Response(['error' => 'Post not found'], 404);
        }

        $protection_enabled = get_post_meta($post_id, 'mmax_protection_enabled', true);
        if (!$protection_enabled) {
            return new \WP_REST_Response(['protected' => false], 200);
        }

        $style = get_option('mmax_style_settings', []);
        $defaults = get_option('mmax_overlay_settings', []);
        $blur_radius = $style['blur_radius'] ?? $defaults['blur_radius'] ?? 5;
        $blur_gradient_height = $style['blur_gradient_height'] ?? $defaults['blur_gradient_height'] ?? 150;

        // Logged-in users without access get upgrade panel
        $is_logged_in_no_access = false;
        if (is_user_logged_in()) {
            $has_access = apply_filters('mmax_user_has_access', true, get_current_user_id(), $post_id);
            if ($has_access) {
                return new \WP_REST_Response(['protected' => false], 200);
            }
            $is_logged_in_no_access = true;
        }

        $overlay_content = apply_filters(
            'mmax_overlay_panel',
            self::get_overlay_content($post_id),
            $post_id,
            $is_logged_in_no_access
        );

        return new \WP_REST_Response([
            'protected' => true,
            'blur_radius' => $blur_radius,
            'blur_gradient_height' => $blur_gradient_height,
            'overlay_content' => self::kses_overlay_content($overlay_content) . self::get_branding_footer(),
            'is_upgrade' => $is_logged_in_no_access,
        ], 200);
    }

} 