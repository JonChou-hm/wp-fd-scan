<?php
/**
 * Plugin Name:       Kafé Appointment Booking
 * Description:       Online appointment booking for practitioners and small teams: services, opening hours and breaks, confirmation e-mails, cancel or reschedule by link. Works without WooCommerce.
 * Version:           1.0.1
 * Author:            Kafé Studio
 * Author URI:        https://kafestudio.fr
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kafestudio-appointment-booking
 * Requires at least: 6.2
 * Requires PHP:      8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'KSBD_VERSION', '1.0.1' );
define( 'KSBD_FILE', __FILE__ );
define( 'KSBD_DIR', plugin_dir_path( __FILE__ ) );
define( 'KSBD_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'KafeStudio\\BookingDeposit\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = KSBD_DIR . 'src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);


register_activation_hook( __FILE__, [ \KafeStudio\BookingDeposit\Install\Schema::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ \KafeStudio\BookingDeposit\Cron::class, 'unschedule' ] );

add_action( 'plugins_loaded', [ \KafeStudio\BookingDeposit\Plugin::class, 'boot' ], 20 );
