<?php
/**
 * Plugin Name:       OrderSeq: Sequential Order Numbers for WooCommerce
 * Plugin URI:        https://wordpress.org/plugins/orderseq-sequential-order-numbers/
 * Description:       Consecutive sequential order numbers for WooCommerce with custom prefixes, date macros, zero padding, and 1-click backfill. HPOS ready.
 * Version:           1.1.0
 * Author:            OrderSeq
 * Author URI:        https://profiles.wordpress.org/adrightly/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       orderseq-sequential-order-numbers
 * Domain Path:       /languages
 *
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:      9.5
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WC_SON_VERSION', '1.1.0');
define('WC_SON_FILE', __FILE__);
define('WC_SON_PATH', plugin_dir_path(__FILE__));
define('WC_SON_URL', plugin_dir_url(__FILE__));

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

/**
 * Main plugin initializer.
 */
function wc_son_init() {
    // Check if WooCommerce is active
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="error"><p>';
            echo esc_html__('OrderSeq: Sequential Order Numbers for WooCommerce requires WooCommerce to be installed and active.', 'orderseq-sequential-order-numbers');
            echo '</p></div>';
        });
        return;
    }

    load_plugin_textdomain(
        'orderseq-sequential-order-numbers',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages'
    );

    require_once WC_SON_PATH . 'includes/class-order-number-formatter.php';
    require_once WC_SON_PATH . 'includes/class-sequential-orders.php';
    require_once WC_SON_PATH . 'includes/class-admin-settings.php';
    require_once WC_SON_PATH . 'includes/class-legacy-migrator.php';

    WC_Sequential_Orders::init();
    WC_SON_Admin_Settings::init();
    WC_SON_Legacy_Migrator::init();
}
add_action('plugins_loaded', 'wc_son_init');

/**
 * Plugin activation hook.
 */
register_activation_hook(__FILE__, function () {
    // Initialize default options if not set
    if (get_option('wc_son_start_number') === false) {
        update_option('wc_son_start_number', 1001);
    }
    if (get_option('wc_son_prefix') === false) {
        update_option('wc_son_prefix', '');
    }
    if (get_option('wc_son_suffix') === false) {
        update_option('wc_son_suffix', '');
    }
    if (get_option('wc_son_padding') === false) {
        update_option('wc_son_padding', 0);
    }
    if (get_option('wc_son_orders_only') === false) {
        update_option('wc_son_orders_only', 'yes');
    }
});
