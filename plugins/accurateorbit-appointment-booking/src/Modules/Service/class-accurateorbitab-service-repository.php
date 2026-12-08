<?php
/**
 * Persistence and relation invariants for services and categories.
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedicated tables need fresh administrative reads and transactional writes; no persistent query cache is used.

/**
 * Plugin-owned component with the mandatory lowercase project prefix.
 */
final class accurateorbitab_Service_Repository {
	/**
	 * Most days one booking of a day service can last.
	 */
	const ACCURATEORBITAB_MAX_DAYS = 30;

	/**
	 * Whether a service is a day service: booked by whole days instead of a start time.
	 *
	 * @param array $accurateorbitab_service Service row.
	 * @return bool
	 */
	public static function accurateorbitab_is_day_service( array $accurateorbitab_service ): bool {
		return 'd' === (string) ( $accurateorbitab_service['accurateorbitab_duration_unit'] ?? '' );
	}

	/**
	 * How many days one booking of a day service covers (0 for a timed service).
	 *
	 * @param array $accurateorbitab_service Service row.
	 * @return int
	 */
	public static function accurateorbitab_service_days( array $accurateorbitab_service ): int {
		if ( ! self::accurateorbitab_is_day_service( $accurateorbitab_service ) ) {
			return 0;
		}
		return max( 1, min( self::ACCURATEORBITAB_MAX_DAYS, (int) ( $accurateorbitab_service['accurateorbitab_duration_value'] ?? 1 ) ) );
	}

	/**
	 * The service length in minutes, before buffers (whole days for a day service).
	 *
	 * @param array $accurateorbitab_service Service row.
	 * @return int
	 */
	public static function accurateorbitab_service_minutes( array $accurateorbitab_service ): int {
		$accurateorbitab_value = (int) ( $accurateorbitab_service['accurateorbitab_duration_value'] ?? 0 );
		switch ( (string) ( $accurateorbitab_service['accurateorbitab_duration_unit'] ?? 'm' ) ) {
			case 'd':
				return self::accurateorbitab_service_days( $accurateorbitab_service ) * DAY_IN_SECONDS / MINUTE_IN_SECONDS;
			case 'h':
				return $accurateorbitab_value * 60;
			default:
				return $accurateorbitab_value;
		}
	}

	/**
	 * Find the stable Uncategorized category identifier.
	 *
	 * @return int Operation result.
	 */
	public static function accurateorbitab_default_category(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_slug = %s', accurateorbitab_Database::accurateorbitab_table( 'categories' ), 'uncategorized' ) );
	}

	/**
	 * Return a generic database failure without exposing SQL.
	 *
	 * @return WP_Error Operation result.
	 */
	public static function accurateorbitab_db_error(): WP_Error {
		return new WP_Error( 'accurateorbitab_database_error', __( 'The change could not be saved. Please try again.', 'accurateorbit-appointment-booking' ), array( 'status' => 500 ) );
	}

	/**
	 * Read a service and normalize database field types.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_service( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'services' ), $accurateorbitab_id ), ARRAY_A );
		return $accurateorbitab_row ? self::accurateorbitab_present( $accurateorbitab_row ) : new WP_Error( 'accurateorbitab_not_found', __( 'Service not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
	}

	/**
	 * Normalize service types and append derived presentation fields.
	 *
	 * @param array $accurateorbitab_row  row value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_present( array $accurateorbitab_row ): array {
		foreach ( array( 'accurateorbitab_id', 'accurateorbitab_category_id', 'accurateorbitab_image_id', 'accurateorbitab_duration_value', 'accurateorbitab_buffer_before', 'accurateorbitab_buffer_after', 'accurateorbitab_slot_step', 'accurateorbitab_sort_order' ) as $accurateorbitab_key ) {
			$accurateorbitab_row[ $accurateorbitab_key ] = (int) $accurateorbitab_row[ $accurateorbitab_key ];
		}
		foreach ( accurateorbitab_Validation::accurateorbitab_restriction_defaults( true ) as $accurateorbitab_key => $accurateorbitab_default ) {
			$accurateorbitab_row[ $accurateorbitab_key ] = is_int( $accurateorbitab_default ) ? (int) ( $accurateorbitab_row[ $accurateorbitab_key ] ?? $accurateorbitab_default ) : ( $accurateorbitab_row[ $accurateorbitab_key ] ?? $accurateorbitab_default );
		}
		$accurateorbitab_row['accurateorbitab_buffer_booked_only'] = (bool) $accurateorbitab_row['accurateorbitab_buffer_booked_only'];
		$accurateorbitab_row['accurateorbitab_skip_days_off']      = self::accurateorbitab_is_day_service( $accurateorbitab_row ) && ! empty( $accurateorbitab_row['accurateorbitab_skip_days_off'] );
		$accurateorbitab_image_url                                 = $accurateorbitab_row['accurateorbitab_image_id'] ? wp_get_attachment_image_url( $accurateorbitab_row['accurateorbitab_image_id'], 'thumbnail' ) : false;
		$accurateorbitab_row['accurateorbitab_image_url']          = $accurateorbitab_image_url ? $accurateorbitab_image_url : '';
		$accurateorbitab_row['accurateorbitab_duration_minutes']   = self::accurateorbitab_service_minutes( $accurateorbitab_row );
		$accurateorbitab_row['accurateorbitab_day_service']        = self::accurateorbitab_is_day_service( $accurateorbitab_row );
		$accurateorbitab_row['accurateorbitab_staff_id']           = 1;
		return $accurateorbitab_row;
	}

	/**
	 * List services using bounded pagination and prepared search filters.
	 *
	 * @param array $accurateorbitab_filters  filters value.
	 * @return array Operation result.
	 */
	public static function accurateorbitab_list( array $accurateorbitab_filters ): array {
		global $wpdb;
		$accurateorbitab_status   = $accurateorbitab_filters['accurateorbitab_status'] ?? 'all';
		$accurateorbitab_category = (int) ( $accurateorbitab_filters['accurateorbitab_category_id'] ?? 0 );
		$accurateorbitab_search   = '%' . $wpdb->esc_like( $accurateorbitab_filters['accurateorbitab_search'] ?? '' ) . '%';
		$accurateorbitab_page     = max( 1, (int) ( $accurateorbitab_filters['accurateorbitab_page'] ?? 1 ) );
		$accurateorbitab_size     = min( 100, max( 1, (int) ( $accurateorbitab_filters['accurateorbitab_per_page'] ?? 20 ) ) );
		$accurateorbitab_where    = $wpdb->prepare( "WHERE accurateorbitab_name LIKE %s AND (%d = 0 OR accurateorbitab_category_id = %d) AND ((%s = 'all' AND accurateorbitab_status != 'archived') OR accurateorbitab_status = %s)", $accurateorbitab_search, $accurateorbitab_category, $accurateorbitab_category, $accurateorbitab_status, $accurateorbitab_status );
		// The WHERE fragment above contains only a fixed template and prepared values.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$accurateorbitab_total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i $accurateorbitab_where", accurateorbitab_Database::accurateorbitab_table( 'services' ) ) );
		$accurateorbitab_rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i $accurateorbitab_where ORDER BY accurateorbitab_sort_order ASC, accurateorbitab_id DESC LIMIT %d OFFSET %d", accurateorbitab_Database::accurateorbitab_table( 'services' ), $accurateorbitab_size, ( $accurateorbitab_page - 1 ) * $accurateorbitab_size ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$accurateorbitab_items = array_map( array( __CLASS__, 'accurateorbitab_present' ), $accurateorbitab_rows );
		if ( accurateorbitab_Addons::accurateorbitab_staff_enabled() ) {
			$accurateorbitab_names = accurateorbitab_Staff_Repository::accurateorbitab_names_by_service();
			foreach ( $accurateorbitab_items as &$accurateorbitab_item ) {
				$accurateorbitab_item['accurateorbitab_staff_names'] = $accurateorbitab_names[ (int) $accurateorbitab_item['accurateorbitab_id'] ] ?? array();
			}
			unset( $accurateorbitab_item );
		}
		return array(
			'accurateorbitab_items' => $accurateorbitab_items,
			'accurateorbitab_total' => $accurateorbitab_total,
		);
	}

	/**
	 * Validate and persist a service atomically. Staff assignments are saved separately.
	 *
	 * @param array $accurateorbitab_data        Service fields.
	 * @param int   $accurateorbitab_id          Service ID, or 0 for a new service.
	 * @param bool  $accurateorbitab_transaction Whether to open and commit its own database transaction.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_save( array $accurateorbitab_data, int $accurateorbitab_id = 0, bool $accurateorbitab_transaction = true ) {
		global $wpdb;
		$accurateorbitab_existing = $accurateorbitab_id ? self::accurateorbitab_service( $accurateorbitab_id ) : array();
		if ( is_wp_error( $accurateorbitab_existing ) ) {
			return $accurateorbitab_existing;
		}
		$accurateorbitab_clean = accurateorbitab_Validation::accurateorbitab_service( $accurateorbitab_data, $accurateorbitab_existing );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		if ( $accurateorbitab_transaction ) {
			$wpdb->query( 'START TRANSACTION' );
		}
		// Settings saves lock the same row, so the first service and a currency change cannot interleave.
		$wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s FOR UPDATE', $wpdb->options, 'ACCURATEORBITAB_settings' ) );
		// Category delete takes the same row lock, preventing orphaned assignments.
		$accurateorbitab_category = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'categories' ), $accurateorbitab_clean['accurateorbitab_category_id'] ) );
		if ( ! $accurateorbitab_category ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Select an existing category.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_clean['accurateorbitab_updated_at'] = current_time( 'mysql', true );
		// wpdb defaults custom fields to string placeholders; persist false explicitly as integer zero.
		$accurateorbitab_clean['accurateorbitab_buffer_booked_only'] = (int) $accurateorbitab_clean['accurateorbitab_buffer_booked_only'];
		$accurateorbitab_clean['accurateorbitab_skip_days_off']      = (int) $accurateorbitab_clean['accurateorbitab_skip_days_off'];
		if ( ! $accurateorbitab_id && ! array_key_exists( 'accurateorbitab_sort_order', $accurateorbitab_data ) ) {
			$accurateorbitab_latest                              = $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_sort_order FROM %i ORDER BY accurateorbitab_sort_order DESC, accurateorbitab_id DESC LIMIT 1 FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'services' ) ) );
			$accurateorbitab_clean['accurateorbitab_sort_order'] = min( 100000, null === $accurateorbitab_latest ? 0 : ( (int) $accurateorbitab_latest + 1 ) );
		}
		if ( $accurateorbitab_id ) {
			$accurateorbitab_result = $wpdb->update( accurateorbitab_Database::accurateorbitab_table( 'services' ), $accurateorbitab_clean, array( 'accurateorbitab_id' => $accurateorbitab_id ) );
		} else {
			$accurateorbitab_clean['accurateorbitab_created_at'] = $accurateorbitab_clean['accurateorbitab_updated_at'];
			$accurateorbitab_result                              = $wpdb->insert( accurateorbitab_Database::accurateorbitab_table( 'services' ), $accurateorbitab_clean );
			$accurateorbitab_id                                  = (int) $wpdb->insert_id;
		}
		// Staff assignments are managed by the Staff addon, never implied by saving a service.
		if ( false === $accurateorbitab_result ) {
			$wpdb->query( 'ROLLBACK' );
			return self::accurateorbitab_db_error();
		}
		if ( $accurateorbitab_transaction && false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::accurateorbitab_db_error();
		}
		return self::accurateorbitab_service( $accurateorbitab_id );
	}

	/**
	 * Create an inactive copy while sharing the existing media attachment.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_duplicate( int $accurateorbitab_id ) {
		$accurateorbitab_original = self::accurateorbitab_service( $accurateorbitab_id );
		if ( is_wp_error( $accurateorbitab_original ) ) {
			return $accurateorbitab_original;
		}
		$accurateorbitab_copy = array_intersect_key( $accurateorbitab_original, accurateorbitab_Validation::accurateorbitab_service_schema() );
		/* translators: %s: service name. */
		$accurateorbitab_copy['accurateorbitab_name']   = wp_html_excerpt( sprintf( __( 'Copy of %s', 'accurateorbit-appointment-booking' ), $accurateorbitab_copy['accurateorbitab_name'] ), 160, '' );
		$accurateorbitab_copy['accurateorbitab_status'] = 'inactive';
		unset( $accurateorbitab_copy['accurateorbitab_sort_order'] );
		$accurateorbitab_saved = self::accurateorbitab_save( $accurateorbitab_copy );
		if ( ! is_wp_error( $accurateorbitab_saved ) ) {
			accurateorbitab_Staff_Repository::accurateorbitab_assign( (int) $accurateorbitab_saved['accurateorbitab_id'], accurateorbitab_Staff_Repository::accurateorbitab_assigned( $accurateorbitab_id ) );
		}
		return $accurateorbitab_saved;
	}

	/**
	 * List bounded categories with unarchived service counts.
	 *
	 * @return array Operation result.
	 */
	public static function accurateorbitab_categories(): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT c.*, COUNT(s.accurateorbitab_id) AS accurateorbitab_service_count FROM %i c LEFT JOIN %i s ON c.accurateorbitab_id = s.accurateorbitab_category_id AND s.accurateorbitab_status != 'archived' GROUP BY c.accurateorbitab_id ORDER BY c.accurateorbitab_sort_order, c.accurateorbitab_id LIMIT 500", accurateorbitab_Database::accurateorbitab_table( 'categories' ), accurateorbitab_Database::accurateorbitab_table( 'services' ) ), ARRAY_A );
	}

	/**
	 * Persist a dragged row order. Categories keep Uncategorized last.
	 *
	 * @param string $accurateorbitab_table  table value.
	 * @param array  $accurateorbitab_ids  ids value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_reorder( string $accurateorbitab_table, array $accurateorbitab_ids ) {
		global $wpdb;
		if ( ! in_array( $accurateorbitab_table, array( 'services', 'categories' ), true ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'That list cannot be reordered.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_limit = 'categories' === $accurateorbitab_table ? 500 : 100;
		$accurateorbitab_ids   = array_values( array_map( 'intval', $accurateorbitab_ids ) );
		if ( count( $accurateorbitab_ids ) < 1 || count( $accurateorbitab_ids ) > $accurateorbitab_limit || count( $accurateorbitab_ids ) !== count( array_unique( $accurateorbitab_ids, SORT_REGULAR ) ) ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the rows once, in their new order.', 'accurateorbit-appointment-booking' ) );
		}
		foreach ( $accurateorbitab_ids as $accurateorbitab_id ) {
			if ( $accurateorbitab_id < 1 ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Send the rows once, in their new order.', 'accurateorbit-appointment-booking' ) );
			}
		}
		$accurateorbitab_name = accurateorbitab_Database::accurateorbitab_table( $accurateorbitab_table );
		$wpdb->query( 'START TRANSACTION' );
		$accurateorbitab_rows = $wpdb->get_col( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i ORDER BY accurateorbitab_sort_order ASC, accurateorbitab_id DESC LIMIT 501 FOR UPDATE', $accurateorbitab_name ) );
		if ( ! is_array( $accurateorbitab_rows ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::accurateorbitab_db_error();
		}
		if ( count( $accurateorbitab_rows ) > 500 ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Reorder supports up to 500 records in this version.', 'accurateorbit-appointment-booking' ) );
		}
		$accurateorbitab_current = array_map( 'intval', $accurateorbitab_rows );
		$accurateorbitab_default = 'categories' === $accurateorbitab_table ? self::accurateorbitab_default_category() : 0;
		if ( $accurateorbitab_default && in_array( $accurateorbitab_default, $accurateorbitab_ids, true ) ) {
			$wpdb->query( 'ROLLBACK' );
			return accurateorbitab_Validation::accurateorbitab_error( __( 'Uncategorized stays at the end. Drag the other categories.', 'accurateorbit-appointment-booking' ) );
		}
		if ( 'categories' === $accurateorbitab_table ) {
			$accurateorbitab_expected        = array_values(
				array_filter(
					$accurateorbitab_current,
					static function ( int $accurateorbitab_row_id ) use ( $accurateorbitab_default ): bool {
						return $accurateorbitab_row_id !== $accurateorbitab_default;
					}
				)
			);
			$accurateorbitab_sorted_ids      = $accurateorbitab_ids;
			$accurateorbitab_sorted_expected = $accurateorbitab_expected;
			sort( $accurateorbitab_sorted_ids );
			sort( $accurateorbitab_sorted_expected );
			if ( $accurateorbitab_sorted_ids !== $accurateorbitab_sorted_expected ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Send every category in the new order.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_current = $accurateorbitab_ids;
			if ( $accurateorbitab_default ) {
				$accurateorbitab_current[] = $accurateorbitab_default;
			}
		} else {
			$accurateorbitab_locked = $wpdb->get_results( $wpdb->prepare( 'SELECT accurateorbitab_id, accurateorbitab_status FROM %i ORDER BY accurateorbitab_sort_order ASC, accurateorbitab_id DESC LIMIT 501', $accurateorbitab_name ), ARRAY_A );
			if ( ! is_array( $accurateorbitab_locked ) ) {
				$wpdb->query( 'ROLLBACK' );
				return self::accurateorbitab_db_error();
			}
			$accurateorbitab_visible = array();
			foreach ( $accurateorbitab_locked as $accurateorbitab_locked_row ) {
				if ( 'archived' !== $accurateorbitab_locked_row['accurateorbitab_status'] ) {
					$accurateorbitab_visible[] = (int) $accurateorbitab_locked_row['accurateorbitab_id'];
				}
			}
			$accurateorbitab_positions = array();
			foreach ( $accurateorbitab_ids as $accurateorbitab_id ) {
				$accurateorbitab_position = array_search( $accurateorbitab_id, $accurateorbitab_visible, true );
				if ( false === $accurateorbitab_position ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'accurateorbitab_not_found', __( 'One of the services no longer exists.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
				}
				$accurateorbitab_positions[] = $accurateorbitab_position;
			}
			$accurateorbitab_min = min( $accurateorbitab_positions );
			$accurateorbitab_max = max( $accurateorbitab_positions );
			if ( ( $accurateorbitab_max - $accurateorbitab_min + 1 ) !== count( $accurateorbitab_ids ) ) {
				$wpdb->query( 'ROLLBACK' );
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Clear search and filters, then drag services on one page.', 'accurateorbit-appointment-booking' ) );
			}
			array_splice( $accurateorbitab_visible, $accurateorbitab_min, count( $accurateorbitab_ids ), $accurateorbitab_ids );
			$accurateorbitab_visible_index = 0;
			$accurateorbitab_current       = array();
			foreach ( $accurateorbitab_locked as $accurateorbitab_locked_row ) {
				$accurateorbitab_current[] = 'archived' === $accurateorbitab_locked_row['accurateorbitab_status'] ? (int) $accurateorbitab_locked_row['accurateorbitab_id'] : $accurateorbitab_visible[ $accurateorbitab_visible_index++ ];
			}
		}
		foreach ( $accurateorbitab_current as $accurateorbitab_index => $accurateorbitab_row_id ) {
			if ( false === $wpdb->update( $accurateorbitab_name, array( 'accurateorbitab_sort_order' => $accurateorbitab_index ), array( 'accurateorbitab_id' => $accurateorbitab_row_id ), array( '%d' ), array( '%d' ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return self::accurateorbitab_db_error();
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::accurateorbitab_db_error();
		}
		return array( 'accurateorbitab_reordered' => true );
	}

	/**
	 * Create or edit a category while protecting the system category.
	 *
	 * @param array $accurateorbitab_data  data value.
	 * @param int   $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_category_save( array $accurateorbitab_data, int $accurateorbitab_id = 0 ) {
		global $wpdb;
		$accurateorbitab_clean = accurateorbitab_Validation::accurateorbitab_clean( $accurateorbitab_data, accurateorbitab_Validation::accurateorbitab_category_schema() );
		if ( is_wp_error( $accurateorbitab_clean ) ) {
			return $accurateorbitab_clean;
		}
		if ( self::accurateorbitab_default_category() === $accurateorbitab_id ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'The Uncategorized category is protected.', 'accurateorbit-appointment-booking' ) );
		}
		if ( $accurateorbitab_id && ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d', accurateorbitab_Database::accurateorbitab_table( 'categories' ), $accurateorbitab_id ) ) ) {
			return new WP_Error( 'accurateorbitab_not_found', __( 'Category not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		if ( ! $accurateorbitab_id && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', accurateorbitab_Database::accurateorbitab_table( 'categories' ) ) ) >= 500 ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'A maximum of 500 categories is supported in this version.', 'accurateorbit-appointment-booking' ) );
		}
		if ( ! $accurateorbitab_id || isset( $accurateorbitab_clean['accurateorbitab_name'] ) ) {
			if ( empty( $accurateorbitab_clean['accurateorbitab_name'] ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Category name is required.', 'accurateorbit-appointment-booking' ) );
			}
			$accurateorbitab_clean['accurateorbitab_slug'] = sanitize_title( $accurateorbitab_clean['accurateorbitab_name'] );
			if ( ! $accurateorbitab_clean['accurateorbitab_slug'] || 'uncategorized' === $accurateorbitab_clean['accurateorbitab_slug'] || $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_slug = %s AND accurateorbitab_id != %d', accurateorbitab_Database::accurateorbitab_table( 'categories' ), $accurateorbitab_clean['accurateorbitab_slug'], $accurateorbitab_id ) ) ) {
				return accurateorbitab_Validation::accurateorbitab_error( __( 'Use a unique category name other than Uncategorized.', 'accurateorbit-appointment-booking' ) );
			}
		}
		$accurateorbitab_clean['accurateorbitab_updated_at'] = current_time( 'mysql', true );
		if ( $accurateorbitab_id ) {
			$accurateorbitab_result = $wpdb->update( accurateorbitab_Database::accurateorbitab_table( 'categories' ), $accurateorbitab_clean, array( 'accurateorbitab_id' => $accurateorbitab_id ) );
		} else {
			if ( ! isset( $accurateorbitab_clean['accurateorbitab_sort_order'] ) ) {
				$accurateorbitab_default                             = self::accurateorbitab_default_category();
				$accurateorbitab_category_table                      = accurateorbitab_Database::accurateorbitab_table( 'categories' );
				$accurateorbitab_next                                = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(accurateorbitab_sort_order), -1) + 1 FROM %i WHERE accurateorbitab_id != %d', $accurateorbitab_category_table, $accurateorbitab_default ) );
				$accurateorbitab_clean['accurateorbitab_sort_order'] = min( 100000, $accurateorbitab_next );
				if ( $accurateorbitab_default && false === $wpdb->update( $accurateorbitab_category_table, array( 'accurateorbitab_sort_order' => min( 100000, $accurateorbitab_next + 1 ) ), array( 'accurateorbitab_id' => $accurateorbitab_default ), array( '%d' ), array( '%d' ) ) ) {
					return self::accurateorbitab_db_error();
				}
			}
			$accurateorbitab_clean += array(
				'accurateorbitab_description' => '',
				'accurateorbitab_created_at'  => $accurateorbitab_clean['accurateorbitab_updated_at'],
			);
			$accurateorbitab_result = $wpdb->insert( accurateorbitab_Database::accurateorbitab_table( 'categories' ), $accurateorbitab_clean );
			$accurateorbitab_id     = (int) $wpdb->insert_id;
		}
		return false === $accurateorbitab_result ? self::accurateorbitab_db_error() : array( 'accurateorbitab_id' => $accurateorbitab_id );
	}

	/**
	 * Reassign services before removing a category in one transaction.
	 *
	 * @param int $accurateorbitab_id  id value.
	 * @return mixed Operation result.
	 */
	public static function accurateorbitab_category_delete( int $accurateorbitab_id ) {
		global $wpdb;
		$accurateorbitab_default = self::accurateorbitab_default_category();
		if ( $accurateorbitab_id === $accurateorbitab_default || ! $accurateorbitab_default ) {
			return accurateorbitab_Validation::accurateorbitab_error( __( 'The default category cannot be removed.', 'accurateorbit-appointment-booking' ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT accurateorbitab_id FROM %i WHERE accurateorbitab_id = %d FOR UPDATE', accurateorbitab_Database::accurateorbitab_table( 'categories' ), $accurateorbitab_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'accurateorbitab_not_found', __( 'Category not found.', 'accurateorbit-appointment-booking' ), array( 'status' => 404 ) );
		}
		if ( false === $wpdb->update(
			accurateorbitab_Database::accurateorbitab_table( 'services' ),
			array(
				'accurateorbitab_category_id' => $accurateorbitab_default,
				'accurateorbitab_updated_at'  => current_time( 'mysql', true ),
			),
			array( 'accurateorbitab_category_id' => $accurateorbitab_id )
		) || false === $wpdb->delete( accurateorbitab_Database::accurateorbitab_table( 'categories' ), array( 'accurateorbitab_id' => $accurateorbitab_id ), array( '%d' ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return self::accurateorbitab_db_error();
		}
		$wpdb->query( 'COMMIT' );
		return array( 'accurateorbitab_deleted' => true );
	}
}
