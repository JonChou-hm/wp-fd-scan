<?php
/**
 * Entry point: plugs the modules in.
 */

namespace KafeStudio\BookingDeposit;

use KafeStudio\BookingDeposit\Admin\Admin;
use KafeStudio\BookingDeposit\Front\Rest;
use KafeStudio\BookingDeposit\Front\Shortcode;
use KafeStudio\BookingDeposit\Install\Schema;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public const TEXT_DOMAIN = 'kafestudio-appointment-booking';

	public static function boot(): void {
		// Translations of the language chosen in the settings (site language by default), before any display.
		Language::boot();

		// Add-ons start here, before the tables are checked: they may declare their own columns.
		do_action( 'ksbd_extensions' );
		Schema::maybeUpgrade();

		Cron::register();
		( new Rest() )->register();
		( new Shortcode() )->register();
		add_action( 'ksbd_booking_confirmed', [ self::class, 'firstBooking' ] );

		if ( is_admin() ) {
			( new Admin() )->register();
			// « Upgrade » page, unless an add-on turns it off.
			if ( apply_filters( 'ksbd_upgrade_page', true ) ) {
				( new \KafeStudio\BookingDeposit\Admin\Upgrade() )->register();
			}
		}

		add_filter( 'plugin_action_links_' . plugin_basename( KSBD_FILE ), [ self::class, 'actionLinks' ] );
	}

	public static function firstBooking(): void {
		if ( ! get_option( 'ksbd_first_booking' ) ) {
			update_option( 'ksbd_first_booking', 1, false );
		}
	}

	public static function actionLinks( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( Admin::url( 'ksbd-settings' ) ) . '">' . esc_html__( 'Settings', 'kafestudio-appointment-booking' ) . '</a>'
		);
		return $links;
	}
}
