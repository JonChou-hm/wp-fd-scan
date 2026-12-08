<?php
/**
 * Plugin Name:       Fixora 404 Redirect Homepage
 * Description:       Sends visitors who hit a missing page to your site homepage. Can be turned off in Settings.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Fixora Labs
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fixora-404-redirect-homepage
 *
 * @package Fixora404RedirectHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FX404_VERSION', '1.0.0' );
define( 'FX404_PLUGIN_FILE', __FILE__ );
define( 'FX404_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once FX404_PLUGIN_DIR . 'includes/class-fx404-redirect.php';
require_once FX404_PLUGIN_DIR . 'includes/class-fx404-settings.php';

/**
 * Default redirect mode after activation.
 *
 * @return string
 */
function fx404_default_redirect_mode() {
	return 'on';
}

/**
 * Option keys and default values (autoload off).
 *
 * @return array<string, mixed>
 */
function fx404_default_options() {
	return array(
		'fx404_redirect_mode'        => 'on',
		'fx404_redirect_type'        => '302',
		'fx404_redirect_destination' => 'home',
		'fx404_redirect_page_id'     => 0,
		'fx404_log_enabled'          => 'on',
		'fx404_404_log'              => array(),
	);
}

/**
 * Plugin activation: seed options with autoload disabled.
 */
function fx404_activate() {
	foreach ( fx404_default_options() as $fx404_key => $fx404_value ) {
		if ( false === get_option( $fx404_key, false ) ) {
			add_option( $fx404_key, $fx404_value, '', false );
		}
	}
}

register_activation_hook( __FILE__, 'fx404_activate' );

/**
 * Bootstrap plugin components.
 */
function fx404_bootstrap() {
	FX404_Redirect::instance();
	if ( is_admin() ) {
		FX404_Settings::instance();
	}
}

add_action( 'plugins_loaded', 'fx404_bootstrap' );
