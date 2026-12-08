<?php
/**
 * Plugin Name:       OGNIVID Library
 * Plugin URI:        https://assets.ognivid.com/downloads/ognivid-library/
 * Description:       Ready-made Elementor templates from OGNIVID. Click the OGNIVID button in the Elementor editor to browse, preview and insert templates. Free templates work right away; premium templates need a license key.
 * Version:           1.1.0
 * Author:            OGNIVID
 * Author URI:        https://assets.ognivid.com/
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ognivid-library
 *
 * @package OgnividLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OGNIVID_LIB_VERSION', '1.1.0' );
define( 'OGNIVID_LIB_FILE', __FILE__ );
define( 'OGNIVID_LIB_DIR', plugin_dir_path( __FILE__ ) );
define( 'OGNIVID_LIB_URL', plugin_dir_url( __FILE__ ) );

/** Template & license server. */
define( 'OGNIVID_LIB_STORE_URL', 'https://assets.ognivid.com' );
/** EDD product ID of "OGNIVID Library" on assets.ognivid.com. */
define( 'OGNIVID_LIB_ITEM_ID', 47 );
define( 'OGNIVID_LIB_ITEM_NAME', 'OGNIVID Library' );

require_once OGNIVID_LIB_DIR . 'includes/class-license.php';

Ognivid_Lib_License::init();

add_action( 'plugins_loaded', 'ognivid_lib_boot', 20 );

/**
 * Start the Elementor integration once Elementor is loaded.
 */
function ognivid_lib_boot() {
	if ( ! did_action( 'elementor/loaded' ) ) {
		add_action( 'admin_notices', 'ognivid_lib_notice_elementor' );
		return;
	}
	require_once OGNIVID_LIB_DIR . 'includes/class-source.php';
	require_once OGNIVID_LIB_DIR . 'includes/class-library.php';
	Ognivid_Lib_Library::init();
}

/**
 * Notice shown on the Plugins screen when Elementor is not active.
 */
function ognivid_lib_notice_elementor() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'plugins' !== $screen->id ) {
		return;
	}
	echo '<div class="notice notice-error is-dismissible"><p>' .
		esc_html__( 'OGNIVID Library requires the Elementor plugin to be active.', 'ognivid-library' ) .
		'</p></div>';
}
