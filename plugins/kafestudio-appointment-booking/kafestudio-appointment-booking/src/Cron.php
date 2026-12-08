<?php
/**
 * Task every 15 minutes (action ksbd_cron): sends the e-mail reminders. Other plugins may
 * hook their own work on ksbd_cron.
 */

namespace KafeStudio\BookingDeposit;

use KafeStudio\BookingDeposit\Data\Bookings;
use KafeStudio\BookingDeposit\Data\Time;
use KafeStudio\BookingDeposit\Email\Mailer;

defined( 'ABSPATH' ) || exit;

final class Cron {

	public const HOOK = 'ksbd_cron';

	public static function register(): void {
		add_filter( 'cron_schedules', [ self::class, 'interval' ] ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( self::HOOK, [ self::class, 'run' ] );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	public static function interval( array $s ): array {
		$s['ksbd_15min'] = [
			'interval' => 900,
			'display'  => __( 'Every 15 minutes', 'kafestudio-appointment-booking' ),
		];
		return $s;
	}

	public static function schedule(): void {
		add_filter( 'cron_schedules', [ self::class, 'interval' ] ); // phpcs:ignore WordPress.WP.CronInterval
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'ksbd_15min', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	public static function run(): void {
		self::emailReminders();
	}

	public static function emailReminders(): int {
		$hours = (int) Settings::get( 'reminder_hours' );
		if ( $hours <= 0 ) {
			return 0;
		}
		$n = 0;
		foreach ( Bookings::toRemind( 'reminder_email_at', time() + $hours * 3600 ) as $b ) {
			Bookings::update( (int) $b->id, [ 'reminder_email_at' => Time::toDb( time() ) ] );
			// Booked or moved less than 2 hours ago: the confirmation has just been sent.
			$recent = max( Time::fromDb( $b->created_at ), Time::fromDb( $b->confirmed_at ) ) > time() - 7200;
			if ( $b->email && ! $recent ) {
				Language::outbound( static fn() => Mailer::reminder( $b ) );
				++$n;
			}
		}
		return $n;
	}
}
