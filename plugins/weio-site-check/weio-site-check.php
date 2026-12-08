<?php
/**
 * Plugin Name:       Weio Site Check
 * Description:       Checks your site's HTTPS setup, SSL certificate, mixed content, core file integrity, PHP files in uploads, spam and cloaking signs, new admin accounts and WooCommerce checkout, and explains each finding in plain English.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Weio
 * Author URI:        https://weio.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       weio-site-check
 *
 * @package WeioSiteCheck
 */

defined( 'ABSPATH' ) || exit;

define( 'WEIO_SC_VERSION', '1.0.0' );
define( 'WEIO_SC_FILE', __FILE__ );
define( 'WEIO_SC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WEIO_SC_URL', plugin_dir_url( __FILE__ ) );

require_once WEIO_SC_DIR . 'includes/class-weio-sc-spam.php';
require_once WEIO_SC_DIR . 'includes/class-weio-sc-checks.php';
require_once WEIO_SC_DIR . 'includes/class-weio-sc-plugin.php';
require_once WEIO_SC_DIR . 'includes/class-weio-sc-admin.php';

register_activation_hook( __FILE__, array( 'Weio_SC_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Weio_SC_Plugin', 'deactivate' ) );

Weio_SC_Plugin::init();
if ( is_admin() ) {
	Weio_SC_Admin::init();
}
