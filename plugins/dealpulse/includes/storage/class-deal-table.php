<?php
/**
 * Deal custom table CRUD.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Low-level deal table access.
 */
class WPEXT_Dealpulse_Deal_Table {

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public static function all() {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY priority DESC, id ASC', $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'row_to_deal' ), $rows );
	}

	/**
	 * Summary.
	 * @param string               $status Deal status.
	 * @param array<string, mixed> $args   Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query_by_status( $status, $args = array() ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();

		$sql = $wpdb->prepare(
			"SELECT * FROM %i WHERE status = %s ORDER BY priority DESC, id ASC",
				$table,
			sanitize_key( $status )
		);

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; $sql is prepared above.

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'row_to_deal' ), $rows );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $args Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query_active( $args = array() ) {
		return self::query_by_status( 'active', $args );
	}

	/**
	 * Deals within schedule window (any status — locale variants control run state).
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query_scheduled( $args = array() ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();
		$now   = WPEXT_Dealpulse_Schedule_Resolver::get_store_mysql_now();

		$sql = $wpdb->prepare(
			"SELECT * FROM %i
			WHERE ( start_at IS NULL OR start_at <= %s )
			AND ( end_at IS NULL OR end_at >= %s )
			ORDER BY priority DESC, id ASC",
				$table,
			$now,
			$now
		);

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; $sql is prepared above.

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'row_to_deal' ), $rows );
	}

	/**
	 * Summary.
	 * @param int|string $id Deal id.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM %i WHERE id = %d",
				$table, absint( $id ) ),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		return self::row_to_deal( $row );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal data.
	 * @return array<string, mixed>|false
	 */
	public static function insert( $deal ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();
		$index = self::extract_index_fields( $deal );

		$data = array(
			'title'         => $index['title'],
			'status'        => $index['status'],
			'priority'      => $index['priority'],
			'deal_type' => $index['deal_type'],
			'deal_event'    => $index['event'],
			'category'      => $index['category'],
			'start_at'      => $index['start_at'],
			'end_at'        => $index['end_at'],
			'settings'      => wp_json_encode( $index['settings'] ),
			'rules'         => wp_json_encode( $index['rules'] ),
			'created_at'    => $index['created_at'],
			'updated_at'    => $index['updated_at'],
		);

		if ( ! empty( $deal['id'] ) ) {
			$data['id'] = absint( $deal['id'] );
			$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = absint( $deal['id'] );
		} else {
			$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id = (int) $wpdb->insert_id;
		}

		if ( ! $id ) {
			return false;
		}

		$saved = self::get( $id );
		if ( $saved ) {
			/**
			 * Fires after a deal row is created.
			 *
			 * Used by cache compatibilities to purge cached pages that show deals.
			 *
			 * @since 1.0.0
			 * @param array<string, mixed> $saved   Saved deal.
			 * @param string               $context insert|update.
			 */
			do_action( 'wpext_dealpulse_deal_saved', $saved, 'insert' );
		}

		return $saved;
	}

	/**
	 * Summary.
	 * @param int|string           $id Deal id.
	 * @param array<string, mixed> $deal Deal data.
	 * @return array<string, mixed>|false
	 */
	public static function update( $id, $deal ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();
		$index = self::extract_index_fields( $deal );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$updated = $wpdb->update(
			$table,
			array(
				'title'         => $index['title'],
				'status'        => $index['status'],
				'priority'      => $index['priority'],
				'deal_type' => $index['deal_type'],
				'deal_event'    => $index['event'],
				'category'      => $index['category'],
				'start_at'      => $index['start_at'],
				'end_at'        => $index['end_at'],
				'settings'      => wp_json_encode( $index['settings'] ),
				'rules'         => wp_json_encode( $index['rules'] ),
				'updated_at'    => $index['updated_at'],
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		$saved = self::get( $id );
		if ( $saved ) {
			/** This action is documented in includes/storage/class-deal-table.php */
			do_action( 'wpext_dealpulse_deal_saved', $saved, 'update' );
		}

		return $saved;
	}

	/**
	 * Summary.
	 * @param int|string $id Deal id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$deleted = $wpdb->delete( $table, array( 'id' => absint( $id ) ), array( '%d' ) );

		if ( $deleted ) {
			WPEXT_Dealpulse_Counter_Table::delete_by_deal( $id );
			WPEXT_Dealpulse_Deal_Translation_Table::delete_by_deal( $id );

			/**
			 * Fires after a deal row is deleted.
			 *
			 * @since 1.0.0
			 * @param int $id Deleted deal ID.
			 */
			do_action( 'wpext_dealpulse_deal_deleted', absint( $id ) );
		}

		return (bool) $deleted;
	}

	/**
	 * Summary.
	 * @return int
	 */
	public static function next_id() {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::deals_table();
		$max   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return $max + 1;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $row DB row.
	 * @return array<string, mixed>
	 */
	public static function row_to_deal( $row ) {
		$settings = json_decode( $row['settings'] ?? '{}', true );
		$rules    = json_decode( $row['rules'] ?? '{}', true );

		$deal = array(
			'id'            => (int) $row['id'],
			'title'         => $row['title'],
			'status'        => $row['status'],
			'priority'      => (int) $row['priority'],
			'deal_type' => $row['deal_type'],
			'event'         => $row['deal_event'] ?? '',
			'category'      => $row['category'],
			'start_at'      => $row['start_at'],
			'end_at'        => $row['end_at'],
			'settings'      => is_array( $settings ) ? $settings : array(),
			'rules'         => is_array( $rules ) ? $rules : array(),
			'created_at'    => $row['created_at'],
			'updated_at'    => $row['updated_at'],
		);

		$resolved_start = WPEXT_Dealpulse_Schedule_Resolver::resolve_deal_start_at( $deal );
		if ( $resolved_start ) {
			$deal['start_at'] = $resolved_start;
		}

		$resolved_end = WPEXT_Dealpulse_Schedule_Resolver::resolve_deal_end_at( $deal );
		if ( $resolved_end ) {
			$deal['end_at'] = $resolved_end;
		}

		return $deal;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @return array<string, mixed>
	 */
	private static function extract_index_fields( $deal ) {
		$settings             = isset( $deal['settings'] ) && is_array( $deal['settings'] )
			? $deal['settings']
			: array();
		$schedule             = isset( $settings['schedule'] ) && is_array( $settings['schedule'] )
			? $settings['schedule']
			: array();
		$schedule             = WPEXT_Dealpulse_Schedule_Resolver::normalize_schedule_settings( $schedule );
		$settings['schedule'] = $schedule;

		$type = isset( $schedule['schedule_type'] ) ? sanitize_key( $schedule['schedule_type'] ) : 'one_time';
		if ( ! WPEXT_Dealpulse_Schedule_Type_Registry::is_valid_type( $type ) ) {
			$type = 'one_time';
		}

		$start_at = self::combine_datetime(
			$schedule['start_date'] ?? '',
			$schedule['start_time'] ?? '00:00:00'
		);
		$end_at   = self::combine_datetime(
			$schedule['end_date'] ?? '',
			$schedule['end_time'] ?? '23:59:59'
		);

		return array(
			'title'         => isset( $deal['title'] ) ? sanitize_text_field( $deal['title'] ) : '',
			'status'        => isset( $deal['status'] ) ? sanitize_key( $deal['status'] ) : 'inactive',
			'priority'      => isset( $deal['priority'] ) ? absint( $deal['priority'] ) : 10,
			'deal_type' => $type,
			'event'         => isset( $deal['event'] ) ? sanitize_text_field( $deal['event'] ) : '',
			'category'      => isset( $deal['category'] ) ? sanitize_text_field( $deal['category'] ) : '',
			'start_at'      => $start_at,
			'end_at'        => $end_at,
			'settings'      => $settings,
			'rules'         => isset( $deal['rules'] ) && is_array( $deal['rules'] ) ? $deal['rules'] : array(),
			'created_at'    => isset( $deal['created_at'] ) ? sanitize_text_field( $deal['created_at'] ) : current_time( 'mysql' ),
			'updated_at'    => isset( $deal['updated_at'] ) ? sanitize_text_field( $deal['updated_at'] ) : current_time( 'mysql' ),
		);
	}

	/**
	 * Summary.
	 * @param string $date Date.
	 * @param string $time Time.
	 * @return string|null
	 */
	private static function combine_datetime( $date, $time ) {
		$combined = WPEXT_Dealpulse_Schedule_Resolver::combine_store_datetime( $date, $time );

		return '' === $combined ? null : $combined;
	}
}
