<?php
/**
 * Plugin Name:       DesignOrbital Starter Blocks
 * Description:       Free Gutenberg blocks, block extensions and a Design Library of ready-made patterns for any WordPress block theme.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      7.4
 * Author:            DesignOrbital
 * Author URI:        https://designorbital.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       designorbital-starter-blocks
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the plugin, unless the Pro version is active and replaces it.
 *
 * Checked on `plugins_loaded`, so every plugin is loaded whatever the order.
 */
function dosb_lite_load() {
	if ( defined( 'DOSB_PRO_VERSION' ) ) {
		return;
	}

	define( 'DOSB_VERSION', '1.0.0' );
	define( 'DOSB_FILE', __FILE__ );
	define( 'DOSB_DIR', trailingslashit( plugin_dir_path( DOSB_FILE ) ) );

	require_once DOSB_DIR . 'includes/bootstrap.php';
}
add_action( 'plugins_loaded', 'dosb_lite_load', 5 );

/**
 * Asks for the plugin's admin page to open after activation.
 *
 * Only a short-lived flag is set here; the redirect happens on the next admin
 * load (includes/admin-page.php). Network-wide activation does not redirect.
 *
 * @param bool $network_wide Whether the plugin is activated for the whole network.
 */
function dosb_lite_activate( $network_wide = false ) {
	if ( ! $network_wide ) {
		set_transient( 'dosb_activation_redirect', 1, 30 );
	}
}
register_activation_hook( __FILE__, 'dosb_lite_activate' );
