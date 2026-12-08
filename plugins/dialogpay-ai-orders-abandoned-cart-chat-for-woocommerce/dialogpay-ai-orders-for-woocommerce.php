<?php
/**
 * Plugin Name:       DialogPay AI Orders, Abandoned Cart & Chat for WooCommerce
 * Plugin URI:        https://dialogpay.help/
 * Description:       Omnichannel inbox + AI to sell & support via WhatsApp, Instagram, Messenger, TikTok, email, voice and live chat for WooCommerce.
 * Version:           1.0.3
 * Author:            DialogPay
 * Author URI:        https://dialogpay.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dialogpay-ai-orders-abandoned-cart-chat-for-woocommerce
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.0.1
 * WC tested up to:   11.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// Define Plugin Constants
define('DIALOGPAY_VERSION', '1.0.3');
define('DIALOGPAY_PLUGIN_FILE', __FILE__);
define('DIALOGPAY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('DIALOGPAY_PLUGIN_URL', plugin_dir_url(__FILE__));
define('DIALOGPAY_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility.
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', DIALOGPAY_PLUGIN_FILE, true);
    }
});

// Require Lifecycle & Settings
require_once DIALOGPAY_PLUGIN_DIR . 'settings.php';

/**
 * Initialize Core Functions & APIs if WooCommerce is active.
 */
function dialogpay_init_core() {
    if (function_exists('dialogpay_is_woocommerce_active') && dialogpay_is_woocommerce_active()) {
        require_once DIALOGPAY_PLUGIN_DIR . 'includes/functions.php';
    }
}
add_action('plugins_loaded', 'dialogpay_init_core', 20);

