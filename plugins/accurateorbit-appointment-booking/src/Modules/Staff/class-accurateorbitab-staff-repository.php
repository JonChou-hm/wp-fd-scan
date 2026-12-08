<?php
/**
 * Staff eligibility and "Any available" assignment for the Staff addon.
 *
 * A staff member can take a new booking for a service only when they are active and
 * assigned to that service. "Any available" picks staff in round-robin order: the
 * candidate list starts after the member who received that service's previous
 * automatic booking, and the first candidate who is free at the requested time wins.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Assignment must read the live staff pool inside the booking lock.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Staff_Repository {

	/**
	 * Active staff assigned to a service, in the configured drag order.
	 *
	 * @param int $accurateorbitab_service_id Service ID.
	 * @return int[] Staff IDs.
	 */
	public static function accurateorbitab_pool( int $accurateorbitab_service_id ): array {
		global $wpdb;
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT st.accurateorbitab_id FROM %i st INNER JOIN %i r ON r.accurateorbitab_staff_id = st.accurateorbitab_id WHERE r.accurateorbitab_service_id = %d AND st.accurateorbitab_status = %s', accurateorbitab_Database::accurateorbitab_table( 'staff' ), accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), $accurateorbitab_service_id, 'active' ), ARRAY_A );
		return array_map( 'intval', array_column( accurateorbitab_Database::accurateorbitab_sort_staff( is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array() ), 'accurateorbitab_id' ) );
	}

	/**
	 * Every staff member assigned to a service, whatever their status.
	 *
	 * @param int $accurateorbitab_service_id Service ID.
	 * @return int[] Staff IDs.
	 */
	public static function accurateorbitab_assigned( int $accurateorbitab_service_id ): array {
		global $wpdb;
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_staff_id FROM %i WHERE accurateorbitab_service_id = %d', accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), $accurateorbitab_service_id ) ) );
	}

	/**
	 * Replace a service's staff assignments. Existing bookings keep their staff.
	 *
	 * @param int   $accurateorbitab_service_id Service ID.
	 * @param int[] $accurateorbitab_staff_ids  Staff IDs to assign.
	 * @return true|WP_Error True when saved.
	 */
	public static function accurateorbitab_assign( int $accurateorbitab_service_id, array $accurateorbitab_staff_ids ) {
		global $wpdb;
		$accurateorbitab_ids = array_values( array_unique( array_map( 'intval', $accurateorbitab_staff_ids ) ) );
		if ( count( $accurateorbitab_ids ) > 500 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose fewer staff members.', 'accurateorbit-appointment-booking' ) );
		}
		if ( array() !== $accurateorbitab_ids ) {
			$accurateorbitab_known = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i', accurateorbitab_Database::accurateorbitab_table( 'staff' ) ) ) );
			if ( array() !== array_diff( $accurateorbitab_ids, $accurateorbitab_known ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Choose existing staff members.', 'accurateorbit-appointment-booking' ) );
			}
		}
		$accurateorbitab_table = accurateorbitab_Database::accurateorbitab_table( 'service_staff' );
		$wpdb->query( 'START TRANSACTION' );
		if ( false === $wpdb->delete( $accurateorbitab_table, array( 'accurateorbitab_service_id' => $accurateorbitab_service_id ), array( '%d' ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Service_Repository::accurateorbitab_db_error();
		}
		foreach ( $accurateorbitab_ids as $accurateorbitab_staff_id ) {
			if ( false === $wpdb->insert(
				$accurateorbitab_table,
				array(
					'accurateorbitab_service_id' => $accurateorbitab_service_id,
					'accurateorbitab_staff_id'   => $accurateorbitab_staff_id,
				),
				array( '%d', '%d' )
			) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Service_Repository::accurateorbitab_db_error();
			}
		}
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Names of the staff assigned to each service, in the configured staff order.
	 *
	 * @return array Service ID => staff names.
	 */
	public static function accurateorbitab_names_by_service(): array {
		global $wpdb;
		$accurateorbitab_rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT st.accurateorbitab_id, st.accurateorbitab_name, r.accurateorbitab_service_id FROM %i r INNER JOIN %i st ON st.accurateorbitab_id = r.accurateorbitab_staff_id LIMIT 5000', accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), accurateorbitab_Database::accurateorbitab_table( 'staff' ) ), ARRAY_A );
		$accurateorbitab_names = array();
		foreach ( accurateorbitab_Database::accurateorbitab_sort_staff( is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array() ) as $accurateorbitab_row ) {
			$accurateorbitab_names[ (int) $accurateorbitab_row['accurateorbitab_service_id'] ][] = $accurateorbitab_row['accurateorbitab_name'];
		}
		return $accurateorbitab_names;
	}

	/**
	 * Whether a staff member can take new bookings for a service.
	 *
	 * @param int $accurateorbitab_staff_id   Staff ID.
	 * @param int $accurateorbitab_service_id Service ID.
	 * @return bool Eligibility.
	 */
	public static function accurateorbitab_eligible( int $accurateorbitab_staff_id, int $accurateorbitab_service_id ): bool {
		return $accurateorbitab_staff_id > 0 && in_array( $accurateorbitab_staff_id, self::accurateorbitab_pool( $accurateorbitab_service_id ), true );
	}

	/**
	 * Whether at least one active service has an eligible staff member.
	 *
	 * @return bool Readiness.
	 */
	public static function accurateorbitab_ready(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT s.accurateorbitab_id FROM %i s INNER JOIN %i r ON r.accurateorbitab_service_id = s.accurateorbitab_id INNER JOIN %i st ON st.accurateorbitab_id = r.accurateorbitab_staff_id WHERE s.accurateorbitab_status = %s AND st.accurateorbitab_status = %s LIMIT 1', accurateorbitab_Database::accurateorbitab_table( 'services' ), accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), accurateorbitab_Database::accurateorbitab_table( 'staff' ), 'active', 'active' ) );
	}

	/**
	 * Active services that customers cannot book because no active staff member is assigned to them.
	 *
	 * @return array[] Up to 50 services, each with accurateorbitab_id and accurateorbitab_name.
	 */
	public static function accurateorbitab_unstaffed_services(): array {
		global $wpdb;
		$accurateorbitab_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT s.accurateorbitab_id, s.accurateorbitab_name FROM %i s WHERE s.accurateorbitab_status = %s AND NOT EXISTS ( SELECT 1 FROM %i r INNER JOIN %i st ON st.accurateorbitab_id = r.accurateorbitab_staff_id WHERE r.accurateorbitab_service_id = s.accurateorbitab_id AND st.accurateorbitab_status = %s ) ORDER BY s.accurateorbitab_name ASC LIMIT 50', accurateorbitab_Database::accurateorbitab_table( 'services' ), 'active', accurateorbitab_Database::accurateorbitab_table( 'service_staff' ), accurateorbitab_Database::accurateorbitab_table( 'staff' ), 'active' ), ARRAY_A );
		return array_map(
			static function ( $accurateorbitab_row ) {
				return array(
					'accurateorbitab_id'   => (int) $accurateorbitab_row['accurateorbitab_id'],
					'accurateorbitab_name' => (string) $accurateorbitab_row['accurateorbitab_name'],
				);
			},
			is_array( $accurateorbitab_rows ) ? $accurateorbitab_rows : array()
		);
	}

	/**
	 * Count upcoming bookings that were made without a staff member.
	 *
	 * @return int Booking count.
	 */
	public static function accurateorbitab_unassigned_upcoming(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE accurateorbitab_staff_id = 0 AND accurateorbitab_status NOT IN (%s, %s) AND accurateorbitab_end_utc > %s', accurateorbitab_Database::accurateorbitab_table( 'appointments' ), 'cancelled', 'draft', gmdate( 'Y-m-d H:i:s' ) ) );
	}

	/**
	 * Order a service's pool for the next automatic assignment.
	 *
	 * @param int   $accurateorbitab_service_id Service ID.
	 * @param int[] $accurateorbitab_pool       Eligible staff IDs in pool order.
	 * @return int[] Candidates, starting after the previously assigned member.
	 */
	public static function accurateorbitab_rotation( int $accurateorbitab_service_id, array $accurateorbitab_pool ): array {
		$accurateorbitab_last     = (int) ( self::accurateorbitab_rotation_store()[ $accurateorbitab_service_id ] ?? 0 );
		$accurateorbitab_position = array_search( $accurateorbitab_last, $accurateorbitab_pool, true );
		if ( false === $accurateorbitab_position ) {
			return $accurateorbitab_pool;
		}
		return array_merge( array_slice( $accurateorbitab_pool, $accurateorbitab_position + 1 ), array_slice( $accurateorbitab_pool, 0, $accurateorbitab_position + 1 ) );
	}

	/**
	 * Record who received a service's latest automatic assignment.
	 *
	 * @param int $accurateorbitab_service_id Service ID.
	 * @param int $accurateorbitab_staff_id   Assigned staff ID.
	 * @return void
	 */
	public static function accurateorbitab_remember( int $accurateorbitab_service_id, int $accurateorbitab_staff_id ): void {
		$accurateorbitab_store                                = self::accurateorbitab_rotation_store();
		$accurateorbitab_store[ $accurateorbitab_service_id ] = $accurateorbitab_staff_id;
		update_option( 'ACCURATEORBITAB_staff_rotation', $accurateorbitab_store, false );
	}

	/**
	 * Read the round-robin pointers.
	 *
	 * @return array Service ID => last automatically assigned staff ID.
	 */
	private static function accurateorbitab_rotation_store(): array {
		$accurateorbitab_store = get_option( 'ACCURATEORBITAB_staff_rotation', array() );
		return is_array( $accurateorbitab_store ) ? array_map( 'intval', $accurateorbitab_store ) : array();
	}
}
