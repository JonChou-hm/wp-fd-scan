<?php
/**
 * Plugin Name:       Qalyze Website Scanner
 * Plugin URI:        https://qalyze.de/#integrations
 * Description:       Automated monthly website quality scans (performance, security, SEO, accessibility, legal compliance) with a WordPress dashboard widget. Upgrade to Qalyze Monitoring or Agency for weekly scans and the full unlocked report.
 * Version:           1.5.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Qalyze
 * Author URI:        https://qalyze.de
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       qalyze-website-scanner
 * Domain Path:       /languages
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'QALYZE_SCANNER_VERSION', '1.5.2' );
define( 'QALYZE_SCANNER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'QALYZE_SCANNER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'QALYZE_SCANNER_API_BASE', 'https://qalyze.de/api/wp' );

require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-api.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-cron.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-branding.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-render.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-score-history.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-notices.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-digest.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-badge.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-site-health.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-admin.php';
require_once QALYZE_SCANNER_PLUGIN_DIR . 'includes/class-qalyze-widget.php';

register_activation_hook( __FILE__, array( 'Qalyze_Cron', 'activate' ) );
register_activation_hook( __FILE__, array( 'Qalyze_Admin', 'queue_activation_redirect' ) );
register_deactivation_hook( __FILE__, array( 'Qalyze_Cron', 'deactivate' ) );

add_action( 'plugins_loaded', 'qalyze_scanner_init' );

/**
 * Bootstraps the plugin once all other plugins have loaded.
 *
 * @return void
 */
function qalyze_scanner_init() {
	// No load_plugin_textdomain() call: WordPress.org has auto-loaded hosted-plugin
	// translations since WP 4.6, and this plugin's minimum supported version (5.8)
	// is well past that, so the manual call is unnecessary.
	Qalyze_Cron::init();
	Qalyze_Admin::init();
	Qalyze_Widget::init();
	Qalyze_Notices::init();
	Qalyze_Badge::init();
	Qalyze_Site_Health::init();
}
