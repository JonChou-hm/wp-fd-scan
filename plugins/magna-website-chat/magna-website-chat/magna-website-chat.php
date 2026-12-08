<?php
/**
 * Plugin Name:       Magna Website Chat
 * Description:       A fast, friendly chat bubble for your site. Business hours, quick answers you write yourself, and every message and lead saved to an inbox in your WordPress dashboard with email alerts.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Magna WebWorks
 * Author URI:        https://magnawebworks.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       magna-website-chat
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

define( 'MAGNA_WSC_VERSION', '1.0.1' );
define( 'MAGNA_WSC_DB_VERSION', '1' );
define( 'MAGNA_WSC_FILE', __FILE__ );
define( 'MAGNA_WSC_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGNA_WSC_URL', plugin_dir_url( __FILE__ ) );

require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-settings.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-hours.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-db.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-chat.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-rest.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-frontend.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-privacy.php';
require_once MAGNA_WSC_DIR . 'includes/class-magna-wsc-admin.php';

register_activation_hook( __FILE__, array( 'Magna_WSC_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Magna_WSC_DB', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Magna_WSC_DB', 'maybe_upgrade' ) );
add_action( 'init', array( 'Magna_WSC_Frontend', 'init' ) );
add_action( 'rest_api_init', array( 'Magna_WSC_REST', 'register' ) );
add_action( 'magna_wsc_cleanup', array( 'Magna_WSC_DB', 'cleanup' ) );
Magna_WSC_Privacy::hooks();

if ( is_admin() ) {
	Magna_WSC_Admin::hooks();
}
