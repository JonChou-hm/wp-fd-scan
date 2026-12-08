<?php
/*
Plugin Name:       ReordeRe Lite - Subscriptions For WooCommerce
Plugin URI:        https://techspawn.com/reorderre-subcriptions-for-woocommerce/
Description:       Create subscription products and manage them with ease.
Version:           1.2.1
Requires at least: 6.5
WC requires at least: 8.2
WC tested up to:   11.3
Requires PHP:      7.4
Requires Plugins:  woocommerce
Author:            Techspawn Solutions
Author URI:        http://www.techspawn.com
License:           GNU General Public License v3.0
License URI:       http://www.gnu.org/licenses/gpl-3.0.html
Text Domain:       reordere-lite-subcriptions-for-woocommerce
*/

/**
 * Copyright: (c) [2020] - Techspawn Solutions Private Limited
 * All Rights Reserved.
 *
 * NOTICE: All information contained herein is, and remains the property
 * of Techspawn Solutions Private Limited. The intellectual and technical
 * concepts contained herein are proprietary to Techspawn Solutions Private
 * Limited. Dissemination or reproduction of this material is strictly
 * forbidden unless prior written permission is obtained from Techspawn Solutions.
 *
 * @link    http://www.techspawn.com
 * @since   1.0.0
 * @package Wcmlim
 */

// Include core functions for the Subscription Products plugin
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Debug log, written only when WP_DEBUG is on, so live sites keep a clean PHP error log.
 *
 * @param string $message Message.
 */
function rorder_lite_log( $message ) {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    }
}

// Declare HPOS compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

// Hook into plugin activation
register_activation_hook(__FILE__, 'rorder_create_subscription_table');
//register_activation_hook(__FILE__, 'create_subscription_order_table');
register_activation_hook(__FILE__, 'rorder_create_subscription_cron_order_table');


// Register activation hook
register_activation_hook(__FILE__, 'rorder_create_payment_retries_table');
register_activation_hook(__FILE__, 'rorder_create_retry_rules_table');

/**
 * 1.0.4: add the paused_until column that pause/resume use to tables created by older versions.
 * Runs on init (not admin_init) so auto-updated sites get it without an admin visit.
 */
function rorder_maybe_add_paused_until_column() {
    if ('1' === get_option('rorder_db_paused_until')) {
        return;
    }
    global $wpdb;
    $table = $wpdb->prefix . 'subscription_details';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
        if (!$wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'paused_until'")) {
            $wpdb->query("ALTER TABLE `{$table}` ADD paused_until DATETIME NULL DEFAULT NULL");
        }
        if ($wpdb->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'paused_until'")) {
            update_option('rorder_db_paused_until', '1');
        }
    }
}
add_action('init', 'rorder_maybe_add_paused_until_column');

function rorder_create_payment_retries_table() {
    global $wpdb;

    $table_name = $wpdb->prefix . 'rorder_failed_payment_retries';
    $charset_collate = $wpdb->get_charset_collate();

    // SQL to create the table
    $sql = "
    CREATE TABLE IF NOT EXISTS $table_name (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        order_id BIGINT NOT NULL,
        payment_method VARCHAR(255) NOT NULL,
        retry_interval_value INT NOT NULL,
        retry_interval_unit ENUM('minutes', 'hours', 'days', 'weeks', 'months', 'years') NOT NULL,
        retry_count INT DEFAULT 0,
        max_retries INT DEFAULT 3,
        next_retry_at DATETIME NOT NULL,
        status ENUM('pending', 'processing', 'success', 'failed') DEFAULT 'pending',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $charset_collate;
    ";

    // Include WordPress's file for dbDelta function
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Create the table
    dbDelta($sql);
}

function rorder_create_retry_rules_table(){

    global $wpdb;

    $table_name = $wpdb->prefix . 'rorder_retry_rules';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "
    CREATE TABLE IF NOT EXISTS $table_name (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
		 rule_name VARCHAR(255) NOT NULL, -- Added rule name
        payment_method VARCHAR(255) NOT NULL,
        retry_interval_value INT NOT NULL,
        retry_interval_unit ENUM('minutes', 'hours', 'days', 'weeks', 'months', 'years') NOT NULL,
        retry_count INT DEFAULT 0,
        max_retries INT DEFAULT 3,
        next_retry_at DATETIME NOT NULL,
        status ENUM('pending', 'processing', 'success', 'failed') DEFAULT 'pending',
        notify_customer INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $charset_collate;
    ";

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

dbDelta($sql);

}


function rorder_create_subscription_table() { // renamed from create_subscription_table
    global $wpdb;

    if ( rorder_check_if_table_exists('subscription_details') ) { // updated call
        return;
    }
    
    $table_name = $wpdb->prefix . 'subscription_details';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id VARCHAR(255) NOT NULL,
        subscription_type VARCHAR(255) NOT NULL,
        subscription_title VARCHAR(255) NOT NULL,
        subscription_period VARCHAR(255) NOT NULL,
        subscription_price DECIMAL(10, 2) NOT NULL,
        subscription_duration VARCHAR(255) NOT NULL,
        subscription_start_date DATETIME,
        subscription_end_date DATETIME,
        user_id INT,
        sub_status VARCHAR(255) NOT NULL,
        paused_until DATETIME NULL DEFAULT NULL,
        order_id VARCHAR(255),
        payment_mode VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}


// Create a table to store subscription orders that are created by cron with fields like ID, User ID, Subscription ID, Order ID, Order Amount and product id
function rorder_create_subscription_cron_order_table() { // renamed from create_subscription_cron_order_table
    global $wpdb;

    if ( rorder_check_if_table_exists('subscription_cron_order_details') ) { // updated call
        return;
    }
    
    $table_name = $wpdb->prefix . 'subscription_cron_order_details';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        subscription_id INT NOT NULL,
        order_id INT NOT NULL,
        order_amount DECIMAL(10, 2) NOT NULL,
        product_id VARCHAR(255) NOT NULL,
        order_renewal_date DATETIME,
        sub_status VARCHAR(255) NOT NULL,
        payment_mode VARCHAR(255) NOT NULL,
        order_created_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}




function rorder_check_current_admin_page()
{
    global $pagenow;
    if ( $pagenow === 'admin.php' && isset( $_GET['page'] ) ) {
        $page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
        // Check against allowed pages
        if ( in_array( $page, array( 'subscriptions', 'bulk+subscription', 'reports', 'settings' ), true ) ) {
            return false;
        }
    }
    return true;
}

function rorder_remove_footer_admin() { // renamed from remove_footer_admin
    echo '';
}


// Load required plugin files
ob_start();
require_once plugin_dir_path(__FILE__) . 'includes/class-subscription-products-functions.php';
$output = ob_get_clean();

require_once plugin_dir_path( __FILE__ ) . 'admin/class-subscription-products-license-helper.php';
require_once plugin_dir_path( __FILE__ ) . 'analytics/reordr-woo-analytics-controller.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/helpers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/features/storefront-admin/feature.php';

// Load Razorpay database migration for subscription ID column
require_once plugin_dir_path( __FILE__ ) . 'includes/class-subscription-meta-helper.php';

// Load Razorpay Subscription Manager for native subscription support
require_once plugin_dir_path( __FILE__ ) . 'payments/razorpay/class-razorpay-subscription-manager.php';

// Load Razorpay token storage hooks for subscription renewals (BACKUP METHOD)
// Note: Razorpay Subscription Manager is now primary method, this is fallback
require_once plugin_dir_path( __FILE__ ) . 'payments/razorpay/razorpay-token-storage-hook.php';

// 1.1.0 customer features: cancel/reactivate, My Account detail page, emails, low-stock pause, admin date change.
require_once plugin_dir_path( __FILE__ ) . 'includes/features/customer/feature.php';

// 1.2.0 free-plan parity: free trials, Stripe card saving, payment retries, renewal options, emails, shortcodes.
require_once plugin_dir_path( __FILE__ ) . 'includes/features/free-parity/feature.php';

// Stripe SEPA, iDEAL and Bancontact renewals, linked plan templates, subscription marker in the products list.
require_once plugin_dir_path( __FILE__ ) . 'includes/features/free-parity-2/feature.php';





function rorder_assets_url($path = '') { // renamed from rorder_assets_url
    return esc_url(plugins_url('assets/' . $path, __FILE__));
}

function rorder_check_if_table_exists($table_name) { // renamed from check_if_table_exists
    global $wpdb;

    // Sanitize table name with the WP prefix
    $full_table_name = $wpdb->prefix . $table_name;

    // Query to check if table exists using $wpdb->prepare()
    $query = $wpdb->prepare(
        "SHOW TABLES LIKE %s",
        $full_table_name
    );

    if ($wpdb->get_var($query) == $full_table_name) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built with $wpdb->prepare() above; only the plugin's own table name is interpolated.
        return true;
    } else {
        return false;
    }
}



// Hook to enqueue scripts only on WooCommerce Analytics pages
function rorder_plugin_enqueue_admin_scripts() { // renamed from rordr_plugin_enqueue_admin_scripts
    if ( is_admin() && isset($_GET['page'], $_GET['path']) ) {
        $page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
        $path = sanitize_text_field( wp_unslash( $_GET['path'] ) );
        if ( 'wc-admin' === $page && 'analytics/orders' === $path ) {
            wp_enqueue_script(
                'reordere-plugin-analytics',
                plugin_dir_url(__FILE__) . 'analytics/js/rorder-analytics.js',
                array('wp-hooks', 'wp-i18n', 'wc-admin'),
                '1.2.0',
                true
            );
        }
    }
}
add_action('admin_enqueue_scripts', 'rorder_plugin_enqueue_admin_scripts');

function rorder_include_external_assets() {
    // Load WordPress built-in jQuery (No need for custom jQuery.js)
    wp_enqueue_script('jquery');

    // Load WordPress built-in jQuery UI instead of external file
    wp_enqueue_script('jquery-ui-core');
    wp_enqueue_script('jquery-ui-widget');
    wp_enqueue_script('jquery-ui-menu'); // If you specifically need the menu module

    // Load other external JavaScript files
    wp_enqueue_script('rorder-select2-js', plugin_dir_url(__FILE__) . 'assets/external-assets/js/select2.js', array('jquery'), '1.0.0', true);
    wp_enqueue_script('rorder-chart', plugin_dir_url(__FILE__) . 'assets/external-assets/js/chart.js', array('jquery'), '1.0.0', true);
    wp_enqueue_script('rorder-chart-adapter-date', plugin_dir_url(__FILE__) . 'assets/external-assets/js/chart-adapter-date.js', array('jquery'), '1.0.0', true);
    wp_enqueue_script('sb-sweet-js', plugins_url('', __FILE__) . '/admin/js/sweetalert.js', array('jquery'), '1.0', true);


    // Load CSS files
    wp_enqueue_style('rorder-select2-css', plugin_dir_url(__FILE__) . 'assets/external-assets/css/select2.css', array(), '1.0.0', 'all');
    wp_enqueue_style('rorder-jquery-ui-css', plugin_dir_url(__FILE__) . 'assets/external-assets/css/jquery-ui.css', array(), '1.0.0', 'all');
    
    // Only load Bootstrap on product pages to avoid conflicts with WooCommerce checkout/cart
    if (is_product() || is_shop() || is_product_category() || is_product_tag()) {
        wp_enqueue_style('rorder-bootstrap-css', plugin_dir_url(__FILE__) . 'assets/external-assets/css/bootstrap.css', array(), '1.0.0', 'all');
        wp_enqueue_script('rorder-bootstrap-js', plugin_dir_url(__FILE__) . 'assets/external-assets/js/bootstrap.js', array('jquery'), '1.0.0', true);
    }
}

add_action('wp_enqueue_scripts', 'rorder_include_external_assets');






