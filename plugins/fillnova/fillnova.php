<?php
/**
 * Plugin Name:       Fillnova – AI Form Builder: Contact, Booking & Appointment Forms, Multi-Step, Surveys & Lead Capture
 * Plugin URI:        https://fillnova.com/
 * Description:       Describe your form and AI builds it, no API key needed. Contact, booking and appointment forms, drag & drop builder, multi-step and conversational forms, conditional logic, file uploads, ready-made templates, entries, email notifications and spam protection.
 * Version:           1.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Fillnova
 * Author URI:        https://profiles.wordpress.org/wplordev/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fillnova
 * Domain Path:       /languages
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

define( 'FILLNOVA_VERSION', '1.2.2' );
define( 'FILLNOVA_DB_VERSION', '1.0.0' );
define( 'FILLNOVA_FILE', __FILE__ );
define( 'FILLNOVA_PATH', plugin_dir_path( __FILE__ ) );
define( 'FILLNOVA_URL', plugin_dir_url( __FILE__ ) );
define( 'FILLNOVA_BASENAME', plugin_basename( __FILE__ ) );

require_once FILLNOVA_PATH . 'includes/functions.php';
require_once FILLNOVA_PATH . 'includes/class-install.php';
require_once FILLNOVA_PATH . 'includes/class-forms.php';
require_once FILLNOVA_PATH . 'includes/class-fields.php';
require_once FILLNOVA_PATH . 'includes/class-logic.php';
require_once FILLNOVA_PATH . 'includes/class-entries.php';
require_once FILLNOVA_PATH . 'includes/class-renderer.php';
require_once FILLNOVA_PATH . 'includes/class-captcha.php';
require_once FILLNOVA_PATH . 'includes/class-submission.php';
require_once FILLNOVA_PATH . 'includes/class-notifications.php';
require_once FILLNOVA_PATH . 'includes/class-templates.php';
require_once FILLNOVA_PATH . 'includes/class-templates-library.php';
require_once FILLNOVA_PATH . 'includes/class-ai.php';
require_once FILLNOVA_PATH . 'includes/class-ai-cloud.php';
require_once FILLNOVA_PATH . 'includes/class-rest.php';
require_once FILLNOVA_PATH . 'includes/class-share.php';
require_once FILLNOVA_PATH . 'includes/class-block.php';
require_once FILLNOVA_PATH . 'includes/class-mcp.php';
require_once FILLNOVA_PATH . 'includes/class-login.php';
require_once FILLNOVA_PATH . 'includes/class-plugin.php';

if ( is_admin() ) {
	require_once FILLNOVA_PATH . 'includes/admin/class-admin.php';
	require_once FILLNOVA_PATH . 'includes/admin/class-entries-table.php';
	require_once FILLNOVA_PATH . 'includes/admin/class-settings.php';
}

register_activation_hook( __FILE__, array( 'Fillnova_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Fillnova_Install', 'deactivate' ) );

/**
 * Main instance accessor.
 *
 * @return Fillnova_Plugin
 */
function fillnova() {
	return Fillnova_Plugin::instance();
}

add_action( 'plugins_loaded', 'fillnova', 5 );
