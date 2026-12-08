<?php
/**
 * Plugin Name:       HTsend Live Chat & Team Inbox
 * Plugin URI:        https://htchat.app/wordpress-live-chat
 * Description:       HTchat live chat, AI support and team inbox integration for WordPress.
 * Version:           1.0.21
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            HTchat
 * Author URI:        https://htchat.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       htsend-live-chat
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'HTCHAT_VERSION' ) ) {
	return; // Another copy is already loaded — never inject the widget twice.
}

define( 'HTCHAT_VERSION', '1.0.21' );
define( 'HTCHAT_FILE', __FILE__ );
define( 'HTCHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'HTCHAT_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'HTCHAT_APP_URL' ) ) {
	// Can be overridden in wp-config.php for self-hosted or staging HTchat instances.
	define( 'HTCHAT_APP_URL', 'https://htchat.app' );
}

require_once HTCHAT_DIR . 'includes/class-htchat-settings.php';
require_once HTCHAT_DIR . 'includes/class-htchat-api.php';
require_once HTCHAT_DIR . 'includes/class-htchat-frontend.php';
require_once HTCHAT_DIR . 'includes/class-htchat-cache.php';
require_once HTCHAT_DIR . 'includes/class-htchat-stores.php';
require_once HTCHAT_DIR . 'includes/class-htchat-woo.php';

add_action( 'plugins_loaded', function () {
	load_plugin_textdomain( 'htsend-live-chat', false, dirname( plugin_basename( HTCHAT_FILE ) ) . '/languages' );
	HTchat_Frontend::init();
	HTchat_Woo::init();
	if ( is_admin() ) {
		require_once HTCHAT_DIR . 'admin/class-htchat-admin.php';
		HTchat_Admin::init();
	}
} );

register_activation_hook( __FILE__, function () {
	if ( false === get_option( HTchat_Settings::OPTION ) ) {
		add_option( HTchat_Settings::OPTION, HTchat_Settings::defaults() );
	}
	set_transient( 'htchat_activation_redirect', 1, 60 );
} );
