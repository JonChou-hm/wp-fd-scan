<?php
/**
 * Plugin Name:       Kinda SEO Manager
 * Plugin URI:        https://seokinda.com/
 * Description:       Lightweight SEO meta manager. Control titles, meta descriptions, social previews, schema markup, and robots indexing from a clean dashboard.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            seokinda
 * Author URI:        https://profiles.wordpress.org/seokinda/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kinda-seo-manager
 * Domain Path:       /languages
 */

// Block direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants.
 */
define( 'KINDA_SEO_MANAGER_VERSION', '1.0.2' );
define( 'KINDA_SEO_MANAGER_PLUGIN_FILE', __FILE__ );
define( 'KINDA_SEO_MANAGER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KINDA_SEO_MANAGER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'KINDA_SEO_MANAGER_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'KINDA_SEO_MANAGER_OPTION_GROUP', 'kinda_seo_manager_settings' );
if ( ! defined( 'KINDA_SEO_API_URL' ) ) {
	define( 'KINDA_SEO_API_URL', 'https://api.seokinda.com/api' );
}

/**
 * Load plugin textdomain for internationalization.
 */
function kinda_seo_manager_load_textdomain() {
	load_plugin_textdomain(
		'kinda-seo-manager',
		false,
		dirname( plugin_basename( __FILE__ ) ) . '/languages'
	);
}
add_action( 'init', 'kinda_seo_manager_load_textdomain' );

/**
 * Composer-free class loader.
 */
require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'includes/class-kinda-seo-manager-activator.php';
require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'includes/class-kinda-seo-manager-deactivator.php';
require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'includes/class-kinda-seo-manager.php';
require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/class-kinda-seo-manager-admin.php';
require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/class-kinda-seo-manager-metaboxes.php';
require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'includes/class-kinda-seo-manager-frontend.php';

/**
 * Activation hook.
 */
function kinda_seo_manager_activate_plugin() {
	Kinda_SEO_Manager_Activator::activate();
}
register_activation_hook( __FILE__, 'kinda_seo_manager_activate_plugin' );

/**
 * Deactivation hook.
 */
function kinda_seo_manager_deactivate_plugin() {
	Kinda_SEO_Manager_Deactivator::deactivate();
}
register_deactivation_hook( __FILE__, 'kinda_seo_manager_deactivate_plugin' );

/**
 * Boot the plugin.
 */
function kinda_seo_manager_run_plugin() {
	$plugin = new Kinda_SEO_Manager();
	$plugin->run();
}
kinda_seo_manager_run_plugin();
