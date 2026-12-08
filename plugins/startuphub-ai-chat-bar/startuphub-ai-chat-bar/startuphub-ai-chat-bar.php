<?php
/**
 * Plugin Name: StartupHub AI Chat Bar
 * Plugin URI: https://www.startuphub.ai/askdock
 * Description: An AI chatbot bar that floats on the page. Readers swipe it up to search your site and ask questions about the page they are reading.
 * Version: 0.5.2
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: StartupHub.AI
 * Author URI: https://www.startuphub.ai
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: startuphub-ai-chat-bar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ASKDOCK_VERSION', '0.5.2' );
define( 'ASKDOCK_PLUGIN_FILE', __FILE__ );
define( 'ASKDOCK_DIR', plugin_dir_path( __FILE__ ) );
/** The answering service. Documented under External services in readme.txt. */
define( 'ASKDOCK_SERVICE_URL', 'https://www.startuphub.ai/api/v1/page-assistant' );

/**
 * Asset version: the plugin version plus the file's modified time, so a
 * changed script or stylesheet is never served from a stale browser cache.
 *
 * @param string $rel Path under the plugin, e.g. assets/front.js.
 * @return string
 */
function askdock_asset_ver( $rel ) {
	$path = ASKDOCK_DIR . $rel;
	return file_exists( $path ) ? ASKDOCK_VERSION . '.' . filemtime( $path ) : ASKDOCK_VERSION;
}

require_once ASKDOCK_DIR . 'includes/class-settings.php';
require_once ASKDOCK_DIR . 'includes/class-rest.php';
require_once ASKDOCK_DIR . 'includes/class-frontend.php';

Askdock_Settings::init();
Askdock_Rest::init();
Askdock_Frontend::init();
