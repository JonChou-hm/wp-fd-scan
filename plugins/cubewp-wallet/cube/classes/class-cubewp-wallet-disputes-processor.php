<?php
/**
 * CubeWP Wallet Disputes.
 *
 * @package cubewp-addon-wallet/cube/classes
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CubeWp_Wallet_Disputes_Processor
 */
class CubeWp_Wallet_Disputes_Processor {
	public static function cubewp_wallet_create_dispute_request( $order_id, $user_id, $details, $status = 'pending' ) {
		global $wpdb;
		$where = array( 'order_id' => $order_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->prefix . "cubewp_wallet", array(
			'status' => 'disputed'
		), $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$transaction = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT `ID` FROM `' . $wpdb->prefix . 'cubewp_wallet` WHERE `order_id` = %d',
				(int) $order_id
			),
			ARRAY_A
		);
		if ( ! empty( $transaction ) && is_array( $transaction ) ) {
			$id = self::insert_dispute_request( array(
				'transaction_id' => $transaction['ID'],
				'user_id'  => $user_id,
				'details' => $details,
				'status'  => $status,
			), array( '%s', '%s', '%s', '%s' ) );
			if ( $id ) {
				return true;
			}
		}

		return false;
	}

	private static function insert_dispute_request( $data, $format ) {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . "cubewp_dispute_requests", $data, $format ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		return $wpdb->insert_id;
	}

	public static function cubewp_wallet_dispute_status( $id, $status ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$transaction = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT `transaction_id` FROM `' . $wpdb->prefix . 'cubewp_dispute_requests` WHERE `ID` = %d',
				(int) $id
			),
			ARRAY_A
		);
		$transaction_id = $transaction['transaction_id'];

		if ( $status == 'approve' ) {
			$is_transient = false;
			$_status = 'refunded';
		}else if ( $status == 'reject' ) {
			$_status = 'on-hold';
			$is_transient = true;
		}else {
			return false;
		}

		if ( ! empty( $transaction_id ) ) {
			$where = array( 'ID' => $transaction_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $wpdb->prefix . "cubewp_wallet", array(
				'status' => $_status
			), $where );
			CubeWp_Wallet_Processor::cubewp_add_funds_to_vendor_wallet( $transaction_id, $is_transient );
		}

		$where = array( 'ID' => $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->prefix . "cubewp_dispute_requests", array(
			'status' => $status
		), $where );

		return true;
	}

	public static function get_dispute_requests_by( $field, $value, $compare = '=', $select = '*', $limit = false ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cubewp_dispute_requests';

		// Sanitize select columns.
		$select_sql = '*';
		if ( is_string( $select ) && '*' !== $select ) {
			$columns = array_map( 'trim', explode( ',', $select ) );
			$columns = array_filter( array_map( 'sanitize_key', $columns ) );
			if ( ! empty( $columns ) ) {
				$select_sql = '`' . implode( '`, `', $columns ) . '`';
			}
		}

		$where_clauses = array();
		$params        = array();
		$allowed_compare = array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE' );

		if ( is_array( $field ) && is_array( $value ) ) {
			$count = count( $field );
			for ( $i = 0; $i < $count; $i++ ) {
				$col = sanitize_key( isset( $field[ $i ] ) ? $field[ $i ] : '' );
				$cmp = strtoupper( isset( $compare[ $i ] ) ? $compare[ $i ] : '=' );
				if ( ! in_array( $cmp, $allowed_compare, true ) ) {
					$cmp = '=';
				}
				if ( '' !== $col ) {
					// Choose placeholder based on value type and comparator.
					$placeholder = ( in_array( $cmp, array( 'LIKE', 'NOT LIKE' ), true ) ) ? '%s' : ( ( isset( $value[ $i ] ) && is_numeric( $value[ $i ] ) && (string) (int) $value[ $i ] === (string) $value[ $i ] ) ? '%d' : '%s' );
					$where_clauses[] = '`' . $col . '` ' . $cmp . ' ' . $placeholder;
					$params[] = ( '%d' === $placeholder ) ? (int) $value[ $i ] : (string) $value[ $i ];
				}
			}
		} else {
			$col = sanitize_key( $field );
			$cmp = strtoupper( $compare );
			if ( ! in_array( $cmp, $allowed_compare, true ) ) {
				$cmp = '=';
			}
			if ( '' !== $col ) {
				$placeholder = ( in_array( $cmp, array( 'LIKE', 'NOT LIKE' ), true ) ) ? '%s' : ( is_numeric( $value ) && (string) (int) $value === (string) $value ? '%d' : '%s' );
				$where_clauses[] = '`' . $col . '` ' . $cmp . ' ' . $placeholder;
				$params[] = ( '%d' === $placeholder ) ? (int) $value : (string) $value;
			}
		}

		$sql = 'SELECT ' . $select_sql . ' FROM `' . $table . '`';
		if ( ! empty( $where_clauses ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where_clauses );
		}

		// Handle limit if provided.
		if ( false !== $limit && '' !== $limit && null !== $limit && is_numeric( $limit ) ) {
			$sql    .= ' LIMIT %d';
			$params[] = (int) $limit;
		}

		if ( ! empty( $params ) ) {
			$query_results = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		} else {
			$query_results = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		if ( ! empty( $query_results ) && count( $query_results ) > 0 ) {
			return $query_results;
		}

		return array();
	}
}