<?php
defined( 'ABSPATH' ) || exit;

/**
 * Gift Card CRUD operations and code generation.
 */
class Wpcgc_Card_Manager {

	/**
	 * Generate a cryptographically secure, unique gift card code.
	 *
	 * @param int    $length Number of alphanumeric characters (before formatting).
	 * @param string $format 'grouped' for XXXX-XXXX-XXXX or 'plain' for continuous.
	 *
	 * @return string
	 */
	public static function generate_code( $length = 12, $format = 'grouped' ) {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // No 0/O/1/I to avoid confusion
		$code  = '';

		$bytes = random_bytes( $length );
		for ( $i = 0; $i < $length; $i ++ ) {
			$code .= $chars[ ord( $bytes[ $i ] ) % strlen( $chars ) ];
		}

		$code = apply_filters( 'wpcgc_generate_code', $code, $length, $format );

		if ( 'grouped' === $format && $length >= 8 ) {
			$code = implode( '-', str_split( $code, 4 ) );
		}

		// Ensure uniqueness
		if ( self::get_by_code( preg_replace( '/[^A-Z0-9]/', '', $code ) ) ) {
			return self::generate_code( $length, $format );
		}

		return $code;
	}

	/**
	 * Create a new gift card.
	 *
	 * @param array $data Card data.
	 *
	 * @return int|false Card ID or false on failure.
	 */
	public static function create( $data ) {
		global $wpdb;

		$defaults = [
			'code'             => self::generate_code(),
			'product_id'       => 0,
			'order_id'         => 0,
			'order_item_id'    => 0,
			'initial_balance'  => 0,
			'current_balance'  => 0,
			'currency'         => get_woocommerce_currency(),
			'status'           => 'active',
			'sender_name'      => '',
			'sender_email'     => '',
			'recipient_name'   => '',
			'recipient_email'  => '',
			'personal_message' => '',
			'image_id'         => null,
			'individual_use'   => 0,
			'delivery_date'    => null,
			'delivered_at'     => null,
			'expires_at'       => null,
		];

		$data = wp_parse_args( $data, $defaults );

		// Ensure balance consistency
		if ( $data['current_balance'] <= 0 ) {
			$data['current_balance'] = $data['initial_balance'];
		}

		$table = Wpcgc_Install::cards_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$result = $wpdb->insert( $table, [
			'code'             => sanitize_text_field( preg_replace( '/[^A-Z0-9]/', '', strtoupper( $data['code'] ) ) ),
			'product_id'       => absint( $data['product_id'] ),
			'order_id'         => absint( $data['order_id'] ),
			'order_item_id'    => absint( $data['order_item_id'] ),
			'initial_balance'  => floatval( $data['initial_balance'] ),
			'current_balance'  => floatval( $data['current_balance'] ),
			'currency'         => sanitize_text_field( $data['currency'] ),
			'status'           => sanitize_key( $data['status'] ),
			'sender_name'      => sanitize_text_field( $data['sender_name'] ),
			'sender_email'     => sanitize_email( $data['sender_email'] ),
			'recipient_name'   => sanitize_text_field( $data['recipient_name'] ),
			'recipient_email'  => sanitize_email( $data['recipient_email'] ),
			'personal_message' => sanitize_textarea_field( $data['personal_message'] ),
			'image_id'         => $data['image_id'] ? absint( $data['image_id'] ) : null,
			'individual_use'   => absint( $data['individual_use'] ),
			'delivery_date'    => $data['delivery_date'],
			'delivered_at'     => $data['delivered_at'],
			'expires_at'       => $data['expires_at'],
		], [
			'%s', '%d', '%d', '%d',
			'%f', '%f', '%s', '%s',
			'%s', '%s', '%s', '%s',
			'%s', '%d', '%d',
			'%s', '%s', '%s',
		] );

		if ( false === $result ) {
			wc_get_logger()->error( 'Card_Manager::create() — DB insert failed: ' . $wpdb->last_error, [ 'source' => 'wpcgc' ] );
			return false;
		}

		$card_id = $wpdb->insert_id;

		// Log initial credit transaction
		Wpcgc_Balance_Engine::log_transaction( $card_id, [
			'type'          => 'credit',
			'amount'        => floatval( $data['initial_balance'] ),
			'balance_after' => floatval( $data['current_balance'] ),
			'order_id'      => absint( $data['order_id'] ),
			'note'          => __( 'Gift card created.', 'wpc-egift-cards' ),
		] );

		do_action( 'wpcgc_card_created', $card_id, $data );

		return $card_id;
	}

	/**
	 * Get a gift card by ID.
	 *
	 * @param int $card_id Card ID.
	 *
	 * @return object|null
	 */
	public static function get( $card_id ) {
		global $wpdb;

		$table = Wpcgc_Install::cards_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$card_id
		) );
	}

	/**
	 * Get a gift card by code (stripped of dashes).
	 *
	 * @param string $code Gift card code.
	 *
	 * @return object|null
	 */
	public static function get_by_code( $code ) {
		global $wpdb;

		$code  = preg_replace( '/[^A-Z0-9]/i', '', strtoupper( trim( $code ) ) );

		// Strip the configured prefix so user can enter code with or without it
		$settings = get_option( 'wpcgc_settings', [] );
		$prefix   = $settings['code_prefix'] ?? '';

		if ( $prefix && strpos( $code, $prefix ) === 0 ) {
			$code = substr( $code, strlen( $prefix ) );
		}

		$table = Wpcgc_Install::cards_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE code = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$code
		) );
	}

	/**
	 * Update a gift card.
	 *
	 * @param int   $card_id Card ID.
	 * @param array $data    Data to update.
	 *
	 * @return bool
	 */
	public static function update( $card_id, $data ) {
		global $wpdb;

		$table  = Wpcgc_Install::cards_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$result = $wpdb->update( $table, $data, [ 'id' => $card_id ] );

		return false !== $result;
	}

	/**
	 * Set a card status.
	 *
	 * @param int    $card_id Card ID.
	 * @param string $status  New status.
	 *
	 * @return bool
	 */
	public static function set_status( $card_id, $status ) {
		$valid = [ 'active', 'disabled', 'expired', 'depleted' ];

		if ( ! in_array( $status, $valid, true ) ) {
			return false;
		}

		$result = self::update( $card_id, [ 'status' => $status ] );

		if ( $result ) {
			do_action( 'wpcgc_card_status_changed', $card_id, $status );

			if ( 'disabled' === $status ) {
				do_action( 'wpcgc_card_disabled', $card_id );
			} elseif ( 'expired' === $status ) {
				do_action( 'wpcgc_card_expired', $card_id );
			}
		}

		return $result;
	}

	/**
	 * Format a gift card code for display.
	 *
	 * Respects code_format (grouped/plain) and code_prefix from settings.
	 * - Grouped: PREFIX-XXXX-XXXX-XXXX
	 * - Plain:   PREFIXXXXXXXXXXX
	 *
	 * @param string $code Raw code.
	 *
	 * @return string
	 */
	public static function format_code( $code ) {
		$code = preg_replace( '/[^A-Z0-9]/i', '', strtoupper( $code ) );

		$settings = get_option( 'wpcgc_settings', [] );
		$format   = $settings['code_format'] ?? 'grouped';
		$prefix   = $settings['code_prefix'] ?? '';

		if ( 'plain' === $format ) {
			return $prefix . $code;
		}

		// Grouped: split into 4-char segments
		$grouped = implode( '-', str_split( $code, 4 ) );

		if ( $prefix ) {
			return $prefix . '-' . $grouped;
		}

		return $grouped;
	}

	/**
	 * Query gift cards with filters.
	 *
	 * @param array $args Query arguments.
	 *
	 * @return array [ 'cards' => array, 'total' => int ]
	 */
	public static function query( $args = [] ) {
		global $wpdb;

		$defaults = [
			'status'   => '',
			'search'   => '',
			'per_page' => 20,
			'page'     => 1,
			'orderby'  => 'created_at',
			'order'    => 'DESC',
		];

		$args  = wp_parse_args( $args, $defaults );
		$table = Wpcgc_Install::cards_table();
		$where = [ '1=1' ];
		$vals  = [];

		if ( ! empty( $args['status'] ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(code LIKE %s OR recipient_email LIKE %s OR recipient_name LIKE %s OR sender_name LIKE %s)';
			$vals[]  = $like;
			$vals[]  = $like;
			$vals[]  = $like;
			$vals[]  = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$orderby   = sanitize_sql_orderby( $args['orderby'] . ' ' . $args['order'] ) ?: 'created_at DESC';
		$offset    = ( max( 1, $args['page'] ) - 1 ) * absint( $args['per_page'] );
		$limit     = absint( $args['per_page'] );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = ! empty( $vals )
			? $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) )
			: $wpdb->get_var( $count_sql );

		$select_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} LIMIT %d OFFSET %d";
		$query_vals = array_merge( $vals, [ $limit, $offset ] );
		$cards      = $wpdb->get_results( $wpdb->prepare( $select_sql, $query_vals ) );
		// phpcs:enable

		return [
			'cards' => $cards ?: [],
			'total' => (int) $total,
		];
	}

	/**
	 * Get cards by recipient email.
	 *
	 * @param string $email Recipient email.
	 *
	 * @return array
	 */
	public static function get_by_recipient( $email ) {
		global $wpdb;

		$table = Wpcgc_Install::cards_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE recipient_email = %s ORDER BY created_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			sanitize_email( $email )
		) );
	}

	/**
	 * Get cards purchased by a specific order.
	 *
	 * @param int $order_id WC Order ID.
	 *
	 * @return array
	 */
	public static function get_by_order( $order_id ) {
		global $wpdb;

		$table = Wpcgc_Install::cards_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} WHERE order_id = %d ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$order_id
		) );
	}

	/**
	 * Bulk generate gift card codes (admin use).
	 *
	 * @param int    $count   Number of codes.
	 * @param float  $amount         Balance for each card.
	 * @param string $expires        Expiration datetime or empty.
	 * @param int    $individual_use Whether the card is individual use only.
	 *
	 * @return array Array of created card IDs.
	 */
	public static function bulk_generate( $count, $amount, $expires = '', $individual_use = 0 ) {
		$ids = [];

		for ( $i = 0; $i < min( $count, 500 ); $i ++ ) {
			$card_id = self::create( [
				'initial_balance' => floatval( $amount ),
				'current_balance' => floatval( $amount ),
				'expires_at'      => $expires ?: null,
				'individual_use'  => $individual_use ? 1 : 0,
				'status'          => 'active',
			] );

			if ( $card_id ) {
				$ids[] = $card_id;
			}
		}

		return $ids;
	}
}
