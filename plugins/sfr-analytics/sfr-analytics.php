<?php
/**
 * Plugin Name:       SFR Analytics
 * Plugin URI:        https://supportfromrichard.co.uk/sfr-analytics/
 * Description:       Lightweight WordPress analytics tracking plugin that stores data locally on your site.
 * Version:           1.1.2
 * Author:            Support From Richard
 * Author URI:        https://supportfromrichard.co.uk
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sfr-analytics
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
if (!defined('SFRAN_VERSION')) {
    define('SFRAN_VERSION', '1.1.2');
}

if (!defined('SFRAN_PLUGIN_FILE')) {
    define('SFRAN_PLUGIN_FILE', __FILE__);
}

if (!defined('SFRAN_PLUGIN_DIR')) {
    define('SFRAN_PLUGIN_DIR', plugin_dir_path(__FILE__));
}

if (!defined('SFRAN_PLUGIN_URL')) {
    define('SFRAN_PLUGIN_URL', plugin_dir_url(__FILE__));
}

if (!defined('SFRAN_PLUGIN_BASENAME')) {
    define('SFRAN_PLUGIN_BASENAME', plugin_basename(__FILE__));
}

// Debug mode - set to true in wp-config.php to enable verbose logging
if (!defined('SFRAN_DEBUG')) {
    define('SFRAN_DEBUG', false);
}

// Load core classes
require_once SFRAN_PLUGIN_DIR . 'includes/class-sfran-conflict-check.php';
require_once SFRAN_PLUGIN_DIR . 'includes/class-sfran-tracker.php';
require_once SFRAN_PLUGIN_DIR . 'includes/class-sfran-session.php';
require_once SFRAN_PLUGIN_DIR . 'includes/class-sfran-rest-api.php';
require_once SFRAN_PLUGIN_DIR . 'includes/class-sfran-admin.php';
require_once SFRAN_PLUGIN_DIR . 'includes/class-sfran-assets.php';
require_once SFRAN_PLUGIN_DIR . 'includes/functions.php';

/**
 * Initialize the plugin
 */
function sfran_init() {
    // Note: WordPress.org automatically loads translations for plugins hosted on WordPress.org
    // For non-WordPress.org installations, translations can be loaded manually if needed
    // load_plugin_textdomain() is discouraged for WordPress.org plugins
    
    // Initialize components
    SFRAN_Tracker::init();
    SFRAN_REST_API::init();
    SFRAN_Admin::init();
    SFRAN_Assets::init();

    add_option('sfran_bot_retention_days', 7);
    add_option('sfran_store_known_bots', true);

    if (get_option('sfran_version', '') !== SFRAN_VERSION) {
        update_option('sfran_version', SFRAN_VERSION);
    }

    // Run spam cleanup on upgrade (plugin updates don't trigger activation hook)
    sfran_maybe_run_spam_cleanup();
}
add_action('plugins_loaded', 'sfran_init');

/**
 * Run built-in spam referrer cleanup if not yet done for the current version.
 *
 * Tracked via the sfran_spam_cleanup_version option so it only runs once
 * per plugin version that updates the built-in list.
 */
function sfran_maybe_run_spam_cleanup() {
    $cleanup_version = get_option('sfran_spam_cleanup_version', '');
    if ($cleanup_version !== SFRAN_VERSION) {
        $builtin = sfran_get_builtin_spam_referrers();
        sfran_cleanup_referrer_spam($builtin);
        update_option('sfran_spam_cleanup_version', SFRAN_VERSION);
    }
}

/**
 * Activation callback
 */
function sfran_activate() {
    // Start output buffering to prevent any output during activation
    ob_start();
    
    // Check for conflicts (non-blocking - show warnings only)
    $conflicts = sfran_check_conflicts();
    if (!empty($conflicts)) {
        set_transient('sfran_activation_conflicts', $conflicts, 60);
    }
    
    // If no conflicts, proceed with normal activation
    SFRAN_Tracker::create_tables();
    
    // Set default options (update version on re-activation/upgrade)
    update_option('sfran_version', SFRAN_VERSION);
    add_option('sfran_retention_days', 365);
    add_option('sfran_bot_retention_days', 7);
    add_option('sfran_store_known_bots', true);
    add_option('sfran_exclude_roles', ['administrator']);
    add_option('sfran_exclude_ips', []);
    add_option('sfran_exclude_countries', []);
    add_option('sfran_exclude_referrers', []);
    add_option('sfran_session_timeout', 1800); // 30 minutes
    add_option('sfran_anonymize_ip', false);
    add_option('sfran_respect_dnt', true);

    // Run built-in spam referrer cleanup on activation
    sfran_maybe_run_spam_cleanup();

    // Seed the review prompt timer once (shared across this plugin family).
    // We only set this on activation so updates do not reset the timer.
    $review_seed_key = 'sfr_review_prompt_seed_at';
    if (!get_option($review_seed_key)) {
        add_option($review_seed_key, time(), '', false);
    }
    
    // Schedule buffer processing
    if (!wp_next_scheduled('sfran_process_buffer')) {
        wp_schedule_event(time(), 'hourly', 'sfran_process_buffer');
    }
    
    // Flush rewrite rules if needed
    flush_rewrite_rules();
    
    // Discard any output
    ob_end_clean();
}
register_activation_hook(SFRAN_PLUGIN_FILE, 'sfran_activate');

/**
 * Deactivation callback
 */
function sfran_deactivate() {
    // Clear scheduled events
    wp_clear_scheduled_hook('sfran_process_buffer');
    wp_clear_scheduled_hook('sfran_cleanup_old_data');
    
    // Flush rewrite rules
    flush_rewrite_rules();
}
register_deactivation_hook(SFRAN_PLUGIN_FILE, 'sfran_deactivate');

/**
 * Display activation conflicts
 */
add_action('admin_notices', function() {
    $conflicts = get_transient('sfran_activation_conflicts');
    
    if ($conflicts) {
        sfran_display_conflict_errors($conflicts);
        delete_transient('sfran_activation_conflicts');
    }
});

/**
 * Add companion links to plugin row meta.
 *
 * @param array  $links Existing links.
 * @param string $file  Plugin file path.
 * @return array
 */
function sfran_plugin_row_meta($links, $file) {
    if ($file !== plugin_basename(__FILE__)) {
        return $links;
    }

    $links[] = '<a href="https://wordpress.org/plugins/sfr-analytics-hub/" target="_blank" rel="noopener noreferrer">' . esc_html__('SFR Analytics Hub (Free)', 'sfr-analytics') . '</a>';
    $links[] = '<a href="https://supportfromrichard.co.uk/sfr-analytics/" target="_blank" rel="noopener noreferrer">' . esc_html__('More Than 3 Sites', 'sfr-analytics') . '</a>';

    return $links;
}
add_filter('plugin_row_meta', 'sfran_plugin_row_meta', 10, 2);
