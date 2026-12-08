<?php
/**
 * Plugin Name: RixonApps Low Stock Alerts for WooCommerce
 * Plugin URI:  https://appsforwp.com/low-stock-notifier-for-woocommerce
 * Description: Get proactive low stock alerts for WooCommerce — per-product thresholds, grouped digest emails, multiple recipients, and Slack/webhook support.
 * Version:     1.1.2
 * Author:      RixonApps
 * Author URI:  https://appsforwp.com
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rixonapps-low-stock-alerts-for-woocommerce
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to:      9.0
 */

defined( 'ABSPATH' ) || exit;

define( 'WLSN_VERSION',     '1.1.2' );
define( 'WLSN_PLUGIN_FILE', __FILE__ );
define( 'WLSN_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'WLSN_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

// Declare WooCommerce HPOS compatibility
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', __FILE__, true
        );
    }
} );

/**
 * Bootstrap — only after plugins are loaded so WooCommerce is available.
 */
add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p>'
                . esc_html__( 'RixonApps Low Stock Alerts for WooCommerce requires WooCommerce to be installed and active.', 'rixonapps-low-stock-alerts-for-woocommerce' )
                . '</p></div>';
        } );
        return;
    }

    require_once WLSN_PLUGIN_DIR . 'includes/class-wlsn-settings.php';
    require_once WLSN_PLUGIN_DIR . 'includes/class-wlsn-email.php';
    require_once WLSN_PLUGIN_DIR . 'includes/class-wlsn-checker.php';
    require_once WLSN_PLUGIN_DIR . 'includes/class-wlsn-notifier.php';
    require_once WLSN_PLUGIN_DIR . 'includes/class-wlsn-product-meta.php';
    require_once WLSN_PLUGIN_DIR . 'includes/class-wlsn-dashboard-widget.php';

    if ( is_admin() ) {
        require_once WLSN_PLUGIN_DIR . 'admin/class-wlsn-admin.php';
        WLSN_Admin::init();
    }

    WLSN_Settings::init();
    WLSN_Checker::init();
    WLSN_Product_Meta::init();
    WLSN_Dashboard_Widget::init();
} );

register_activation_hook( __FILE__, 'wlsn_activate' );
function wlsn_activate() {
    // Schedule daily digest cron
    if ( ! wp_next_scheduled( 'wlsn_daily_digest' ) ) {
        wp_schedule_event( strtotime( 'today 08:00:00' ), 'daily', 'wlsn_daily_digest' );
    }
    // Default options
    if ( ! get_option( 'wlsn_settings' ) ) {
        add_option( 'wlsn_settings', [
            'global_threshold'  => 5,
            'recipients'        => get_option( 'admin_email' ),
            'notify_on_save'    => 'yes',
            'daily_digest'      => 'yes',
            'digest_time'       => '08:00',
            'slack_webhook_url' => '',
            'email_subject'     => __( '[{site}] Low Stock Alert — {count} product(s) need attention', 'rixonapps-low-stock-alerts-for-woocommerce' ),
        ] );
    }

    // Dedicated delivery settings. Website Mail remains the default and uses
    // the site's current wp_mail() / SMTP configuration automatically.
    if ( false === get_option( 'wlsn_email_settings', false ) ) {
        add_option( 'wlsn_email_settings', [
            'mode'            => 'site',
            'smtp_host'       => '',
            'smtp_port'       => 587,
            'smtp_encryption' => 'tls',
            'smtp_username'   => '',
            'smtp_password'   => '',
            'from_name'       => get_bloginfo( 'name' ),
            'from_email'      => get_option( 'admin_email' ),
            'reply_to'        => get_option( 'admin_email' ),
        ] );
    }
}

register_deactivation_hook( __FILE__, 'wlsn_deactivate' );
function wlsn_deactivate() {
    wp_clear_scheduled_hook( 'wlsn_daily_digest' );
}
