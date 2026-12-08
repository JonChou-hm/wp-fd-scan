<?php
/**
 * Plugin Name:       GruVer Calendar
 * Description:       Shows your GruVer organisation calendar on your website – as an event list or a month view, in posts, pages, sidebars and footers.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            GruVer
 * Author URI:        https://www.gruver.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gruver-calendar
 *
 * @package GruVer\Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GRUVER_CALENDAR_VERSION = '1.0.0';
const GRUVER_CALENDAR_FILE    = __FILE__;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'GruVer\\Calendar\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( GruVer\Calendar\Cron::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( GruVer\Calendar\Cron::class, 'deactivate' ) );

GruVer\Calendar\Plugin::boot();
