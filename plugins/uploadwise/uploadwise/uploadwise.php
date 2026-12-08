<?php
/**
 * Plugin Name:       Uploadwise
 * Description:       See which images in your media library are in use and which are not, how much space each takes, make them smaller with one click, serve smaller WebP or AVIF copies, write alt text, captions and descriptions one at a time or in bulk, find duplicates, and sort images into folders. Everything runs on your own server.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Cameron Nimmo
 * Author URI:        https://cameronnimmo.co.uk/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       uploadwise
 *
 * @package Uploadwise
 */

defined( 'ABSPATH' ) || exit;

define( 'IMGW_VERSION', '1.0.0' );
define( 'IMGW_DB', '3' );
define( 'IMGW_FILE', __FILE__ );
define( 'IMGW_DIR', plugin_dir_path( __FILE__ ) );
define( 'IMGW_URL', plugin_dir_url( __FILE__ ) );

require_once IMGW_DIR . 'includes/install.php';
require_once IMGW_DIR . 'includes/settings.php';
require_once IMGW_DIR . 'includes/helpers.php';
require_once IMGW_DIR . 'includes/scan.php';
require_once IMGW_DIR . 'includes/optimise.php';
require_once IMGW_DIR . 'includes/convert.php';
require_once IMGW_DIR . 'includes/organise.php';
require_once IMGW_DIR . 'includes/query.php';
require_once IMGW_DIR . 'includes/media.php';

if ( is_admin() ) {
	require_once IMGW_DIR . 'includes/admin.php';
	require_once IMGW_DIR . 'includes/admin-images.php';
	require_once IMGW_DIR . 'includes/admin-text.php';
	require_once IMGW_DIR . 'includes/admin-tools.php';
	require_once IMGW_DIR . 'includes/ajax.php';
}

register_activation_hook( __FILE__, 'imgw_activate' );
register_deactivation_hook( __FILE__, 'imgw_deactivate' );
add_action( 'plugins_loaded', 'imgw_maybe_upgrade' );

/* "Open" and "Settings" links on the Plugins screen. */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( imgw_base_url() ) . '">' . esc_html__( 'Open', 'uploadwise' ) . '</a>',
			'<a href="' . esc_url( add_query_arg( 'tab', 'settings', imgw_base_url() ) ) . '">' . esc_html__( 'Settings', 'uploadwise' ) . '</a>'
		);
		return $links;
	}
);
