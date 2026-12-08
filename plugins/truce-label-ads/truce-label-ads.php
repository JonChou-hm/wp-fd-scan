<?php
/**
 * Plugin Name:       Truce Label Ads
 * Description:       Lightweight, safe ad manager for vetted networks. Pick a network (AdSense, Google Ad Manager, Media.net, Ezoic) or a direct/affiliate banner, enter only your IDs, and the plugin generates the correct, controlled ad code for you. No pasting of arbitrary scripts.
 * Version:           1.0.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Truce Label
 * Author URI:        https://trucelabel.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       truce-label-ads
 * Domain Path:       /languages
 *
 * Original code written from scratch.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'TLADS_VERSION', '1.0.1' );
define( 'TLADS_FILE', __FILE__ );
define( 'TLADS_DIR', plugin_dir_path( __FILE__ ) );
define( 'TLADS_URL', plugin_dir_url( __FILE__ ) );
define( 'TLADS_BASENAME', plugin_basename( __FILE__ ) );
define( 'TLADS_OPTION', 'tlads_settings' );
define( 'TLADS_CAP', 'manage_options' );

if ( ! defined( 'TLADS_MAX_UNITS' ) ) {
	define( 'TLADS_MAX_UNITS', 30 );
}

require_once TLADS_DIR . 'includes/class-tlads-settings.php';
require_once TLADS_DIR . 'includes/class-tlads-networks.php';
require_once TLADS_DIR . 'includes/class-tlads-render.php';
require_once TLADS_DIR . 'includes/class-tlads-placement.php';
require_once TLADS_DIR . 'includes/class-tlads-shortcode.php';
require_once TLADS_DIR . 'includes/class-tlads-widget.php';
require_once TLADS_DIR . 'includes/class-tlads-plugin.php';

if ( is_admin() ) {
	require_once TLADS_DIR . 'includes/class-tlads-admin.php';
}

/**
 * Activation: seed default settings.
 *
 * @return void
 */
function tlads_activate() {
	if ( false === get_option( TLADS_OPTION, false ) ) {
		add_option( TLADS_OPTION, TLAds_Settings::defaults() );
	}
}
register_activation_hook( __FILE__, 'tlads_activate' );

/**
 * Boot the plugin.
 *
 * @return void
 */
function tlads() {
	return TLAds_Plugin::instance();
}
add_action( 'plugins_loaded', 'tlads' );
