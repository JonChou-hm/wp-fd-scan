<?php
/**
 * Plugin Name:       GEO 360 AI Search Toolkit
 * Plugin URI:        https://geo360.top/en/docs/
 * Description:       Technical SEO helpers for AI search (feed noindex, image loading, preload hints, slug advisor, IndexNow) plus optional GEO scoring and writing-style checks by the GEO 360 service.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            GEO 360
 * Author URI:        https://geo360.top/en/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       geo-360-ai-search-toolkit
 * Domain Path:       /languages
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'GK360_VER', '1.0.1' );
define( 'GK360_FILE', __FILE__ );
define( 'GK360_DIR', plugin_dir_path( __FILE__ ) );
define( 'GK360_URL', plugin_dir_url( __FILE__ ) );
define( 'GK360_OPT', 'gk360_settings' );

/**
 * Module switches and their defaults. Everything except the editor-only slug advisor is off
 * until the site owner turns it on, so activating the plugin changes nothing on public pages.
 *
 * @return array
 */
function gk360_settings() {
	$defaults = array(
		'noindex_feed' => 0,
		'image_load'   => 0,
		'preload'      => 0,
		'preload_urls' => '',
		'font_order'   => 0,
		'slug'         => 1,
		'indexnow'     => 0,
	);
	$saved = get_option( GK360_OPT, array() );
	return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
}

/**
 * Whether a module is switched on.
 *
 * @param string $key Module key.
 * @return bool
 */
function gk360_on( $key ) {
	$s = gk360_settings();
	return ! empty( $s[ $key ] );
}

require_once GK360_DIR . 'includes/class-gk360-service.php';
require_once GK360_DIR . 'includes/class-gk360-analyzer.php';
require_once GK360_DIR . 'includes/class-gk360-admin.php';

/**
 * Loads the local modules the site owner switched on. None of them needs an account.
 */
function gk360_load_modules() {
	$modules = array(
		'noindex_feed' => 'noindex-feed.php',
		'image_load'   => 'image-loading.php',
		'preload'      => 'preload.php',
		'font_order'   => 'font-order.php',
		'slug'         => 'slug-advisor.php',
		'indexnow'     => 'indexnow.php',
	);
	foreach ( $modules as $key => $file ) {
		if ( gk360_on( $key ) ) {
			require_once GK360_DIR . 'includes/modules/' . $file;
		}
	}
}
add_action( 'plugins_loaded', 'gk360_load_modules', 5 );

GK360_Service::init();
GK360_Analyzer::init();
GK360_Admin::init();

register_activation_hook( __FILE__, 'gk360_activate' );

/**
 * Activation: remember to show the one-time welcome notice. No network call, no content change.
 */
function gk360_activate() {
	if ( ! get_option( 'gk360_notice_done' ) ) {
		update_option( 'gk360_notice_show', 1, false );
	}
	if ( ! get_option( 'gk360_activated_at' ) ) {
		update_option( 'gk360_activated_at', time(), false );
	}
}

register_deactivation_hook( __FILE__, 'gk360_deactivate' );

/**
 * Deactivation: drop short-lived data. Settings stay so re-activating keeps the configuration.
 */
function gk360_deactivate() {
	delete_option( 'gk360_challenge' );
	delete_option( 'gk360_session_wait' );
	delete_transient( 'gk360_session_err' );
}
