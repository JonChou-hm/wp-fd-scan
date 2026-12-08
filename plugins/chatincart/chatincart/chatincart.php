<?php
/**
 * Plugin Name:       ChatInCart – AI Chatbot & Live Chat
 * Plugin URI:        https://www.chatincart.com/products/chat-widget
 * Description:       Add your ChatInCart AI chatbot and live chat to your WordPress or WooCommerce site. Answers visitors from your own content and hands off to your team, with unlimited free human chat.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            ChatInCart
 * Author URI:        https://www.chatincart.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chatincart
 *
 * @package ChatInCart
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CHATINCART_VERSION', '1.0.0' );
define( 'CHATINCART_FILE', __FILE__ );
define( 'CHATINCART_OPTION', 'chatincart_settings' );

require_once __DIR__ . '/includes/class-chatincart-options.php';
require_once __DIR__ . '/includes/class-chatincart-frontend.php';

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-chatincart-admin.php';
	ChatInCart_Admin::init();
}

ChatInCart_Frontend::init();

register_activation_hook( __FILE__, array( 'ChatInCart_Options', 'activate' ) );
