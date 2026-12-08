<?php
/**
 * Plugin Name: Neutrope Agent Bridge
 * Description: Token-authenticated site information and opt-in page drafting and publishing.
 * Version: 0.2.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: neutropeinc
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: neutrope-agent-bridge
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

// The legacy uninstall routine deletes shared data. Require a file-only retirement first.
if ( file_exists( WP_PLUGIN_DIR . '/neutrope-wp-agent-bridge/neutrope-wp-agent-bridge.php' ) || defined( 'NWAB_PLUGIN_FILE' ) ) {
	register_activation_hook(
		__FILE__,
		static function (): void {
			wp_die( esc_html__( 'Deactivate Neutrope WP Agent Bridge and archive its folder outside wp-content/plugins before activating Neutrope Agent Bridge. Do not use Delete: it removes shared tokens and logs.', 'neutrope-agent-bridge' ) );
		}
	);
	add_action(
		'admin_notices',
		static function (): void {
			$screen = get_current_screen();
			if ( current_user_can( 'manage_options' ) && $screen && in_array( $screen->id, array( 'plugins', 'settings_page_neutrope-wp-agent-bridge' ), true ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Neutrope Agent Bridge is paused because another copy remains. Deactivate the old copy and archive its folder outside wp-content/plugins; do not use Delete.', 'neutrope-agent-bridge' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'NWAB_VERSION', '0.2.0' );
define( 'NWAB_PLUGIN_FILE', __FILE__ );
define( 'NWAB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-sanitizer.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-token-store.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-auth.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-site-info.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-inventory.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-logger.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-rest-controller.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-pages.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-admin.php';
require_once NWAB_PLUGIN_DIR . 'includes/class-nwab-plugin.php';

register_activation_hook( __FILE__, array( 'NWAB_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NWAB_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'NWAB_Plugin', 'boot' ) );
