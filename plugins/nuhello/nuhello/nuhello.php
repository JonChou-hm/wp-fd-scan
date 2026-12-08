<?php
/**
 * Plugin Name: nuhello
 * Description: Put the nuhello AI chatbot on your site and follow chats, brand health and customer feedback from wp-admin.
 * Version: 8.0.0
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Author: nuhello
 * Author URI: https://nuhello.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: nuhello
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NUHELLO_PLUGIN_FILE', __FILE__ );

require_once __DIR__ . '/inc/api.php';
require_once __DIR__ . '/inc/enqueue.php';
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/chatbot.php';
require_once __DIR__ . '/inc/session.php';
require_once __DIR__ . '/inc/widget.php';
require_once __DIR__ . '/inc/woocommerce.php';
require_once __DIR__ . '/inc/activation.php';
