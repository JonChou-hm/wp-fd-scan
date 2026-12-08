<?php
/**
 * Plugin Name: WebGears AI Blog Publisher
 * Plugin URI: https://webgears.net/en/ai-blog-publisher/
 * Description: Turn a list of topics into finished blog posts with OpenAI or Google Gemini (free tier available): topic queue, Unsplash featured images, an internal link to your key page and daily scheduling.
 * Version: 1.2.1
 * Author: WebGears
 * Author URI: https://webgears.net/en/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: webgears-ai-blog-publisher
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

define( 'WGBP_VERSION', '1.2.1' );
define( 'WGBP_PLUGIN_FILE', __FILE__ );
define( 'WGBP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WGBP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WGBP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once WGBP_PLUGIN_DIR . 'includes/class-addons.php';
require_once WGBP_PLUGIN_DIR . 'includes/class-activator.php';
require_once WGBP_PLUGIN_DIR . 'includes/class-loader.php';

register_activation_hook( __FILE__, array( 'WGBP_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WGBP_Activator', 'deactivate' ) );

function wgbp_init() {
        WGBP_Loader::init();
}
add_action( 'plugins_loaded', 'wgbp_init' );

// Translations come from translate.wordpress.org and are loaded by WordPress automatically.
