<?php
/**
 * Plugin Name: Cryptoway Payments – Crypto Payment Gateway for WooCommerce
 * Plugin URI:  https://cryptoway.com
 * Description: Accept cryptocurrency payments through Cryptoway in WooCommerce.
 * Version:     1.1.3
 * Author:      Cryptoway
 * Author URI:  https://cryptoway.com
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * WC requires at least: 9.0
 * WC tested up to:      11.0
 * Requires Plugins: woocommerce
 * Text Domain: cryptoway-payments
 * Domain Path: /languages
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package CryptowayPayment
 */

defined( 'ABSPATH' ) || exit;

define( 'CRYPTOWAY_VERSION',          '1.1.3' );
define( 'CRYPTOWAY_PLUGIN_FILE',      __FILE__ );
define( 'CRYPTOWAY_PLUGIN_DIR',       plugin_dir_path( __FILE__ ) );
define( 'CRYPTOWAY_PLUGIN_URL',       plugin_dir_url( __FILE__ ) );
define( 'CRYPTOWAY_PLUGIN_BASENAME',  plugin_basename( __FILE__ ) );

spl_autoload_register( function ( string $class ): void {

    if ( ! str_starts_with( $class, 'CryptowayPayment\\' ) ) {
        return;
    }

    $map = [
        'Plugin'         => 'class-cryptoway-plugin.php',
        'Gateway'        => 'class-gateway.php',
        'ApiClient'      => 'class-api-client.php',
        'CallbackKey'    => 'class-callback-key.php',
        'Signature'      => 'class-signature.php',
        'OrderManager'   => 'class-order-manager.php',
        'WebhookHandler' => 'class-webhook-handler.php',
        'Blocks_Support' => 'class-blocks-support.php',
        'Admin'          => 'class-admin.php',
        'Stats'          => 'class-stats.php',
        'StatsPage'      => 'class-stats-page.php',
        'Cron'           => 'class-cron.php',
        'Brand'          => 'class-brand.php',
        'Wordmark'       => 'class-wordmark.php',
        'Coins'          => 'class-coins.php',
        'CoinIcons'      => 'class-coin-icons.php',
        'Feedback'       => 'class-feedback.php',
    ];

    $class_name = substr( $class, strlen( 'CryptowayPayment\\' ) );

    if ( ! isset( $map[ $class_name ] ) ) {
        return;
    }

    $file_path = CRYPTOWAY_PLUGIN_DIR . 'includes/' . $map[ $class_name ];

    if ( file_exists( $file_path ) ) {
        require_once $file_path;
    }
} );

add_action( 'init', function (): void {
    // Bundled translations are loaded explicitly; Plugin Check's warning covers wp.org language packs only.
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
    load_plugin_textdomain( 'cryptoway-payments', false, dirname( CRYPTOWAY_PLUGIN_BASENAME ) . '/languages' );
} );

add_action( 'plugins_loaded', function (): void {

    if ( ! class_exists( 'WooCommerce' ) ) {
        add_action( 'admin_notices', function (): void {
            if ( ! current_user_can( 'activate_plugins' ) ) {
                return;
            }
            echo '<div class="notice notice-error"><p><strong>Cryptoway Payments:</strong> '
                . esc_html__( 'this add-on needs WooCommerce to be active.', 'cryptoway-payments' )
                . '</p></div>';
        } );
        return;
    }

    \CryptowayPayment\Plugin::get_instance();
} );

add_action( 'before_woocommerce_init', function (): void {
    if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        return;
    }
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
    \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
} );

register_deactivation_hook( __FILE__, function (): void {
    require_once CRYPTOWAY_PLUGIN_DIR . 'includes/class-cron.php';
    \CryptowayPayment\Cron::unschedule();
} );
