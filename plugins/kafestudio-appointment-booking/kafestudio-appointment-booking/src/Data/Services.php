<?php
/**
 * Services (« prestations »): name, duration, buffer time after it, price.
 */

namespace KafeStudio\BookingDeposit\Data;

use KafeStudio\BookingDeposit\Domain\Money;
use KafeStudio\BookingDeposit\Install\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables ($wpdb->prefix . 'ksbd_…', never user input); every value goes through $wpdb->prepare(), insert() or update(). No object cache on purpose: bookings are always read fresh, so two clients never get the same time.

final class Services {

	/** @return array<int,object> */
	public static function all( bool $onlineOnly = false ): array {
		global $wpdb;
		$t     = Schema::table( 'services' );
		$where = $onlineOnly ? 'WHERE active = 1' : '';
		return $wpdb->get_results( "SELECT * FROM $t $where ORDER BY sort_order, id" ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$t = Schema::table( 'services' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Validates and saves a service. Returns the id, or an error message.
	 *
	 * @return int|string
	 */
	public static function save( array $data, int $id = 0 ) {
		$name     = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$duration = (int) ( $data['duration'] ?? 0 );
		$buffer   = (int) ( $data['buffer'] ?? 0 );
		$price    = Money::parse( (string) ( $data['price'] ?? '0' ) );
		if ( '' === $name ) {
			return __( 'Give the service a name.', 'kafestudio-appointment-booking' );
		}
		if ( $duration < 5 || $duration > 720 ) {
			return __( 'The duration must be between 5 minutes and 12 hours.', 'kafestudio-appointment-booking' );
		}
		if ( null === $price ) {
			return __( 'The price is not a valid amount (example: 45 or 45.50).', 'kafestudio-appointment-booking' );
		}
		$staff = array_filter( array_map( 'absint', (array) ( $data['staff_ids'] ?? [] ) ) );
		$row   = [
			'name'          => $name,
			'description'   => sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ),
			'duration'      => $duration,
			'buffer'        => max( 0, min( 240, $buffer ) ),
			'price'         => $price,
			'staff_ids'     => implode( ',', $staff ),
			'active'        => empty( $data['active'] ) ? 0 : 1,
			'sort_order'    => (int) ( $data['sort_order'] ?? 0 ),
		];
		// Extensions add their own fields (ksbd_service_row), or refuse with a message.
		$row = apply_filters( 'ksbd_service_row', $row, $data );
		if ( is_string( $row ) ) {
			return $row;
		}
		global $wpdb;
		$t = Schema::table( 'services' );
		if ( $id ) {
			$wpdb->update( $t, $row, [ 'id' => $id ] );
			return $id;
		}
		$wpdb->insert( $t, $row );
		return (int) $wpdb->insert_id;
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'services' ), [ 'id' => $id ] );
	}

	/** Practitioners who perform this service (all active ones when none is chosen). */
	public static function staffIds( object $service ): array {
		$active = array_map( static fn( $s ) => (int) $s->id, Staff::active() );
		$chosen = array_filter( array_map( 'intval', explode( ',', (string) $service->staff_ids ) ) );
		if ( ! $chosen || ! Staff::multiple() ) {
			return $active;
		}
		return array_values( array_intersect( $active, $chosen ) );
	}
}
