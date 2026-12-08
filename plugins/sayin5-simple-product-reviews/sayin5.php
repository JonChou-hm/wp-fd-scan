<?php
/**
 * Plugin Name: SayIn5 — Simple Product Reviews
 * Plugin URI: https://sayin5-test-store.yhu9625.chatgpt.site/
 * Description: Customer-owned WooCommerce reviews, simple setup, optional photos and approval before publishing. No SayIn5 account required.
 * Version: 0.1.5
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * Author: Revi
 * Author URI: https://profiles.wordpress.org/revi3/
 * License: GPL-2.0-or-later
 * Text Domain: sayin5-simple-product-reviews
 */
defined('ABSPATH') || exit;
define('SAYIN5_VERSION', '0.1.5');
define('SAYIN5_DIR', plugin_dir_path(__FILE__));
define('SAYIN5_URL', plugin_dir_url(__FILE__));
require_once SAYIN5_DIR . 'includes/class-sayin5.php';
require_once SAYIN5_DIR . 'includes/class-sayin5-media.php';
require_once SAYIN5_DIR . 'includes/class-sayin5-reviews.php';
require_once SAYIN5_DIR . 'includes/class-sayin5-email.php';
require_once SAYIN5_DIR . 'includes/class-sayin5-admin.php';
register_activation_hook(__FILE__, ['SayIn5', 'activate']);
register_deactivation_hook(__FILE__, ['SayIn5_Email', 'deactivate']);
add_action('before_woocommerce_init', static function () {
    if (class_exists('Automattic\\WooCommerce\\Utilities\\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', static function () { echo '<div class="notice notice-warning"><p>SayIn5 needs WooCommerce to be active.</p></div>'; });
        return;
    }
    SayIn5::boot();
});
