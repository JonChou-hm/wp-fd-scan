<?php
/**
 * Plugin Name:       AI House Knowledge Chat
 * Author URI:        https://profiles.wordpress.org/vunguyenbh/
 * Description:       Hybrid AI chatbot: quick questions go straight to an LLM, deeper questions are answered from your own content with RAG. Built to survive shared hosting.
 * Version:           1.22.12
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Vu Nguyen
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aihouse
 * Domain Path:       /languages
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

// ===== Constants =====
// Shared with uninstall.php, which WordPress runs without ever loading this file.
require_once __DIR__ . '/mybot-constants.php';

define( 'MYBOT_PLUGIN_FILE', __FILE__ );
define( 'MYBOT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MYBOT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MYBOT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// ===== Load core classes =====
require_once MYBOT_PLUGIN_DIR . 'includes/class-mybot-loader.php';
require_once MYBOT_PLUGIN_DIR . 'includes/class-mybot-crypto.php';
require_once MYBOT_PLUGIN_DIR . 'includes/class-mybot-plugin.php';
require_once MYBOT_PLUGIN_DIR . 'includes/class-mybot-activator.php';
require_once MYBOT_PLUGIN_DIR . 'includes/class-mybot-deactivator.php';

// ===== Plugin lifecycle =====
register_activation_hook( __FILE__, array( 'MYBOT_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MYBOT_Deactivator', 'deactivate' ) );

/**
 * Returns the single plugin instance.
 *
 * @return MYBOT_Plugin
 */
function mybot() {
	return MYBOT_Plugin::instance();
}

add_action( 'plugins_loaded', 'mybot', 5 );
