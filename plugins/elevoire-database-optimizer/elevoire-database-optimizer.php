<?php
/**
 * Plugin Name:       Elevoire Database Optimizer
 * Plugin URI:        https://wordpress.org/plugins/elevoire-database-optimizer/
 * Description:       Safely find and clean unnecessary database data — post revisions, auto-drafts, trashed content, spam comments, and expired transients — with clear previews, batched processing, and optional table optimization. No account, no tracking, no external requests.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Tested up to:      7.1
 * Author:            Elevoire
 * Author URI:        https://elevoire.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       elevoire-database-optimizer
 * Domain Path:       /languages
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

define( 'EDBO_VERSION', '1.0.0' );
define( 'EDBO_PLUGIN_FILE', __FILE__ );
define( 'EDBO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EDBO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'EDBO_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once EDBO_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'EDBO_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'EDBO_Plugin', 'deactivate' ) );

/**
 * Boot the plugin on `init`.
 */
function edbo_boot_plugin() {
	EDBO_Plugin::instance();
}
add_action( 'init', 'edbo_boot_plugin', 5 );

