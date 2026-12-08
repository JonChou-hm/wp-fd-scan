<?php
/**
 * Plugin Name:          1GOGH Crypto Payments
 * Plugin URI:           https://1gogh.io
 * Description:          Accept crypto payments through 1GOGH. Store prices are converted to USD by your own rates; the buyer picks the coin on the 1GOGH payment page.
 * Version:              1.0.1
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 * Author:               1GOGH
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          1gogh-crypto-payments
 */

defined('ABSPATH') || exit;

define('ONEGOGH_CRYPTO_VERSION', '1.0.1');
define('ONEGOGH_CRYPTO_FILE', __FILE__);

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }

    // The shipped zip carries the shared core in ./core; a repository checkout reads it in place.
    $core = file_exists(__DIR__ . '/core/autoload.php') ? __DIR__ . '/core/autoload.php' : dirname(__DIR__, 2) . '/core/src/autoload.php';
    require_once $core;
    require_once __DIR__ . '/includes/class-onegogh-wp-transport.php';
    require_once __DIR__ . '/includes/class-onegogh-gateway.php';

    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'OneGogh_Gateway';

        return $gateways;
    });
}, 11);

add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
    if (!class_exists(\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType::class)) {
        return;
    }

    require_once __DIR__ . '/includes/class-onegogh-blocks.php';
    $registry->register(new OneGogh_Blocks());
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('admin.php?page=wc-settings&tab=checkout&section=onegogh_crypto');
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', '1gogh-crypto-payments') . '</a>');

    return $links;
});
