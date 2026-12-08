<?php
/**
 * The money: one ledger row per seller line, balances, withdrawals.
 *
 * Row life: pending (order paid) -> clearing (order completed; available after the clearing days) -> available ->
 * paid (inside a withdrawal). A refund or cancellation voids the row.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ledger + withdrawals.
 */
class JVMK_Ledger {

	/**
	 * Table name.
	 *
	 * @param string $t ledger | withdrawals.
	 * @return string
	 */
	private static function table( $t ) {
		global $wpdb;
		return $wpdb->prefix . ( 'withdrawals' === $t ? 'jvmk_withdrawals' : 'jvmk_ledger' );
	}

	/**
	 * Record a seller line (idempotent per order item).
	 *
	 * @param int   $vendor_id Seller.
	 * @param int   $order_id  Order.
	 * @param int   $item_id   Order item.
	 * @param float $gross     Line total the buyer paid.
	 * @param float $rate      Commission percent.
	 * @param string $when     When the sale happened (GMT MySQL datetime); default now.
	 */
	public static function record( $vendor_id, $order_id, $item_id, $gross, $rate, $when = '' ) {
		global $wpdb;
		$commission = round( $gross * $rate / 100, 4 );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (vendor_id, order_id, item_id, gross, commission, net, rate, status, created_at) VALUES (%d, %d, %d, %f, %f, %f, %f, %s, %s)', self::table( 'ledger' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$vendor_id,
				$order_id,
				$item_id,
				$gross,
				$commission,
				$gross - $commission,
				$rate,
				'pending',
				$when ? $when : current_time( 'mysql', true )
			)
		);
	}

	/**
	 * A refund on a seller's line: their share comes off (negative row, keyed by the refund line). It lands in the same
	 * state as the sale it reduces - still clearing comes off clearing; already available or paid comes off available.
	 *
	 * @param int   $vendor_id      Seller.
	 * @param int   $order_id       Order.
	 * @param int   $refund_item_id Refund line (unique).
	 * @param float $gross          Negative amount refunded.
	 * @param float $rate           Commission percent (the marketplace gives its cut back too).
	 */
	public static function adjust( $vendor_id, $order_id, $refund_item_id, $gross, $rate ) {
		global $wpdb;
		$st = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE order_id = %d AND vendor_id = %d AND gross > 0 ORDER BY id LIMIT 1', self::table( 'ledger' ), $order_id, $vendor_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 'void' === $st || '' === $st ) { // a full refund already voided the sale - taking the share again would double it
			return;
		}
		$st = in_array( $st, array( 'pending', 'clearing' ), true ) ? $st : 'available';
		$commission = round( $gross * $rate / 100, 4 );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (vendor_id, order_id, item_id, gross, commission, net, rate, status, created_at, available_at) VALUES (%d, %d, %d, %f, %f, %f, %f, %s, %s, %s)', self::table( 'ledger' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$vendor_id,
				$order_id,
				$refund_item_id,
				$gross,
				$commission,
				$gross - $commission,
				$rate,
				$st,
				current_time( 'mysql', true ),
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Move an order's rows to a new status.
	 *
	 * @param int    $order_id Order.
	 * @param string $status   clearing | void.
	 */
	public static function set_order_status( $order_id, $status ) {
		global $wpdb;
		if ( 'clearing' === $status ) {
			$days = (int) JVMK_Settings::get( 'clearing_days' );
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE %i SET status = 'clearing', available_at = DATE_ADD(%s, INTERVAL %d DAY) WHERE order_id = %d AND status = 'pending'", self::table( 'ledger' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					current_time( 'mysql', true ),
					$days,
					$order_id
				)
			);
		} elseif ( 'void' === $status ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE %i SET status = 'void' WHERE order_id = %d AND status IN ('pending', 'clearing', 'available')", self::table( 'ledger' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$order_id
				)
			);
		}
	}

	/**
	 * Release cleared money (runs on every balance read and daily).
	 */
	public static function release() {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"UPDATE %i SET status = 'available' WHERE status = 'clearing' AND available_at <= %s", self::table( 'ledger' ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * A seller's money by status.
	 *
	 * @param int $vendor_id Seller.
	 * @return array{pending:float,clearing:float,available:float,paid:float,withdrawable:float,requested:float}
	 */
	public static function balance( $vendor_id ) {
		global $wpdb;
		self::release();
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT status, SUM(net) AS total FROM %i WHERE vendor_id = %d GROUP BY status', self::table( 'ledger' ), $vendor_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$b = array(
			'pending'   => 0.0,
			'clearing'  => 0.0,
			'available' => 0.0,
			'paid'      => 0.0,
		);
		foreach ( (array) $rows as $r ) {
			if ( isset( $b[ $r['status'] ] ) ) {
				$b[ $r['status'] ] = (float) $r['total'];
			}
		}
		$requested         = (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COALESCE(SUM(amount), 0) FROM %i WHERE vendor_id = %d AND status IN ('pending', 'approved')", self::table( 'withdrawals' ), $vendor_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		$b['requested']    = $requested;
		$b['withdrawable'] = max( 0, round( $b['available'] - $requested, 2 ) );
		return $b;
	}

	/**
	 * Ask for a payout.
	 *
	 * @param int   $vendor_id Seller.
	 * @param float $amount    Amount.
	 * @return int|WP_Error Withdrawal id.
	 */
	public static function request_withdrawal( $vendor_id, $amount ) {
		global $wpdb;
		$amount = round( (float) $amount, 2 );
		$min    = (float) JVMK_Settings::get( 'min_withdraw' );
		$b      = self::balance( $vendor_id );
		if ( $amount < $min ) {
			/* translators: %s: minimum amount */
			return new WP_Error( 'jvmk_min', sprintf( __( 'The smallest withdrawal is %s.', 'joyvo-marketplace' ), wp_strip_all_tags( wc_price( $min ) ) ) );
		}
		if ( $amount > $b['withdrawable'] ) {
			return new WP_Error( 'jvmk_balance', __( 'That is more than you can withdraw right now.', 'joyvo-marketplace' ) );
		}
		$store = JVMK_Vendor::store( $vendor_id );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'withdrawals' ),
			array(
				'vendor_id'  => $vendor_id,
				'amount'     => $amount,
				'method'     => $store['payout']['method'],
				'details'    => $store['payout']['details'],
				'status'     => 'pending',
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%f', '%s', '%s', '%s', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		do_action( 'jvmk_withdrawal_requested', $id, $vendor_id, $amount );
		return $id;
	}

	/**
	 * Admin decision on a withdrawal. "paid" marks the oldest available rows paid up to the amount.
	 *
	 * @param int    $id     Withdrawal.
	 * @param string $status approved | paid | rejected.
	 * @param string $note   Note to the seller.
	 * @return bool
	 */
	public static function decide_withdrawal( $id, $status, $note = '' ) {
		global $wpdb;
		if ( ! in_array( $status, array( 'approved', 'paid', 'rejected' ), true ) ) {
			return false;
		}
		$w = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'withdrawals' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $w || in_array( $w['status'], array( 'paid', 'rejected' ), true ) ) {
			return false;
		}
		if ( 'paid' === $status ) {
			$left = (float) $w['amount'];
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "SELECT id, net FROM %i WHERE vendor_id = %d AND status = 'available' ORDER BY id", self::table( 'ledger' ), $w['vendor_id'] ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				if ( $left <= 0.004 ) {
					break;
				}
				$wpdb->update( self::table( 'ledger' ), array( 'status' => 'paid' ), array( 'id' => (int) $r['id'] ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$left -= (float) $r['net'];
			}
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'withdrawals' ),
			array(
				'status'     => $status,
				'note'       => sanitize_textarea_field( $note ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
		do_action( 'jvmk_withdrawal_' . $status, $id, (int) $w['vendor_id'] );
		return true;
	}

	/**
	 * Withdrawals, newest first.
	 *
	 * @param int    $vendor_id 0 = everyone.
	 * @param string $status    '' = any.
	 * @return array
	 */
	public static function withdrawals( $vendor_id = 0, $status = '' ) {
		global $wpdb;
		// One fixed query: a 0 / '' filter matches every row, so nothing is ever assembled from pieces.
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %d = 0 OR vendor_id = %d ) AND ( %s = '' OR status = %s ) ORDER BY id DESC LIMIT 500",
				self::table( 'withdrawals' ), (int) $vendor_id, (int) $vendor_id, (string) $status, (string) $status
			),
			ARRAY_A
		);
	}

	/**
	 * Ledger rows for reports.
	 *
	 * @param int    $vendor_id 0 = everyone.
	 * @param string $since     MySQL datetime, '' = all time.
	 * @return array
	 */
	public static function rows( $vendor_id = 0, $since = '' ) {
		global $wpdb;
		// One fixed query: a 0 / '' filter matches every row, so nothing is ever assembled from pieces.
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status <> 'void' AND ( %d = 0 OR vendor_id = %d ) AND ( %s = '' OR created_at >= %s ) ORDER BY id DESC LIMIT 5000",
				self::table( 'ledger' ), (int) $vendor_id, (int) $vendor_id, (string) $since, (string) $since
			),
			ARRAY_A
		);
	}
}
