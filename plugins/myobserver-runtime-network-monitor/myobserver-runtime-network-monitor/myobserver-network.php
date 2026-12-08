<?php
/**
 * Plugin Name: My Observer Network Monitor
 * Plugin URI: https://myobserver.io/
 * Description: Local-first network observability foundations for WordPress.
 * Version: 1.0.2
 * Author: MyObserver, DarrisB
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: myobserver-runtime-network-monitor
 * Requires at least: 6.0
 * Requires PHP: 8.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MYOBSERVER_NETWORK_PLUGIN_VERSION', '1.0.2' );
define( 'MYOBSERVER_NETWORK_PLUGIN_FILE', __FILE__ );
define( 'MYOBSERVER_NETWORK_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'MYOBSERVER_NETWORK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

$myobserver_network_plugin_autoload = MYOBSERVER_NETWORK_PLUGIN_PATH . 'vendor/autoload.php';
if ( file_exists( $myobserver_network_plugin_autoload ) ) {
	require_once $myobserver_network_plugin_autoload;
}

require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-myobserver-network-identifiers.php';
require_once MYOBSERVER_NETWORK_PLUGIN_PATH . 'includes/class-mon-plugin.php';

register_activation_hook( MYOBSERVER_NETWORK_PLUGIN_FILE, array( 'MyObserver_Network_Plugin', 'activate' ) );
register_deactivation_hook( MYOBSERVER_NETWORK_PLUGIN_FILE, array( 'MyObserver_Network_Plugin', 'deactivate' ) );

MyObserver_Network_Plugin::instance();
