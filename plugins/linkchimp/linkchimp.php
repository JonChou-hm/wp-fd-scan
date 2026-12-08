<?php
/**
 * Plugin Name:       LinkChimp – Auto Internal Link Builder & SEO Optimizer
 * Plugin URI:        https://chimpjar.com
 * Description:       Automate your internal linking strategy, boost SEO dwell time, and fix orphan posts effortlessly.
 * Version:           1.0.0
 * Author:            Chimpjar
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       linkchimp
 * Domain Path:       /languages
 *
 * @package           LinkChimp
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Define Plugin Constants.
 */
define( 'LINKCHIMP_VERSION', '1.0.0' );
define( 'LINKCHIMP_PATH', plugin_dir_path( __FILE__ ) );
define( 'LINKCHIMP_URL', plugin_dir_url( __FILE__ ) );
define( 'LINKCHIMP_BASENAME', plugin_basename( __FILE__ ) );

/**
 * The code that runs during plugin activation.
 */
function activate_linkchimp() {
	require_once LINKCHIMP_PATH . 'includes/class-linkchimp-db.php';
	LinkChimp_DB::create_tables();
}
register_activation_hook( __FILE__, 'activate_linkchimp' );

/**
 * Load Plugin Textdomain for Translation / i18n Compatibility.
 */
function linkchimp_load_textdomain() {
	load_plugin_textdomain(
		'linkchimp',
		false,
		dirname( LINKCHIMP_BASENAME ) . '/languages'
	);
}
add_action( 'plugins_loaded', 'linkchimp_load_textdomain' );

/**
 * Include Core Dependency Files.
 */
require_once LINKCHIMP_PATH . 'includes/class-linkchimp-db.php';

/**
 * Load Admin Components & Metabox.
 */
if ( is_admin() ) {
	require_once LINKCHIMP_PATH . 'includes/class-linkchimp-admin.php';
	require_once LINKCHIMP_PATH . 'includes/class-linkchimp-metabox.php';
}

/**
 * Load Auto Link Engine.
 */
require_once LINKCHIMP_PATH . 'includes/class-linkchimp-engine.php';