<?php
/**
 * Main bootstrap file for Devlin Geo Pulse.
 *
 * Plugin Name:       Devlin Geo Pulse
 * Plugin URI:        https://devlinduldulao.vercel.app/e-commerce-apps/woocommerce/devlin-geo-pulse/
 * Description:       Privacy-first live visitor presence by country for WooCommerce stores, without retaining visitor history.
 * Version:           1.0.6
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Author:            Dev Lin Duldulao
 * Author URI:        https://github.com/devlinduldulao
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       devlin-geo-pulse
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:      10.1
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

// Plugin constants.
define( 'DEVLIN_GEO_PULSE_VERSION', '1.0.6' );
define( 'DEVLIN_GEO_PULSE_FILE', __FILE__ );
define( 'DEVLIN_GEO_PULSE_PATH', plugin_dir_path( __FILE__ ) );
define( 'DEVLIN_GEO_PULSE_URL', plugin_dir_url( __FILE__ ) );
define( 'DEVLIN_GEO_PULSE_BASENAME', plugin_basename( __FILE__ ) );

// Composer autoloader.
if ( file_exists( DEVLIN_GEO_PULSE_PATH . 'vendor/autoload.php' ) ) {
	require_once DEVLIN_GEO_PULSE_PATH . 'vendor/autoload.php';
}

// Register activation and deactivation hooks.
register_activation_hook( __FILE__, array( \DevlinGeoPulse\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \DevlinGeoPulse\Installer::class, 'deactivate' ) );

// Boot the plugin after all plugins are loaded.
add_action(
	'plugins_loaded',
	static function (): void {
		// Bail if WooCommerce is not active.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function (): void {
					printf(
						'<div class="error"><p>%s</p></div>',
						esc_html__(
							'Devlin Geo Pulse requires WooCommerce to be installed and active.',
							'devlin-geo-pulse'
						)
					);
				}
			);

			return;
		}

		// Load text domain for translations.
		load_plugin_textdomain(
			'devlin-geo-pulse',
			false,
			dirname( DEVLIN_GEO_PULSE_BASENAME ) . '/languages'
		);

		\DevlinGeoPulse\Plugin::instance();
	}
);

// Declare HPOS (High-Performance Order Storage) compatibility.
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
		}
	}
);
