<?php
/**
 * Database tables. Times are stored in UTC (DATETIME), amounts in cents.
 *
 * A first practitioner (staff #1) is created here; others are added in Appointments › Practitioners.
 * Extensions add their own columns through the ksbd_schema_columns filter.
 */

namespace KafeStudio\BookingDeposit\Install;

use KafeStudio\BookingDeposit\Cron;
use KafeStudio\BookingDeposit\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables ($wpdb->prefix . 'ksbd_…', never user input); every value goes through $wpdb->prepare(), insert() or update(). No object cache on purpose: bookings are always read fresh, so two clients never get the same time.

final class Schema {

	public const VERSION = '2';
	private const OPTION = 'ksbd_db_version';

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'ksbd_' . $name;
	}

	public static function activate(): void {
		// The activation request runs after plugins_loaded: load the translation now, so
		// that the sample service and the booking page are created in the plugin language.
		\KafeStudio\BookingDeposit\Language::load( \KafeStudio\BookingDeposit\Language::locale() );
		self::install();
		self::seed();
		Cron::schedule();
		// An add-on that uninstalls the plugin its own way can turn this off.
		if ( apply_filters( 'ksbd_register_uninstall', true ) ) {
			register_uninstall_hook( KSBD_FILE, [ Uninstall::class, 'run' ] );
		}
	}

	/** Version of the tables, with the columns that add-ons declare (ksbd_schema_columns). */
	private static function signature(): string {
		$extra = [];
		foreach ( array_keys( self::tables() ) as $name ) {
			$extra[ $name ] = (array) apply_filters( 'ksbd_schema_columns', [], $name );
		}
		return self::VERSION . '-' . md5( (string) wp_json_encode( $extra ) );
	}

	public static function maybeUpgrade(): void {
		if ( self::signature() !== get_option( self::OPTION ) ) {
			self::install();
			self::seed();
		}
	}

	/** Columns and keys of each table. Add-ons add columns with the ksbd_schema_columns filter. */
	private static function tables(): array {
		return [
			'staff'    => [
				'id bigint(20) unsigned NOT NULL AUTO_INCREMENT',
				'name varchar(190) NOT NULL',
				"email varchar(190) NOT NULL DEFAULT ''",
				"phone varchar(40) NOT NULL DEFAULT ''",
				'active tinyint(1) NOT NULL DEFAULT 1',
				'sort_order int(11) NOT NULL DEFAULT 0',
				'PRIMARY KEY  (id)',
			],
			'services' => [
				'id bigint(20) unsigned NOT NULL AUTO_INCREMENT',
				'name varchar(190) NOT NULL',
				'description text NULL',
				'duration smallint(5) unsigned NOT NULL DEFAULT 60',
				'buffer smallint(5) unsigned NOT NULL DEFAULT 0',
				'price int(10) unsigned NOT NULL DEFAULT 0',
				"staff_ids varchar(255) NOT NULL DEFAULT ''",
				'active tinyint(1) NOT NULL DEFAULT 1',
				'sort_order int(11) NOT NULL DEFAULT 0',
				'PRIMARY KEY  (id)',
			],
			'hours'    => [
				'id bigint(20) unsigned NOT NULL AUTO_INCREMENT',
				'staff_id bigint(20) unsigned NOT NULL DEFAULT 1',
				'weekday tinyint(1) unsigned NOT NULL',
				'start_min smallint(5) unsigned NOT NULL',
				'end_min smallint(5) unsigned NOT NULL',
				'PRIMARY KEY  (id)',
				'KEY staff_day (staff_id,weekday)',
			],
			'closures' => [
				'id bigint(20) unsigned NOT NULL AUTO_INCREMENT',
				'staff_id bigint(20) unsigned NOT NULL DEFAULT 0',
				'start_utc datetime NOT NULL',
				'end_utc datetime NOT NULL',
				"reason varchar(190) NOT NULL DEFAULT ''",
				'PRIMARY KEY  (id)',
				'KEY period (start_utc,end_utc)',
			],
			'bookings' => [
				'id bigint(20) unsigned NOT NULL AUTO_INCREMENT',
				'reference varchar(20) NOT NULL',
				'token varchar(64) NOT NULL',
				'staff_id bigint(20) unsigned NOT NULL DEFAULT 1',
				'service_id bigint(20) unsigned NOT NULL DEFAULT 0',
				'service_name varchar(190) NOT NULL',
				'start_utc datetime NOT NULL',
				'end_utc datetime NOT NULL',
				'block_end_utc datetime NOT NULL',
				"status varchar(20) NOT NULL DEFAULT 'confirmed'",
				'customer_name varchar(190) NOT NULL',
				"email varchar(190) NOT NULL DEFAULT ''",
				"phone varchar(40) NOT NULL DEFAULT ''",
				'customer_note text NULL',
				'internal_note text NULL',
				'price int(10) unsigned NOT NULL DEFAULT 0',
				'policy text NULL',
				"source varchar(20) NOT NULL DEFAULT 'online'",
				'reminder_email_at datetime NULL',
				'created_at datetime NOT NULL',
				'confirmed_at datetime NULL',
				'cancelled_at datetime NULL',
				"cancelled_by varchar(20) NOT NULL DEFAULT ''",
				'PRIMARY KEY  (id)',
				'UNIQUE KEY reference (reference)',
				'UNIQUE KEY token (token)',
				'KEY staff_start (staff_id,start_utc)',
				'KEY status_start (status,start_utc)',
			],
		];
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		foreach ( self::tables() as $name => $lines ) {
			$keys    = array_values( array_filter( $lines, static fn( $l ) => str_contains( $l, 'KEY ' ) ) );
			$columns = array_values( array_diff( $lines, $keys ) );
			$columns = array_merge( $columns, array_map( 'strval', (array) apply_filters( 'ksbd_schema_columns', [], $name ) ) );
			// dbDelta wants one column per line and two spaces after PRIMARY KEY.
			dbDelta( 'CREATE TABLE ' . self::table( $name ) . " (\n  " . implode( ",\n  ", array_merge( $columns, $keys ) ) . "\n) $c;" );
		}
		update_option( self::OPTION, self::signature() );
	}

	/** First practitioner, sample opening hours and a sample service, so that the booking page works at once. */
	private static function seed(): void {
		global $wpdb;
		$staff = self::table( 'staff' );
		if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $staff" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user = wp_get_current_user();
			$wpdb->insert(
				$staff,
				[
					'id'    => 1,
					'name'  => $user && $user->exists() ? $user->display_name : get_bloginfo( 'name' ),
					'email' => (string) get_option( 'admin_email' ),
				]
			);
		}
		$hours = self::table( 'hours' );
		if ( ! get_option( 'ksbd_seeded' ) ) {
			if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $hours" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				foreach ( [ 2, 3, 4, 5 ] as $day ) { // Tuesday to Friday, 9:00–12:30 and 14:00–18:30.
					$wpdb->insert( $hours, [ 'staff_id' => 1, 'weekday' => $day, 'start_min' => 540, 'end_min' => 750 ] );
					$wpdb->insert( $hours, [ 'staff_id' => 1, 'weekday' => $day, 'start_min' => 840, 'end_min' => 1110 ] );
				}
				$wpdb->insert( $hours, [ 'staff_id' => 1, 'weekday' => 6, 'start_min' => 540, 'end_min' => 780 ] );
			}
			$services = self::table( 'services' );
			if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $services" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->insert(
					$services,
					[
						'name'        => __( 'First appointment', 'kafestudio-appointment-booking' ),
						'description' => __( 'Example service: change its name, duration and price in Appointments › Services.', 'kafestudio-appointment-booking' ),
						'duration'    => 60,
						'buffer'      => 15,
						'price'       => 6000,
					]
				);
			}
			Settings::ensureBookingPage();
			update_option( 'ksbd_seeded', 1, false );
		}
	}
}
