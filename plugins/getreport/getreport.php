<?php
/**
 * Plugin Name:       getReport
 * Plugin URI:        https://getreport.app/wordpress
 * Description:       See which AI crawlers visit (verified against their published IPs), which AI assistants send you visitors, and how quotable every post is, plus your getReport scores and safe one-click fixes, each with Undo. Free, no Pro version.
 * Version:           2.2.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            getReport
 * Author URI:        https://getreport.app/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       getreport
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

define( 'GETREPORT_VERSION', '2.2.3' );
define( 'GETREPORT_FILE', __FILE__ );

foreach ( array( 'plugin', 'db', 'registry', 'api', 'fixes', 'bots', 'referrals', 'analyzer', 'audit', 'editor', 'admin', 'admin-pages', 'cron' ) as $getreport_part ) {
	require_once __DIR__ . '/includes/class-getreport-' . $getreport_part . '.php';
}

register_activation_hook( __FILE__, array( 'GetReport_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'GetReport_Cron', 'unschedule' ) );
add_action( 'plugins_loaded', array( 'GetReport_Plugin', 'boot' ) );
