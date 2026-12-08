<?php
/**
 * Plugin Name:       SP Lead Insights for Contact Form 7
 * Description:       Analytics and spam filtering for Contact Form 7. See which forms convert and why leads fail.
 * Version:           1.2.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  contact-form-7
 * Author:            Salman Patnee
 * Author URI:        https://www.linkedin.com/in/salman-a-ghani/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sp-lead-insights-for-contact-form-7
 * Domain Path:       /languages
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LI_CF7_VERSION', '1.2.0' );
define( 'LI_CF7_DB_VERSION', 2 );
define( 'LI_CF7_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LI_CF7_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

if ( ! defined( 'SP_LEAD_INSIGHTS_MAILCHIMP_URL' ) ) {
	define( 'SP_LEAD_INSIGHTS_MAILCHIMP_URL', '' );
}

require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-db.php';
require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-helpers.php';
require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-spam.php';
require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-tracker.php';
require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-admin.php';
require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7-onboarding.php';
require_once LI_CF7_PLUGIN_DIR . 'includes/class-li-cf7.php';

register_activation_hook( __FILE__, array( 'Li_CF7_DB', 'install' ) );
register_activation_hook( __FILE__, array( 'Li_CF7_Onboarding', 'on_activate' ) );
register_deactivation_hook( __FILE__, array( 'Li_CF7', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Li_CF7', 'get_instance' ) );
// Onboarding runs independently of CF7 — handles redirect, REST, and tour even if CF7 is absent.
add_action( 'plugins_loaded', function() {
	new Li_CF7_Onboarding();
} );
