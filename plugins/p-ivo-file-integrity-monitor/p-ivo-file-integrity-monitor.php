<?php
/**
 * Plugin Name: P-ivo File Integrity Monitor
 * Description: Monitors core, plugin, and theme files and sends an email alert if something changes without going through a WP admin update (a sign of possible hacking).
 * Version: 1.0.1
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Author: Pluginivo
 * Author URI: https://pluginivo.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: p-ivo-file-integrity-monitor
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

/*
 * Collision guard. Two copies of this plugin installed under different folder
 * names would declare the same classes, tables and options, and the second
 * copy to load would fatal with "Cannot redeclare class ...".
 *
 * PIVOFIM_LOADED holds the basename of whichever copy loads first in a given
 * request. WP's normal bootstrap loads every already-active plugin before
 * running a *new* activation attempt, so if this file sees the constant
 * already set by a different copy, that copy is already active -- this one
 * must stop immediately, before requiring anything that would redeclare a
 * class, and refuse its own activation with a clear reason instead. Switching
 * copies is just deactivating one and activating the other; the data (tables
 * and options) is shared and stays intact.
 *
 * The activation-blocking callback and the admin notice below are anonymous
 * closures, not named functions or class methods, precisely because this
 * branch runs when a second copy is loading -- a named symbol here would
 * itself be exactly the redeclaration this guard exists to prevent.
 */
if ( defined( 'PIVOFIM_LOADED' ) ) {
	// The very same file being included twice in one request is harmless.
	if ( PIVOFIM_LOADED === plugin_basename( __FILE__ ) ) {
		return;
	}

	$pivofim_active_copy = PIVOFIM_LOADED;

	register_activation_hook(
		__FILE__,
		function () use ( $pivofim_active_copy ) {
			wp_die(
				'<p>' . sprintf(
					/* translators: %s: plugin basename of the copy that is already active */
					esc_html__( 'P-ivo File Integrity Monitor could not be activated because another copy (%s) is already active. Deactivate it first if you want to switch to this copy -- your data (baseline, event log, settings) stays intact either way.', 'p-ivo-file-integrity-monitor' ),
					esc_html( $pivofim_active_copy )
				) . '</p>',
				esc_html__( 'Plugin activation blocked', 'p-ivo-file-integrity-monitor' ),
				array( 'back_link' => true )
			);
		}
	);

	add_action(
		'admin_notices',
		function () use ( $pivofim_active_copy ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			echo '<div class="notice notice-error"><p>' . sprintf(
				/* translators: %s: plugin basename of the copy that is actually running */
				esc_html__( 'P-ivo File Integrity Monitor is active but not running: another copy (%s) is also active, and only one can run at a time. Deactivate one of them.', 'p-ivo-file-integrity-monitor' ),
				esc_html( $pivofim_active_copy )
			) . '</p></div>';
		}
	);

	return;
}

define( 'PIVOFIM_LOADED', plugin_basename( __FILE__ ) );

define( 'PIVOFIM_VERSION', '1.0.1' );
define( 'PIVOFIM_DB_VERSION', '1.0' );
define( 'PIVOFIM_FILE', __FILE__ );
define( 'PIVOFIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'PIVOFIM_URL', plugin_dir_url( __FILE__ ) );
define( 'PIVOFIM_BASENAME', plugin_basename( __FILE__ ) );
define( 'PIVOFIM_TABLE_FILES', 'pivofim_files' );
define( 'PIVOFIM_TABLE_EVENTS', 'pivofim_events' );
define( 'PIVOFIM_ADMIN_SLUG', 'pivofim' );
define( 'PIVOFIM_SETTINGS_SLUG', 'pivofim-settings' );

require_once PIVOFIM_DIR . 'includes/class-pivofim-activator.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-deactivator.php';
require_once PIVOFIM_DIR . 'includes/class-pivofim-plugin.php';

register_activation_hook( __FILE__, array( 'Pivofim_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Pivofim_Deactivator', 'deactivate' ) );

add_action( 'plugins_loaded', array( Pivofim_Plugin::instance(), 'run' ) );
