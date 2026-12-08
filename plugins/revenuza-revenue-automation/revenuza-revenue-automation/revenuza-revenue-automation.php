<?php
/**
 * Plugin Name:       Revenuza Revenue Automation
 * Plugin URI:        https://revenuza.com/free-download
 * Description:       Recover abandoned carts and automate customer communication for WooCommerce stores using WhatsApp.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            Revenuza
 * Author URI:        https://revenuza.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       revenuza-revenue-automation
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 * Requires Plugins:  woocommerce
 *
 * @package Revenuza\RevenueAutomation
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'REVENUZA_REVENUE_AUTOMATION_VERSION' ) ) {
	define( 'REVENUZA_REVENUE_AUTOMATION_VERSION', '1.0.0' );
}

if ( ! defined( 'REVENUZA_RA_VERSION' ) ) {
	define( 'REVENUZA_RA_VERSION', '1.0.0' );
}

if ( ! defined( 'REVENUZA_RA_DB_VERSION' ) ) {
	define( 'REVENUZA_RA_DB_VERSION', '1.0.2' );
}

if ( ! defined( 'REVENUZA_RA_PLUGIN_FILE' ) ) {
	define( 'REVENUZA_RA_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'REVENUZA_RA_PLUGIN_DIR' ) ) {
	define( 'REVENUZA_RA_PLUGIN_DIR', plugin_dir_path( REVENUZA_RA_PLUGIN_FILE ) );
}

if ( ! defined( 'REVENUZA_RA_PLUGIN_URL' ) ) {
	define( 'REVENUZA_RA_PLUGIN_URL', plugin_dir_url( REVENUZA_RA_PLUGIN_FILE ) );
}

if ( ! defined( 'REVENUZA_RA_PLUGIN_BASENAME' ) ) {
	define( 'REVENUZA_RA_PLUGIN_BASENAME', plugin_basename( REVENUZA_RA_PLUGIN_FILE ) );
}

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			echo '<div class="notice notice-error"><p>';
			echo esc_html__(
				'Revenuza Revenue Automation requires PHP 8.1 or higher.',
				'revenuza-revenue-automation'
			);
			echo '</p></div>';
		}
	);

	return;
}

require_once REVENUZA_RA_PLUGIN_DIR . 'includes/Autoloader.php';

Revenuza\RevenueAutomation\Autoloader::register();

register_activation_hook( REVENUZA_RA_PLUGIN_FILE, array( 'Revenuza\\RevenueAutomation\\Activator', 'activate' ) );
register_deactivation_hook( REVENUZA_RA_PLUGIN_FILE, array( 'Revenuza\\RevenueAutomation\\Deactivator', 'deactivate' ) );

/**
 * Returns the main plugin instance.
 *
 * @return Revenuza\RevenueAutomation\Plugin
 */
function revenuza_revenue_automation(): Revenuza\RevenueAutomation\Plugin {
	return Revenuza\RevenueAutomation\Plugin::instance();
}

add_action(
	'plugins_loaded',
	static function (): void {
		revenuza_revenue_automation()->init();
	},
	20
);
