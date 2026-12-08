<?php
/**
 * Log storage and queries.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Logs;

use Webkul\SalesforceConnector\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * wksfc_logs table access.
 */
class Log_Repository {

	/**
	 * Table.
	 *
	 * @return string
	 */
	private function table() {
		return Installer::tables()['logs'];
	}

	/**
	 * Insert.
	 *
	 * @param array $row Row.
	 * @return int Id.
	 */
	public function insert( array $row ) {
		global $wpdb;
		$wpdb->insert( $this->table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	/**
	 * Decode a row.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	private function decode( $row ) {
		$out = (array) $row;
		foreach ( array( 'id', 'account_id', 'feed_id', 'wc_id', 'duration_ms' ) as $k ) {
			$out[ $k ] = (int) $out[ $k ];
		}
		foreach ( array( 'request', 'response', 'extra' ) as $k ) {
			if ( array_key_exists( $k, $out ) ) {
				$decoded   = json_decode( (string) $out[ $k ], true );
				$out[ $k ] = null === $decoded ? $out[ $k ] : $decoded;
			}
		}
		return $out;
	}

	/**
	 * Query.
	 *
	 * @param array $args Filters + page, per_page, orderby, order.
	 * @return array{items:array,total:int}
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$where  = array( '1 = %d' );
		$params = array( 1 );
		foreach ( array( 'account_id', 'feed_id', 'wc_id' ) as $k ) {
			if ( ! empty( $args[ $k ] ) ) {
				$where[]  = '%i = %d';
				$params[] = (string) $k;
				$params[] = (int) $args[ $k ];
			}
		}
		foreach ( array( 'status', 'sf_object', 'wc_type', 'action' ) as $k ) {
			if ( ! empty( $args[ $k ] ) ) {
				$where[]  = '%i = %s';
				$params[] = (string) $k;
				$params[] = (string) $args[ $k ];
			}
		}
		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = gmdate( 'Y-m-d 00:00:00', strtotime( $args['date_from'] ) );
		}
		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = gmdate( 'Y-m-d 23:59:59', strtotime( $args['date_to'] ) );
		}
		if ( ! empty( $args['search'] ) ) {
			$s = trim( (string) $args['search'] );
			if ( ctype_digit( $s ) ) {
				$where[]  = 'wc_id = %d';
				$params[] = (int) $s;
			} else {
				$where[]  = '(sf_id = %s OR sf_object LIKE %s OR message LIKE %s)';
				$params[] = (string) $s;
				$params[] = '%' . $wpdb->esc_like( $s ) . '%';
				$params[] = '%' . $wpdb->esc_like( $s ) . '%';
			}
		}
		$orderby   = in_array( $args['orderby'] ?? '', array( 'id', 'created_at', 'wc_id', 'sf_id', 'status' ), true ) ? $args['orderby'] : 'id';
		$per_page  = min( 200, max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$page      = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset    = ( $page - 1 ) * $per_page;
		$where     = implode( ' AND ', $where );
		$order     = 'ASC' === strtoupper( $args['order'] ?? '' ) ? 'ASC' : 'DESC';
		$order_by  = sanitize_sql_orderby( "{$orderby} {$order}" ); // Always valid: both parts are allow-listed above.
		$page_args = array_merge( $params, array( $per_page, $offset ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery -- $where holds only placeholders; $order_by is allow-listed and sanitized.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE {$where}", $params ) );
		if ( empty( $args['full'] ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, account_id, feed_id, wc_type, wc_id, sf_object, sf_id, action, event, status, message, duration_ms, created_at FROM {$this->table()} WHERE {$where} ORDER BY {$order_by} LIMIT %d OFFSET %d", $page_args ) );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE {$where} ORDER BY {$order_by} LIMIT %d OFFSET %d", $page_args ) );
		}
		// phpcs:enable
		return array(
			'items' => array_map( array( $this, 'decode' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * Get one (with payloads).
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return $row ? $this->decode( $row ) : null;
	}

	/**
	 * Get several (with payloads).
	 *
	 * @param int[] $ids Ids.
	 * @return array[]
	 */
	public function get_many( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$ph   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id IN ($ph)", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
		return array_map( array( $this, 'decode' ), (array) $rows );
	}

	/**
	 * Delete by ids.
	 *
	 * @param int[] $ids Ids.
	 * @return int Deleted rows.
	 */
	public function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE id IN ($ph)", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete everything.
	 */
	public function clear() {
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$this->table()}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete logs older than N days.
	 *
	 * @param int $days Days.
	 * @return int
	 */
	public function purge_older_than( $days ) {
		global $wpdb;
		if ( $days <= 0 ) {
			return 0;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE created_at < %s LIMIT 5000", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Daily counts per status.
	 *
	 * @param int $days Days.
	 * @return array{date:string,success:int,error:int,filtered:int,skipped:int}[]
	 */
	public function daily_stats( $days = 7 ) {
		global $wpdb;
		$from = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(created_at) AS d, status, COUNT(*) AS c FROM {$this->table()} WHERE created_at >= %s GROUP BY d, status", $from ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date         = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[ $date ] = array(
				'date'     => $date,
				'success'  => 0,
				'error'    => 0,
				'filtered' => 0,
				'skipped'  => 0,
			);
		}
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row->d ][ $row->status ] ) ) {
				$out[ $row->d ][ $row->status ] = (int) $row->c;
			}
		}
		return array_values( $out );
	}

	/**
	 * Distinct object names in logs (for filters).
	 *
	 * @return string[]
	 */
	public function objects() {
		global $wpdb;
		return array_values( array_filter( (array) $wpdb->get_col( "SELECT DISTINCT sf_object FROM {$this->table()} ORDER BY sf_object" ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}
}
