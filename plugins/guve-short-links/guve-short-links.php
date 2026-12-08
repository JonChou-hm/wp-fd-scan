<?php
/**
 * Plugin Name:       Guve Short Links
 * Description:       Creates a short link on your own Guve domain for every post you publish, and shows it in a "Short link" column, in the editor and as the WordPress shortlink.
 * Version:           1.0.4
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Guve
 * Author URI:        https://guve.io/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       guve-short-links
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GUVESL_VERSION', '1.0.4' );
define( 'GUVESL_FILE', __FILE__ );
define( 'GUVESL_DIR', plugin_dir_path( __FILE__ ) );
define( 'GUVESL_URL', plugin_dir_url( __FILE__ ) );

require_once GUVESL_DIR . 'includes/class-guvesl-api.php';
require_once GUVESL_DIR . 'includes/class-guvesl-links.php';
require_once GUVESL_DIR . 'includes/class-guvesl-admin.php';

GuveSL_Links::init();

if ( is_admin() ) {
	GuveSL_Admin::init();
}
