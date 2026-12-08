<?php
/**
 * Plugin Name:       NonStop Content Exporter
 * Plugin URI:        https://nonstopdev.us/plugin/nonstop-content-exporter/
 * Description:       Export clean WordPress page and post content as HTML or plain text — no page builder code, no noise.
 * Version:           2.2.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            NonStop Dev
 * Author URI:        https://nonstopdev.us
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nonstop-content-exporter
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * If the Pro edition is installed and active, the free edition stands down.
 * Both editions share the same class/constant names, so running them together
 * would fatal. Pro is a superset (it also exports pages + posts), so nothing
 * is lost — the Pro plugin also deactivates this one on its side.
 */
if ( ! function_exists( 'wpexpc_pro_is_active' ) ) {
	function wpexpc_pro_is_active(): bool {
		if ( defined( 'WPEXPC_PRO_ACTIVE' ) ) {
			return true;
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $active as $plugin ) {
			if ( 0 === strpos( (string) $plugin, 'nonstop-content-exporter-pro/' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( wpexpc_pro_is_active() ) {
	return;
}

// -------------------------------------------------------------------------
// Plugin bootstrap
// -------------------------------------------------------------------------

define( 'WPEXPC_VERSION', '2.2.2' );
define( 'WPEXPC_FILE',    __FILE__ );
define( 'WPEXPC_DIR',     plugin_dir_path( __FILE__ ) );
define( 'WPEXPC_URL',     plugin_dir_url( __FILE__ ) );
define( 'WPEXPC_SLUG',    'nonstop-content-exporter' );
define( 'WPEXPC_PRO_URL', 'https://nonstopdev.us/plugin/nonstop-content-exporter/' );

require_once WPEXPC_DIR . 'includes/class-exporter.php';
require_once WPEXPC_DIR . 'includes/class-settings.php';
require_once WPEXPC_DIR . 'includes/class-admin.php';
require_once WPEXPC_DIR . 'includes/class-plugin.php';

add_action( 'plugins_loaded', array( 'WPEXPC_Plugin', 'instance' ) );
