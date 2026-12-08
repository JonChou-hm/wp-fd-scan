<?php
/**
 * Plugin Name:       Kloos Newsroom Sync Receiver
 * Description:       Receives posts from Kloos Newsroom Sync Publisher over a signed REST API and imports them idempotently.
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Kloos Eduard-Andreas
 * Author URI:        https://klooseduard.ro
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kloos-newsroom-sync-receiver
 * Domain Path:       /languages
 *
 * @package WPNewsSync\Receiver
 */

defined( 'ABSPATH' ) || exit;

define( 'KNSRCV_VERSION', '1.2.0' );
define( 'KNSRCV_PROTOCOL_VERSION', '1.0' );
define( 'KNSRCV_MIN_PHP', '7.4' );
define( 'KNSRCV_MIN_WP', '6.0' );
define( 'KNSRCV_FILE', __FILE__ );
define( 'KNSRCV_DIR', plugin_dir_path( __FILE__ ) );
define( 'KNSRCV_URL', plugin_dir_url( __FILE__ ) );

/*
 * Keep this file parseable on old PHP versions so the admin notice below can
 * be shown instead of a fatal error. Everything that needs PHP 7.4 lives in
 * includes/ and is only loaded once the requirements are met.
 */
if (
	version_compare( PHP_VERSION, KNSRCV_MIN_PHP, '<' )
	|| version_compare( $GLOBALS['wp_version'], KNSRCV_MIN_WP, '<' )
) {
	add_action(
		'admin_notices',
		static function () {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: required PHP version, 2: required WordPress version. */
						__( 'Kloos Newsroom Sync Receiver requires PHP %1$s or newer and WordPress %2$s or newer. The plugin is inactive.', 'kloos-newsroom-sync-receiver' ),
						KNSRCV_MIN_PHP,
						KNSRCV_MIN_WP
					)
				)
			);
		}
	);
	return;
}

require_once KNSRCV_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, array( 'WPNewsSync\Receiver\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPNewsSync\Receiver\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\WPNewsSync\Receiver\Plugin::instance()->boot();
	}
);
