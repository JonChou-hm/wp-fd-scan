<?php
/**
 * Plugin Name: Messavo for WooCommerce
 * Description: Connect Messavo Android phones directly to WooCommerce for private SMS notifications and manual sending.
 * Version: 0.8.18
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Requires Plugins: woocommerce
 * WC requires at least: 10.8
 * Author: Messavo
 * License: GPL-2.0-or-later
 * Text Domain: messavo-for-woocommerce
 */

defined('ABSPATH') || exit;

$messavo_wc_legacy_plugin = 'messavo-woocommerce/messavo-woocommerce.php';
$messavo_wc_legacy_active = in_array($messavo_wc_legacy_plugin, (array) get_option('active_plugins', []), true)
    || array_key_exists($messavo_wc_legacy_plugin, (array) get_site_option('active_sitewide_plugins', []));

if ($messavo_wc_legacy_active) {
    register_activation_hook(__FILE__, static function (): void {
        wp_die(
            esc_html__('Deactivate the legacy Messavo for WooCommerce plugin before activating this WordPress.org copy. Your settings, paired phones and message records will be retained.', 'messavo-for-woocommerce'),
            esc_html__('Messavo for WooCommerce activation blocked', 'messavo-for-woocommerce'),
            ['back_link' => true]
        );
    });
    unset($messavo_wc_legacy_plugin, $messavo_wc_legacy_active);
    return;
}

unset($messavo_wc_legacy_plugin, $messavo_wc_legacy_active);

define('MESSAVO_WC_VERSION', '0.8.18');
define('MESSAVO_WC_FILE', __FILE__);
define('MESSAVO_WC_DIR', plugin_dir_path(__FILE__));

if (is_readable(MESSAVO_WC_DIR . 'vendor/autoload.php')) {
    require_once MESSAVO_WC_DIR . 'vendor/autoload.php';
}

require_once MESSAVO_WC_DIR . 'includes/class-messavo-store.php';
require_once MESSAVO_WC_DIR . 'includes/class-messavo-rest.php';
require_once MESSAVO_WC_DIR . 'includes/class-messavo-admin.php';
if (is_readable(MESSAVO_WC_DIR . 'includes/class-messavo-consent.php')) {
    require_once MESSAVO_WC_DIR . 'includes/class-messavo-consent.php';
}
if (is_readable(MESSAVO_WC_DIR . 'includes/class-messavo-notifications.php')) {
    require_once MESSAVO_WC_DIR . 'includes/class-messavo-notifications.php';
}

register_activation_hook(__FILE__, ['Messavo_WC_Store', 'install']);

add_action('plugins_loaded', static function (): void {
    if (version_compare(PHP_VERSION, '8.3', '<')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>' . esc_html__('Messavo for WooCommerce requires PHP 8.3 or newer.', 'messavo-for-woocommerce') . '</p></div>';
        });
        return;
    }

    Messavo_WC_Store::boot();
    Messavo_WC_REST::boot();
    Messavo_WC_Admin::boot();

    if (class_exists('Messavo_WC_Consent')) {
        Messavo_WC_Consent::boot();
    }

    if (class_exists('Messavo_WC_Notifications')) {
        Messavo_WC_Notifications::boot();
    }
});

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});
