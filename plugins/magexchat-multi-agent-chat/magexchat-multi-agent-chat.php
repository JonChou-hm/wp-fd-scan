<?php
/**
 * Plugin Name: Magexchat - Multi-Agent Chat
 * Description: A powerful WhatsApp chat plugin that allows multiple agents, predefined messages, and page-level control.
 * Version: 1.0.0
 * Author: Magexweb
 * Author URI: https://magexweb.com/
 * License: GPL2+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: magexchat-multi-agent-chat
 * Domain Path: /languages
 *
 * @since   1.0.0
 * @package Magexchat_Multi_Agent_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Define plugin constants.
 *
 * @since 1.0.0
 */
define( 'MAGEXCHAT_VERSION', '1.0.0' );
define( 'MAGEXCHAT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEXCHAT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MAGEXCHAT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Include core loader class.
 *
 * @since 1.0.0
 */
require_once MAGEXCHAT_PLUGIN_DIR . 'includes/class-magexchat-loader.php';

/**
 * Initialize the plugin.
 *
 * Creates an instance of the loader class and runs it to initialize
 * all plugin functionality.
 *
 * @since 1.0.0
 */
function magexchat_chat_run() {
	$plugin = new Magexchat_Loader();
	$plugin->run();
}

/**
 * Register activation hook.
 *
 * @since 1.0.0
 */
register_activation_hook( __FILE__, array( 'Magexchat_Loader', 'activate' ) );

/**
 * Register deactivation hook.
 *
 * @since 1.0.0
 */
register_deactivation_hook( __FILE__, array( 'Magexchat_Loader', 'deactivate' ) );

/**
 * Run the plugin.
 *
 * @since 1.0.0
 */
magexchat_chat_run();
