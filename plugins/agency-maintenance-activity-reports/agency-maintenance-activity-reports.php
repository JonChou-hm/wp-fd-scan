<?php
/**
 * Plugin Name: Agency Maintenance Activity Reports
 * Description: Free maintenance reporting for WordPress agencies. Track updates, add manual notes, preview reports, and email clients with full branding controls.
 * Version: 1.0.0
 * Author: pinoydev
 * Author URI: https://pinoydev.com/
 * Plugin URI: https://pinoydev.com/
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * Text Domain: agency-maintenance-activity-reports
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMAR_VERSION', '1.0.0' );
define( 'AMAR_SUPPORT_EMAIL', 'support@pinoydev.com' );
define( 'AMAR_PLUGIN_FILE', __FILE__ );
define( 'AMAR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMAR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AMAR_PLUGIN_SLUG', 'agency-maintenance-activity-reports' );

require_once AMAR_PLUGIN_DIR . 'includes/class-amar-install.php';
require_once AMAR_PLUGIN_DIR . 'includes/class-amar-settings.php';
require_once AMAR_PLUGIN_DIR . 'includes/class-amar-tracker.php';
require_once AMAR_PLUGIN_DIR . 'includes/class-amar-report.php';
require_once AMAR_PLUGIN_DIR . 'includes/class-amar-mailer.php';
require_once AMAR_PLUGIN_DIR . 'includes/class-amar-admin.php';

/**
 * Activate plugin.
 */
function amar_activate() {
	AMAR_Install::activate();
}
register_activation_hook( AMAR_PLUGIN_FILE, 'amar_activate' );

/**
 * Bootstrap plugin.
 */
function amar_init() {
	AMAR_Tracker::init();

	if ( is_admin() ) {
		AMAR_Admin::init();
	}
}
add_action( 'plugins_loaded', 'amar_init' );
