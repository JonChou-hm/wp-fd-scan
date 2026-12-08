<?php
/**
 * Plugin Name:       Sanestly Condition Manager for WooCommerce
 * Plugin URI:        https://sanestly.com/products/condition-manager-for-woocommerce
 * Description:       Assign product conditions (new, used, refurbished, open box, damaged) with storefront display and structured data.
 * Version:           1.0.2
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Sanestly
 * Author URI:        https://sanestly.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sanestly-condition-manager
 * Domain Path:       /languages
 * WC requires at least: 11.0
 * WC tested up to:   11.1
 *
 * @package Sanestly\ConditionManager
 */

defined( 'ABSPATH' ) || exit;

define( 'SNCM_VERSION', '1.0.2');
define( 'SNCM_FILE', __FILE__ );
define( 'SNCM_PATH', plugin_dir_path( __FILE__ ) );
define( 'SNCM_URL', plugin_dir_url( __FILE__ ) );
define( 'SNCM_BASENAME', plugin_basename( __FILE__ ) );
define( 'SNCM_MIN_PHP', '7.4' );
define( 'SNCM_MIN_WC', '11.0' );

if ( version_compare( PHP_VERSION, SNCM_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen scope.
			$screen_file = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
			if ( 'plugins.php' !== $screen_file ) {
				return;
			}
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'Sanestly Condition Manager for WooCommerce requires PHP %1$s or newer. You are running %2$s.', 'sanestly-condition-manager' ),
					SNCM_MIN_PHP,
					PHP_VERSION
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

$sncm_autoload = SNCM_PATH . 'vendor/autoload.php';
if ( is_readable( $sncm_autoload ) ) {
	require_once $sncm_autoload;
} else {
	spl_autoload_register(
		static function ( $class ) {
			$prefix = 'Sanestly\\ConditionManager\\';
			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}
			$relative = substr( $class, strlen( $prefix ) );
			$file     = SNCM_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

\Sanestly\ConditionManager\Infrastructure\Compatibility::register();

// Text Domain / Domain Path headers remain for translators and .org auto-loading.
// WordPress.org auto-loads translations for this slug; no manual textdomain bootstrap.

add_action(
	'init',
	static function () {
		$plugin = new \Sanestly\ConditionManager\Plugin();
		$plugin->boot();
	},
	5
);
