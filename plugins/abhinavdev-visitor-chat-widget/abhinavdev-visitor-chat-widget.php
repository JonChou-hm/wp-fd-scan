<?php
/**
 * Plugin Name:       Abhinavdev Visitor Chat Widget
 * Plugin URI:        https://wordpress.org/plugins/abhinavdev-visitor-chat-widget/
 * Description:       A lightweight, modern, and customizable chat button and popup widget for WordPress. Connect directly with your website visitors via WhatsApp.
 * Version:           1.0.3
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Abhinav Saxena
 * Author URI:        https://profiles.wordpress.org/abhinavdev/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       abhinavdev-visitor-chat-widget
 * Domain Path:       /languages
 *
 * @package           Abhinavdev_Visitor_Chat
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'ABHINAVDEV_C2C_VERSION', '1.0.3' );
define( 'ABHINAVDEV_C2C_DIR', plugin_dir_path( __FILE__ ) );
define( 'ABHINAVDEV_C2C_URL', plugin_dir_url( __FILE__ ) );
define( 'ABHINAVDEV_C2C_BASENAME', plugin_basename( __FILE__ ) );
define( 'ABHINAVDEV_C2C_OPTION_NAME', 'abhinavdev_click_to_chat_options' );

// Load classes.
require_once ABHINAVDEV_C2C_DIR . 'includes/class-whatsapp-chat-core.php';
require_once ABHINAVDEV_C2C_DIR . 'includes/class-whatsapp-chat-settings.php';
require_once ABHINAVDEV_C2C_DIR . 'includes/class-whatsapp-chat-frontend.php';
require_once ABHINAVDEV_C2C_DIR . 'includes/class-whatsapp-chat-shortcode.php';

/**
 * Initialize the plugin instance.
 *
 * @return Abhinavdev_WhatsApp_Chat_Core
 */
function abhinavdev_click_to_chat_init() {
	return Abhinavdev_WhatsApp_Chat_Core::get_instance();
}
add_action( 'plugins_loaded', 'abhinavdev_click_to_chat_init' );

/**
 * Plugin activation hook.
 */
function abhinavdev_click_to_chat_activate() {
	$existing = get_option( ABHINAVDEV_C2C_OPTION_NAME );
	if ( false === $existing ) {
		update_option( ABHINAVDEV_C2C_OPTION_NAME, Abhinavdev_WhatsApp_Chat_Core::get_default_settings() );
	}
}
register_activation_hook( __FILE__, 'abhinavdev_click_to_chat_activate' );

/**
 * Add settings action link to plugin page.
 *
 * @param array $links Array of action links.
 * @return array
 */
function abhinavdev_click_to_chat_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'admin.php?page=abhinavdev-visitor-chat-widget' ) ),
		esc_html__( 'Settings', 'abhinavdev-visitor-chat-widget' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . ABHINAVDEV_C2C_BASENAME, 'abhinavdev_click_to_chat_action_links' );
