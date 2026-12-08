<?php
/**
 * Plugin Name: SEO Outdated Content Detector
 * Description: Detect and manage outdated or decaying content.
 * Version: 1.0.0
 * Author: Guillaume Soustelle
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: seo-outdated-content-detector
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

// Plugin version constant for cache-busting and reference.
if ( ! defined( 'SEO_OCD_VERSION' ) ) {
	define( 'SEO_OCD_VERSION', '1.0.0' );
}

// Plugin path/url constants for reliable pathing regardless of install folder name.
if ( ! defined( 'SEO_OCD_PLUGIN_FILE' ) ) {
	define( 'SEO_OCD_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'SEO_OCD_PLUGIN_DIR' ) ) {
	define( 'SEO_OCD_PLUGIN_DIR', plugin_dir_path( SEO_OCD_PLUGIN_FILE ) );
}
if ( ! defined( 'SEO_OCD_PLUGIN_URL' ) ) {
	define( 'SEO_OCD_PLUGIN_URL', plugins_url( '/', SEO_OCD_PLUGIN_FILE ) );
}

use SEO_OCD\common\autoloader\Autoloader;

// Register autoloader with directories to scan.
require_once __DIR__ . '/common/classes/class-autoloader.php';

Autoloader::register(
	array(
		plugin_dir_path( __FILE__ ) . 'common/classes',
		plugin_dir_path( __FILE__ ) . 'features/admin/classes',
		plugin_dir_path( __FILE__ ) . 'features/admin/classes/ajax',
		plugin_dir_path( __FILE__ ) . 'features/report/classes',
	)
);

function seo_ocd_init_plugin() {
	\SEO_OCD\features\admin\Admin_UI::init();
	//\SEO_OCD\Admin\Admin_Settings::init();

	\SEO_OCD\common\Enqueue::init();
	\SEO_OCD\features\report\Enqueue_Report::init();
	\SEO_OCD\features\report\Rest_Report_Endpoint::register();
}
add_action( 'plugins_loaded', 'seo_ocd_init_plugin' );
