<?php
/**
 * Plugin Name:       ProtoXen Comment Control
 * Plugin URI:        https://protoxen.com/products/comment-control/
 * Description:       Fast, zero-bloat comment governance, invisible anti-spam shield, privacy protection, and SEO optimization.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ProtoXen
 * Author URI:        https://protoxen.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       protoxen-comment-control
 * Domain Path:       /languages
 *
 * @package           ProtoXen_Comment_Control
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Current plugin version.
 */
define( 'PROTOXEN_COMMENT_CONTROL_VERSION', '1.0.0' );

/**
 * Plugin directory path with trailing slash.
 */
define( 'PROTOXEN_COMMENT_CONTROL_PATH', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL with trailing slash.
 */
define( 'PROTOXEN_COMMENT_CONTROL_URL', plugin_dir_url( __FILE__ ) );

/**
 * Main plugin basename.
 */
define( 'PROTOXEN_COMMENT_CONTROL_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Backward compatibility constants.
 */
if ( ! defined( 'COMMENT_CONTROL_VERSION' ) ) {
	define( 'COMMENT_CONTROL_VERSION', PROTOXEN_COMMENT_CONTROL_VERSION );
	define( 'COMMENT_CONTROL_PATH', PROTOXEN_COMMENT_CONTROL_PATH );
	define( 'COMMENT_CONTROL_URL', PROTOXEN_COMMENT_CONTROL_URL );
	define( 'COMMENT_CONTROL_BASENAME', PROTOXEN_COMMENT_CONTROL_BASENAME );
}

/**
 * Load core orchestrator class.
 */
require_once PROTOXEN_COMMENT_CONTROL_PATH . 'includes/class-protoxen-comment-control.php';

/**
 * Execution initialization hook.
 */
function protoxen_comment_control_run() {
	ProtoXen_Comment_Control::get_instance();
}
add_action( 'plugins_loaded', 'protoxen_comment_control_run' );

/**
 * Backward compatibility initialization function.
 */
function comment_control_run() {
	protoxen_comment_control_run();
}
