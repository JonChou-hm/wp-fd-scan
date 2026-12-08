<?php
/**
 * Plugin Name: ABank Pay
 * Description: Official A-Bank payment gateway for WooCommerce.
 * Version: 2.0.0
 * Author: A-Bank Team
 * Author URI: https://a-bank.com.ua/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: abank-pay
 * Requires at least: 5.9
 * Tested up to: 6.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ABANK_PAY_DIR', plugin_dir_path(__FILE__));
define('ABANK_PAY_PATH', plugin_dir_url(__FILE__));
if (! defined('ABANK_PAY_VERSION')) {
    define('ABANK_PAY_VERSION', '2.0.0');
}


register_activation_hook( __FILE__, 'abankpay_activation_check' );
function abankpay_activation_check() {
    if ( ! class_exists( 'WooCommerce' ) ) {
        deactivate_plugins( plugin_basename( __FILE__ ) );
        wp_die( esc_html__( 'ABank Pay requires WooCommerce to be installed and activated. Please install/activate WooCommerce first.', 'abank-pay' ) );
    }
}

add_action('plugins_loaded', 'init_abank_pay_gateway_class', 11);

add_filter('woocommerce_payment_gateways', 'abank_pay_add_gateway_class');

/**
 * Реєстрація нового гейтвею
 */
function abank_pay_add_gateway_class($gateways) {
    $gateways[] = 'ABANK_Pay_Gateway';
    return $gateways;
}

/**
 * Завантаження основного класу + хуків
 */
function init_abank_pay_gateway_class() {
    // Якщо WooCommerce не активний — не підключаємо файли, а показуємо адмін-нотис
    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', 'abankpay_admin_notice_wc_missing' );
        return;
    }

    loadAPayLibrary();
    require_once ABANK_PAY_DIR . 'includes/class-abank-pay-gateway.php';
    require_once ABANK_PAY_DIR . 'includes/admin_hooks.php';
    require_once ABANK_PAY_DIR . 'includes/admin_refund_hooks.php';
}

/**
 * Адмін-нотис коли WooCommerce відсутній
 */
function abankpay_admin_notice_wc_missing() {
    if ( ! current_user_can( 'activate_plugins' ) ) {
        return;
    }

    $install_url = esc_url( admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ) );

    echo '<div class="notice notice-error"><p>';
    echo wp_kses_post( sprintf(
    /* translators: %s: install link */
        __( 'ABank Pay requires <strong>WooCommerce</strong> to be installed and activated. Please <a href="%s">install/activate WooCommerce</a> first.', 'abank-pay' ),
        $install_url
    ) );
    echo '</p></div>';
}

/**
 * Завантаження бібліотек плагіна
 */
function loadAPayLibrary() {
    require_once ABANK_PAY_DIR . 'includes/classes/Order.php';
    require_once ABANK_PAY_DIR . 'includes/classes/class-payment-api-client.php';
    require_once ABANK_PAY_DIR . 'includes/classes/class-instant-payment-handler.php';
    require_once ABANK_PAY_DIR . 'includes/classes/class-preauth-payment-handler.php';
}
