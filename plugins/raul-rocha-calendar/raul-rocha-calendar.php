<?php
/**
 * Plugin Name: Raul Rocha Calendar
 * Plugin URI: https://itdb.com.br/plugins/raul-rocha-calendar.zip
 * Description: Create and display accessible event calendars with venues, organizers, filters, Schema.org data, and iCalendar downloads.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: Raul Rocha
 * Author URI: https://www.linkedin.com/in/raul-ferreira-da-rocha-65a869186/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: raul-rocha-calendar
 * Domain Path: /languages
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RAUL_ROCHA_CALENDAR_VERSION', '1.0.0' );
define( 'RAUL_ROCHA_CALENDAR_FILE', __FILE__ );
define( 'RAUL_ROCHA_CALENDAR_BASENAME', plugin_basename( __FILE__ ) );
define( 'RAUL_ROCHA_CALENDAR_PATH', plugin_dir_path( __FILE__ ) );
define( 'RAUL_ROCHA_CALENDAR_URL', plugin_dir_url( __FILE__ ) );

require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/class-raul-rocha-calendar-activator.php';
require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/class-raul-rocha-calendar-deactivator.php';
require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/class-raul-rocha-calendar-plugin.php';

/**
 * Runs plugin activation tasks.
 */
function raul_rocha_calendar_activate(): void {
	RaulRochaCalendar_Activator::activate();
}

/**
 * Runs plugin deactivation tasks.
 */
function raul_rocha_calendar_deactivate(): void {
	RaulRochaCalendar_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'raul_rocha_calendar_activate' );
register_deactivation_hook( __FILE__, 'raul_rocha_calendar_deactivate' );

/**
 * Returns the main plugin instance.
 */
function raul_rocha_calendar(): RaulRochaCalendar_Plugin {
	return RaulRochaCalendar_Plugin::get_instance();
}

raul_rocha_calendar()->run();
