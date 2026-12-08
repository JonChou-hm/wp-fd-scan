<?php
/**
 * Plugin Name: PowArticle
 * Description: Generate SEO-optimized articles directly from WordPress using AI and Google Search Console data
 * Version: 1.2.0
 * Author: PowArticle
 * Text Domain: powarticle
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('POWARTICLE_VERSION', '1.2.0');
define('POWARTICLE_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('POWARTICLE_PLUGIN_URL', plugin_dir_url(__FILE__));
define('POWARTICLE_PLUGIN_FILE', __FILE__);
define('POWARTICLE_PLUGIN_BASENAME', plugin_basename(__FILE__));

if (!function_exists('powarticle_fs')) {
    /**
     * Freemius SDK helper (licensing, Free/Pro boundary, upgrades).
     */
    function powarticle_fs() {
        global $powarticle_fs;

        if (!isset($powarticle_fs)) {
            require_once dirname(__FILE__) . '/vendor/freemius/start.php';

            $powarticle_fs = fs_dynamic_init(array(
                'id'               => '37788',
                'slug'             => 'powarticle',
                'type'             => 'plugin',
                'public_key'       => 'pk_13ecda8aeb104f4d324a408d2961c',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'       => 'powarticle',
                    'first-path' => 'admin.php?page=powarticle',
                    'account'    => true,
                    'pricing'    => true,
                    'support'    => false,
                    'contact'    => true,
                ),
            ));
        }

        return $powarticle_fs;
    }

    powarticle_fs();
    do_action('powarticle_fs_loaded');

    // Plans are priced in euros; show them in EUR by default on the pricing page.
    powarticle_fs()->add_filter('default_currency', 'powarticle_fs_default_currency');
    function powarticle_fs_default_currency() {
        return 'eur';
    }

    // Branded icon for the Freemius screens (opt-in, pricing, account).
    powarticle_fs()->add_filter('plugin_icon', 'powarticle_fs_plugin_icon');
    function powarticle_fs_plugin_icon() {
        return plugin_dir_path(__FILE__) . 'assets/images/icon-300x300.png';
    }
}

/**
 * Remove all PowArticle data when the plugin is deleted (Freemius runs this
 * from its own uninstall handler).
 */
function powarticle_uninstall_cleanup() {
    global $wpdb;

    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}powarticle_history");
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}powarticle_credentials");
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}powarticle_gsc_cache");

    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'powarticle\\_%'");
}
powarticle_fs()->add_action('after_uninstall', 'powarticle_uninstall_cleanup');

/**
 * Whether the current site holds an active Pro licence.
 */
function powarticle_is_pro() {
    return function_exists('powarticle_fs') && powarticle_fs()->can_use_premium_code();
}

/**
 * Current plan name (free, starter, agency…) as configured on Freemius.
 */
function powarticle_plan_name() {
    if (!function_exists('powarticle_fs')) {
        return 'free';
    }
    $plan = powarticle_fs()->get_plan_name();
    return $plan ? $plan : 'free';
}

// Activation hook
register_activation_hook(__FILE__, 'powarticle_activate');
function powarticle_activate() {
    // Create database tables
    powarticle_create_tables();
    
    // Set default options
    powarticle_set_default_options();
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'powarticle_deactivate');
function powarticle_deactivate() {
    flush_rewrite_rules();
}

// Create database tables for storing settings and history
function powarticle_create_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    
    // Table for storing generation history
    $history_table = $wpdb->prefix . 'powarticle_history';
    $sql_history = "CREATE TABLE IF NOT EXISTS $history_table (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        keyword varchar(255) NOT NULL,
        title text NOT NULL,
        post_id mediumint(9),
        generated_at datetime DEFAULT CURRENT_TIMESTAMP,
        seo_score int(3),
        word_count int(6),
        status varchar(20) DEFAULT 'draft',
        PRIMARY KEY (id),
        KEY keyword (keyword),
        KEY post_id (post_id)
    ) $charset_collate;";
    
    // Table for storing API credentials (encrypted)
    $credentials_table = $wpdb->prefix . 'powarticle_credentials';
    $sql_credentials = "CREATE TABLE IF NOT EXISTS $credentials_table (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        credential_type varchar(50) NOT NULL,
        credential_value text NOT NULL,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY credential_type (credential_type)
    ) $charset_collate;";
    
    // Table for Search Console data cache
    $gsc_cache_table = $wpdb->prefix . 'powarticle_gsc_cache';
    $sql_gsc = "CREATE TABLE IF NOT EXISTS $gsc_cache_table (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        property_url varchar(255) NOT NULL,
        page_url text NOT NULL,
        query text,
        clicks int(11) DEFAULT 0,
        impressions int(11) DEFAULT 0,
        ctr float DEFAULT 0,
        position float DEFAULT 0,
        date_fetched datetime DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY property_url (property_url),
        KEY date_fetched (date_fetched)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql_history);
    dbDelta($sql_credentials);
    dbDelta($sql_gsc);
}

// Set default options
function powarticle_set_default_options() {
    // General settings
    add_option('powarticle_default_author', get_current_user_id());
    add_option('powarticle_default_category', 1);
    add_option('powarticle_auto_publish', 'draft');
    add_option('powarticle_enable_seo_check', 'yes');
    
    // AI settings
    add_option('powarticle_ai_model', 'claude-sonnet-4-20250514');
    add_option('powarticle_article_length', '1500');
    add_option('powarticle_tone', 'professional');
    
    // Generate a unique plugin API key for internal use
    if (!get_option('powarticle_internal_api_key')) {
        add_option('powarticle_internal_api_key', 'pow_' . bin2hex(random_bytes(20)));
    }
}

// Load core classes
require_once POWARTICLE_PLUGIN_DIR . 'includes/class-powarticle-generator.php';

// Initialize the plugin
function powarticle_init() {
    $plugin = new PowArticle_Generator();
    $plugin->run();
}
add_action('plugins_loaded', 'powarticle_init');