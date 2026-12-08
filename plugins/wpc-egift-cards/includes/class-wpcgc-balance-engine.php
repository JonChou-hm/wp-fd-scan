<?php
defined( 'ABSPATH' ) || exit;

/**
 * Atomic balance operations for gift cards.
 * All balance changes MUST go through this class to ensure data integrity.
 */
class Wpcgc_Balance_Engine {

	/**
	 * Debit (subtract) an amount from a gift card. Uses atomic SQL.
	 *
	 * @param int    $card_id  Card ID.
	 * @param float  $amount   Amount to debit.
	 * @param int    $order_id Associated order ID.
	 * @param string $note     Optional note.
	 *
	 * @return array|WP_Error [ 'balance_after' => float ] or WP_Error.
	 */
	public static function debit( $card_id, $amount, $order_id = 0, $note = '' ) {
		global $wpdb;

		$amount = abs( floatval( $amount ) );

		if ( $amount <= 0 ) {
			return new WP_Error( 'invalid_amount', __( 'Debit amount must be greater than zero.', 'wpc-egift-cards' ) );
		}

		$table = Wpcgc_Install::cards_table();

		// Atomic debit — ensures balance never goes negative
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET current_balance = current_balance - %f, updated_at = %s WHERE id = %d AND current_balance >= %f AND status = 'active'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$amount,
			current_time( 'mysql', true ),
			$card_id,
			$amount
		) );

		if ( ! $affected ) {
			return new WP_Error( 'debit_failed', __( 'Insufficient balance or card is not active.', 'wpc-egift-cards' ) );
		}

		// Get updated balance
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$balance_after = $wpdb->get_var( $wpdb->prepare(
			"SELECT current_balance FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$card_id
		) );

		$balance_after = floatval( $balance_after );

		// Log transaction
		self::log_transaction( $card_id, [
			'type'          => 'debit',
			'amount'        => $amount,
			'balance_after' => $balance_after,
			'order_id'      => $order_id,
			'note'          => $note ?: __( 'Balance debited.', 'wpc-egift-cards' ),
		] );

		// Mark as depleted if balance is zero
		if ( $balance_after <= 0 ) {
			Wpcgc_Card_Manager::set_status( $card_id, 'depleted' );
		}

		do_action( 'wpcgc_card_redeemed', $card_id, $amount, $order_id );

		return [ 'balance_after' => $balance_after ];
	}

	/**
	 * Credit (add) an amount to a gift card. Used for refunds, adjustments, top-ups.
	 *
	 * @param int    $card_id  Card ID.
	 * @param float  $amount   Amount to credit.
	 * @param string $type     Transaction type: 'refund', 'adjustment', 'top_up', 'credit'.
	 * @param int    $order_id Associated order ID.
	 * @param string $note     Optional note.
	 *
	 * @return array|WP_Error [ 'balance_after' => float ] or WP_Error.
	 */
	public static function credit( $card_id, $amount, $type = 'credit', $order_id = 0, $note = '' ) {
		global $wpdb;

		$amount     = abs( floatval( $amount ) );
		$valid_types = [ 'credit', 'refund', 'adjustment', 'top_up' ];

		if ( $amount <= 0 ) {
			return new WP_Error( 'invalid_amount', __( 'Credit amount must be greater than zero.', 'wpc-egift-cards' ) );
		}

		if ( ! in_array( $type, $valid_types, true ) ) {
			$type = 'credit';
		}

		$table = Wpcgc_Install::cards_table();

		// Atomic credit
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$affected = $wpdb->query( $wpdb->prepare(
			"UPDATE {$table} SET current_balance = current_balance + %f, status = CASE WHEN status = 'depleted' THEN 'active' ELSE status END, updated_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$amount,
			current_time( 'mysql', true ),
			$card_id
		) );

		if ( ! $affected ) {
			return new WP_Error( 'credit_failed', __( 'Failed to credit gift card.', 'wpc-egift-cards' ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$balance_after = floatval( $wpdb->get_var( $wpdb->prepare(
			"SELECT current_balance FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$card_id
		) ) );

		self::log_transaction( $card_id, [
			'type'          => $type,
			'amount'        => $amount,
			'balance_after' => $balance_after,
			'order_id'      => $order_id,
			'note'          => $note ?: sprintf(
				/* translators: %s: transaction type */
				__( 'Balance %s.', 'wpc-egift-cards' ),
				$type
			),
		] );

		$old_balance = $balance_after - $amount;

		do_action( 'wpcgc_card_balance_adjusted', $card_id, $old_balance, $balance_after );

		if ( 'refund' === $type ) {
			do_action( 'wpcgc_card_refunded', $card_id, $amount, $order_id );
		}

		return [ 'balance_after' => $balance_after ];
	}

	/**
	 * Get current balance for a card.
	 *
	 * @param int $card_id Card ID.
	 *
	 * @return float
	 */
	public static function get_balance( $card_id ) {
		global $wpdb;

		$table = Wpcgc_Install::cards_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$balance = $wpdb->get_var( $wpdb->prepare(
			"SELECT current_balance FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$card_id
		) );

		return floatval( $balance );
	}

	/**
	 * Check if a card can be redeemed for a given amount.
	 *
	 * @param string $code   Gift card code.
	 * @param float  $amount Amount to check.
	 *
	 * @return true|WP_Error
	 */
	public static function can_redeem( $code, $amount = 0 ) {
		$card = Wpcgc_Card_Manager::get_by_code( $code );

		if ( ! $card ) {
			return new WP_Error( 'not_found', __( 'Gift card not found.', 'wpc-egift-cards' ) );
		}

		if ( 'active' !== $card->status ) {
			return new WP_Error( 'not_active', sprintf(
				/* translators: %s: card status */
				__( 'This gift card is %s.', 'wpc-egift-cards' ),
				$card->status
			) );
		}

		if ( $card->expires_at && strtotime( $card->expires_at ) < time() ) {
			Wpcgc_Card_Manager::set_status( $card->id, 'expired' );

			return new WP_Error( 'expired', __( 'This gift card has expired.', 'wpc-egift-cards' ) );
		}

		if ( $amount > 0 && $card->current_balance < $amount ) {
			return new WP_Error( 'insufficient_balance', sprintf(
				/* translators: %s: remaining balance */
				__( 'Insufficient balance. Remaining: %s', 'wpc-egift-cards' ),
				wc_price( $card->current_balance, [ 'currency' => $card->currency ] )
			) );
		}

		return apply_filters( 'wpcgc_card_can_redeem', true, $card->id, $amount );
	}

	/**
	 * Log a transaction in the transactions table.
	 *
	 * @param int   $card_id Card ID.
	 * @param array $data    Transaction data.
	 *
	 * @return int|false Transaction ID or false.
	 */
	public static function log_transaction( $card_id, $data = [] ) {
		global $wpdb;

		$table = Wpcgc_Install::transactions_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$result = $wpdb->insert( $table, [
			'card_id'      => absint( $card_id ),
			'order_id'     => absint( $data['order_id'] ?? 0 ),
			'type'         => sanitize_key( $data['type'] ?? 'debit' ),
			'amount'       => floatval( $data['amount'] ?? 0 ),
			'balance_after' => floatval( $data['balance_after'] ?? 0 ),
			'note'         => sanitize_text_field( $data['note'] ?? '' ),
			'created_by'   => get_current_user_id(),
		], [ '%d', '%d', '%s', '%f', '%f', '%s', '%d' ] );

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Get transactions for a card.
	 *
	 * @param int $card_id Card ID.
	 * @param int $limit   Max results.
	 *
	 * @return array
	 */
	public static function get_transactions( $card_id, $limit = 50 ) {
		global $wpdb;

		$table = Wpcgc_Install::transactions_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE card_id = %d ORDER BY created_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$card_id,
			$limit
		) );
	}
}
