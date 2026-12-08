<?php
/**
 * General settings (option ksbd_settings), with defaults and bounds.
 */

namespace KafeStudio\BookingDeposit;

use KafeStudio\BookingDeposit\Domain\Policy;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'ksbd_settings';
	public const STEPS  = [ 5, 10, 15, 20, 30, 45, 60 ];

	private static ?array $cache = null;

	public static function defaults(): array {
		return [
			'business_name'    => (string) get_bloginfo( 'name' ),
			'notify_email'     => (string) get_option( 'admin_email' ),
			'address'          => '',
			'booking_page_id'  => 0,
			'step'             => 15,
			'min_notice_hours' => 12,
			'horizon_days'     => 60,
			'cancel_hours'     => 24,
			'allow_reschedule' => 1,
			'reminder_hours'   => 24,
			'require_phone'    => 1,
			'terms'            => '',
			'accent'           => '#2f6f62',
			'delete_data'      => 0,
			'language'         => 'site',
		];
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, [] );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : [] );
		}
		return self::$cache;
	}

	/** @return mixed */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	public static function update( array $values ): void {
		$clean = self::sanitize( array_merge( self::all(), $values ) );
		update_option( self::OPTION, $clean );
		self::$cache = null;
	}

	public static function sanitize( array $v ): array {
		$d     = self::defaults();
		$bound = static fn( $x, int $min, int $max, int $def ): int => is_numeric( $x ) ? max( $min, min( $max, (int) $x ) ) : $def;
		$color = sanitize_hex_color( (string) ( $v['accent'] ?? '' ) );
		return [
			'business_name'    => sanitize_text_field( (string) ( $v['business_name'] ?? '' ) ) ?: $d['business_name'],
			'notify_email'     => sanitize_email( (string) ( $v['notify_email'] ?? '' ) ) ?: $d['notify_email'],
			'address'          => sanitize_textarea_field( (string) ( $v['address'] ?? '' ) ),
			'booking_page_id'  => absint( $v['booking_page_id'] ?? 0 ),
			'step'             => in_array( (int) ( $v['step'] ?? 0 ), self::STEPS, true ) ? (int) $v['step'] : 15,
			'min_notice_hours' => $bound( $v['min_notice_hours'] ?? null, 0, 336, 12 ),
			'horizon_days'     => $bound( $v['horizon_days'] ?? null, 1, 365, 60 ),
			'cancel_hours'     => $bound( $v['cancel_hours'] ?? null, 0, 336, 24 ),
			'allow_reschedule' => empty( $v['allow_reschedule'] ) ? 0 : 1,
			'reminder_hours'   => $bound( $v['reminder_hours'] ?? null, 0, 168, 24 ),
			'require_phone'    => empty( $v['require_phone'] ) ? 0 : 1,
			'terms'            => sanitize_textarea_field( (string) ( $v['terms'] ?? '' ) ),
			'accent'           => $color ?: $d['accent'],
			'delete_data'      => empty( $v['delete_data'] ) ? 0 : 1,
			'language'         => Language::isChoice( (string) ( $v['language'] ?? '' ) ) ? (string) $v['language'] : 'site',
		];
	}

	public static function policy(): Policy {
		return new Policy( (int) self::get( 'cancel_hours' ), (bool) self::get( 'allow_reschedule' ) );
	}

	/** Page that shows the booking form (and the « manage my appointment » screen). */
	public static function bookingUrl( array $args = [] ): string {
		$id  = (int) self::get( 'booking_page_id' );
		$url = $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/' );
		return add_query_arg( $args, (string) $url );
	}

	/** Creates the « Book an appointment » page with the shortcode, unless one already exists. */
	public static function ensureBookingPage(): void {
		$id = (int) self::get( 'booking_page_id' );
		if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
			return;
		}
		global $wpdb;
		// Once, at activation: finds an existing page that already holds the booking form. Fixed query, no input.
		$found = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND (post_content LIKE '%[ksbd_booking%' OR post_content LIKE '%wp:kafestudio/booking%') LIMIT 1"
		);
		if ( ! $found ) {
			$found = (int) wp_insert_post(
				[
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Book an appointment', 'kafestudio-appointment-booking' ),
					'post_content' => '<!-- wp:shortcode -->[ksbd_booking]<!-- /wp:shortcode -->',
				]
			);
		}
		if ( $found ) {
			self::update( [ 'booking_page_id' => $found ] );
		}
	}

	public static function flush(): void {
		self::$cache = null;
	}
}
