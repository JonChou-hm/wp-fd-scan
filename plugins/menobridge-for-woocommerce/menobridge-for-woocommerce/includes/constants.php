<?php
/**
 * The plugin's constants, shared by the plugin and by uninstall.php.
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'MENOBRIDGE_WC_VERSION' ) ) {
	define( 'MENOBRIDGE_WC_VERSION', '1.2.0' );
}
if ( ! defined( 'MENOBRIDGE_WC_FILE' ) ) {
	define( 'MENOBRIDGE_WC_FILE', dirname( __DIR__ ) . '/menobridge-for-woocommerce.php' );
}
/* Used only until MenoBridge's first status answer names its address (spec, "Moving domain"; D27). */
if ( ! defined( 'MENOBRIDGE_WC_DEFAULT_SERVICE' ) ) {
	define( 'MENOBRIDGE_WC_DEFAULT_SERVICE', 'https://www.men0bridge.com' );
}
