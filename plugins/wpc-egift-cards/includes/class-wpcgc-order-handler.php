<?php
defined( 'ABSPATH' ) || exit;

/**
 * Order-level gift card operations.
 */
class Wpcgc_Order_Handler {

	public static function init() {
		// Priority 5: must run BEFORE WooCommerce email notifications (priority 10)
		// so that "Gift Card Code" order item meta exists when the email is rendered.
		// Accept 2 args: ($order_id, $order) — we MUST modify the same $order object
		// that WC passes to the email hook, not a fresh wc_get_order() copy.
		add_action( 'woocommerce_payment_complete', [ __CLASS__, 'create_cards_from_order' ], 5 );
		add_action( 'woocommerce_order_status_processing', [ __CLASS__, 'create_cards_from_order' ], 5, 2 );
		add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'create_cards_from_order' ], 5, 2 );
		add_action( 'woocommerce_payment_complete', [ __CLASS__, 'debit_applied_cards' ], 20 );
		add_action( 'woocommerce_order_status_processing', [ __CLASS__, 'debit_applied_cards' ], 20 );
		add_action( 'woocommerce_order_status_on-hold', [ __CLASS__, 'debit_applied_cards' ], 20 );
		// Orders may jump straight to completed (virtual products, manual status change, custom gateways).
		add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'debit_applied_cards' ], 20 );

		// Tag gift card fee items with their card ID (independent of translated fee names).
		add_action( 'woocommerce_checkout_create_order_fee_item', [ __CLASS__, 'tag_gift_card_fee_item' ], 10, 3 );
		add_action( 'woocommerce_order_refunded', [ __CLASS__, 'handle_refund' ], 10, 2 );
		add_action( 'woocommerce_order_status_cancelled', [ __CLASS__, 'handle_cancel' ] );
		add_action( 'woocommerce_order_status_failed', [ __CLASS__, 'handle_cancel' ] );
		add_action( 'woocommerce_checkout_order_processed', [ __CLASS__, 'store_applied_cards_meta' ], 10, 3 );
		// Checkout block (Store API) does not fire woocommerce_checkout_order_processed.
		add_action( 'woocommerce_store_api_checkout_order_processed', [ __CLASS__, 'store_applied_cards_meta_store_api' ] );
		add_action( 'woocommerce_thankyou', [ __CLASS__, 'clear_session' ] );

		// Save gift card data to order item meta
		add_action( 'woocommerce_checkout_create_order_line_item', [ __CLASS__, 'save_order_item_meta' ], 10, 4 );

		// Hide internal meta keys from admin order display
		add_filter( 'woocommerce_hidden_order_itemmeta', [ __CLASS__, 'hidden_order_itemmeta' ] );
	}

	/**
	 * Save wpcgc cart data into order item meta.
	 * - '_wpcgc_data' (hidden): used internally for card creation.
	 * - Visible meta keys: displayed on thank you page, admin order, and emails.
	 */
	public static function save_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['wpcgc_data'] ) ) {
			return;
		}

		$gc = $values['wpcgc_data'];

		// Internal serialized data for card creation
		$item->add_meta_data( '_wpcgc_data', $gc );

		// Visible meta for display on thankyou, admin order, and emails
		$item->add_meta_data( __( 'Gift Card Amount', 'wpc-egift-cards' ), wc_price( $gc['amount'] ) );

		if ( ! empty( $gc['recipient_name'] ) ) {
			$item->add_meta_data( __( 'To', 'wpc-egift-cards' ), sanitize_text_field( $gc['recipient_name'] ) );
		}

		$item->add_meta_data( __( 'Recipient Email', 'wpc-egift-cards' ), sanitize_email( $gc['recipient_email'] ) );

		if ( ! empty( $gc['message'] ) ) {
			$item->add_meta_data( __( 'Message', 'wpc-egift-cards' ), sanitize_textarea_field( $gc['message'] ) );
		}

		if ( ! empty( $gc['delivery_date'] ) ) {
			$item->add_meta_data( __( 'Delivery Date', 'wpc-egift-cards' ), sanitize_text_field( $gc['delivery_date'] ) );
		}
	}

	/**
	 * Create gift cards from purchased gift card products.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order object (passed by status change hooks).
	 */
	public static function create_cards_from_order( $order_id, $order = null ) {
		// Use the passed $order if available (same instance WC passes to email hooks)
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order ) {
			return;
		}

		// Step 1: Create cards (only once)
		if ( ! $order->get_meta( '_wpcgc_cards_created' ) ) {
			self::do_create_cards( $order );
		}

		// Step 2: Deliver any undelivered cards (retries on each status change)
		self::do_deliver_undelivered( $order );
	}

	/**
	 * Internal: create card records from order items.
	 */
	private static function do_create_cards( $order ) {
		$order_id = $order->get_id();
		$created  = false;

		foreach ( $order->get_items() as $item_id => $item ) {
			$product = $item->get_product();

			if ( ! $product ) {
				continue;
			}

			if ( 'wpcgc_gift_card' !== $product->get_type() ) {
				continue;
			}

			$gc_data = $item->get_meta( '_wpcgc_data' );

			// Fallback: _wpcgc_data may be empty if session was lost
			if ( empty( $gc_data ) || ! is_array( $gc_data ) ) {
				$gc_data = [];
			}

			$amount  = floatval( $gc_data['amount'] ?? $item->get_total() );
			$expires = get_post_meta( $product->get_id(), '_wpcgc_expires_days', true );

			// If no recipient email in gc_data, use buyer's email as fallback
			$recipient_email = ! empty( $gc_data['recipient_email'] )
				? sanitize_email( $gc_data['recipient_email'] )
				: $order->get_billing_email();

			$card_data = [
				'product_id'       => $product->get_id(),
				'order_id'         => $order_id,
				'order_item_id'    => $item_id,
				'initial_balance'  => $amount,
				'currency'         => $order->get_currency(),
				'sender_name'      => ! empty( $gc_data['sender_name'] ) ? sanitize_text_field( $gc_data['sender_name'] ) : $order->get_formatted_billing_full_name(),
				'sender_email'     => $order->get_billing_email(),
				'recipient_name'   => sanitize_text_field( $gc_data['recipient_name'] ?? '' ),
				'recipient_email'  => $recipient_email,
				'personal_message' => sanitize_textarea_field( $gc_data['message'] ?? '' ),
				'image_id'         => absint( $gc_data['image_id'] ?? 0 ),
				'individual_use'   => get_post_meta( $product->get_id(), '_wpcgc_individual_use', true ) === 'yes' ? 1 : 0,
				'expires_at'       => $expires ? gmdate( 'Y-m-d H:i:s', strtotime( "+{$expires} days" ) ) : null,
			];

			// Scheduled delivery
			if ( ! empty( $gc_data['delivery_date'] ) && strtotime( $gc_data['delivery_date'] ) > time() ) {
				$card_data['delivery_date'] = gmdate( 'Y-m-d H:i:s', strtotime( $gc_data['delivery_date'] ) );
			}

			$card_id = Wpcgc_Card_Manager::create( $card_data );

			if ( $card_id ) {
				$item->add_meta_data( '_wpcgc_card_id', $card_id, true );

				// Add visible gift card code to order item meta
				// Use $item->add_meta_data() instead of wc_add_order_item_meta()
				// to update the in-memory object — WC passes the same $order to email hooks
				$card = Wpcgc_Card_Manager::get( $card_id );
				$formatted_code = Wpcgc_Card_Manager::format_code( $card->code );
				$item->add_meta_data( __( 'Gift Card Code', 'wpc-egift-cards' ), $formatted_code, true );
				$item->save_meta_data();

				$order->add_order_note( sprintf(
					/* translators: 1: gift card code, 2: card amount, 3: recipient email */
					__( 'Gift card %1$s created — %2$s for %3$s', 'wpc-egift-cards' ),
					$formatted_code,
					wc_price( $amount ),
					$card->recipient_email ?: 'N/A'
				) );
				$created = true;
			}
		}

		if ( $created ) {
			$order->update_meta_data( '_wpcgc_cards_created', 'yes' );
			$order->save();
			Wpcgc_Analytics::invalidate();
		}
	}

	/**
	 * Internal: deliver any cards from this order that haven't been delivered yet.
	 * Skips cards with a future scheduled delivery_date.
	 */
	private static function do_deliver_undelivered( $order ) {
		$cards = Wpcgc_Card_Manager::get_by_order( $order->get_id() );

		if ( empty( $cards ) ) {
			return;
		}

		foreach ( $cards as $card ) {
			// Already delivered
			if ( ! empty( $card->delivered_at ) ) {
				continue;
			}

			// Has a future scheduled date — let cron handle it
			if ( ! empty( $card->delivery_date ) && strtotime( $card->delivery_date ) > time() ) {
				continue;
			}

			// No recipient email — nothing to send
			if ( empty( $card->recipient_email ) ) {
				continue;
			}

			$sent = Wpcgc_Delivery_Engine::deliver( $card->id );

			if ( $sent ) {
				$order->add_order_note( sprintf(
					/* translators: 1: gift card code, 2: recipient email */
					__( 'Gift card %1$s email sent to %2$s.', 'wpc-egift-cards' ),
					Wpcgc_Card_Manager::format_code( $card->code ),
					$card->recipient_email
				) );
			} else {
				$order->add_order_note( sprintf(
					/* translators: 1: gift card code, 2: recipient email */
					__( 'Failed to send gift card %1$s email to %2$s.', 'wpc-egift-cards' ),
					Wpcgc_Card_Manager::format_code( $card->code ),
					$card->recipient_email
				) );
			}
		}
	}

	/**
	 * Store applied gift cards on the order when it is created by the Checkout block (Store API).
	 *
	 * @param WC_Order $order Order object.
	 */
	public static function store_applied_cards_meta_store_api( $order ) {
		if ( $order instanceof WC_Order ) {
			self::store_applied_cards_meta( $order->get_id(), [], $order );
		}
	}

	public static function store_applied_cards_meta( $order_id, $posted_data, $order ) {
		$applied = Wpcgc_Cart_Handler::get_applied_cards();
		if ( ! empty( $applied ) ) {
			$order->update_meta_data( '_wpcgc_applied_cards', $applied );
			$order->save();
		}
	}

	/**
	 * Store the gift card ID on gift card fee items at order creation.
	 *
	 * @param WC_Order_Item_Fee $item    Order fee item.
	 * @param string            $fee_key Fee key.
	 * @param object            $fee     Cart fee object.
	 */
	public static function tag_gift_card_fee_item( $item, $fee_key, $fee ) {
		$card_id = Wpcgc_Cart_Handler::get_fee_card_id( isset( $fee->name ) ? $fee->name : '' );

		if ( $card_id ) {
			$item->add_meta_data( '_wpcgc_card_id', $card_id, true );
		}
	}

	/**
	 * Debit applied gift cards.
	 *
	 * Runs on checkout (on-hold, processing) and payment_complete.
	 * The _wpcgc_cards_debited guard prevents double-debiting.
	 */
	public static function debit_applied_cards( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_wpcgc_cards_debited' ) ) {
			return;
		}

		$applied = $order->get_meta( '_wpcgc_applied_cards' );
		if ( empty( $applied ) || ! is_array( $applied ) ) {
			return;
		}

		foreach ( $order->get_fees() as $fee ) {
			$fee_card_id = (int) $fee->get_meta( '_wpcgc_card_id' );

			// Preferred path: the fee is tagged with the card it belongs to.
			if ( $fee_card_id ) {
				$fee_total = abs( floatval( $fee->get_total() ) );
				$card      = Wpcgc_Card_Manager::get( $fee_card_id );

				if ( $fee_total <= 0 ) {
					continue;
				}

				$debit = $card ? min( $card->current_balance, $fee_total ) : 0;
				/* translators: %s: order number */
				$result = $debit > 0
					? Wpcgc_Balance_Engine::debit( $fee_card_id, $debit, $order_id, sprintf( __( 'Order #%s', 'wpc-egift-cards' ), $order->get_order_number() ) )
					: new WP_Error( 'debit_failed', __( 'Insufficient balance or card is not active.', 'wpc-egift-cards' ) );

				if ( ! is_wp_error( $result ) ) {
					/* translators: 1: debit amount, 2: gift card code */
					$order->add_order_note( sprintf( __( 'Debited %1$s from gift card %2$s.', 'wpc-egift-cards' ), wc_price( $debit ), Wpcgc_Card_Manager::format_code( $card->code ) ) );
				} else {
					/* translators: 1: fee amount, 2: gift card ID, 3: error message */
					$order->add_order_note( sprintf( __( 'Could not debit %1$s from gift card #%2$s: %3$s', 'wpc-egift-cards' ), wc_price( $fee_total ), $fee_card_id, $result->get_error_message() ) );
				}
				continue;
			}

			// Legacy path (orders created before fee tagging): match by fee name.
			if ( strpos( $fee->get_name(), __( 'Gift Card', 'wpc-egift-cards' ) ) === false ) {
				continue;
			}
			$fee_total = abs( floatval( $fee->get_total() ) );

			foreach ( $applied as $code => $card_id ) {
				if ( $fee_total <= 0 ) {
					break;
				}
				$card = Wpcgc_Card_Manager::get( $card_id );
				if ( ! $card || 'active' !== $card->status ) {
					continue;
				}
				$debit = min( $card->current_balance, $fee_total );
				/* translators: %s: order number */
				$result = Wpcgc_Balance_Engine::debit( $card_id, $debit, $order_id, sprintf( __( 'Order #%s', 'wpc-egift-cards' ), $order->get_order_number() ) );
				if ( ! is_wp_error( $result ) ) {
					$fee_total -= $debit;
					/* translators: 1: debit amount, 2: gift card code */
					$order->add_order_note( sprintf( __( 'Debited %1$s from gift card %2$s.', 'wpc-egift-cards' ), wc_price( $debit ), Wpcgc_Card_Manager::format_code( $code ) ) );
				}
			}
		}

		$order->update_meta_data( '_wpcgc_cards_debited', 'yes' );
		$order->save();
		Wpcgc_Analytics::invalidate();
	}

	/**
	 * Reverse gift card debits on partial/full refund.
	 *
	 * Credits back proportionally to each card that was debited.
	 */
	public static function handle_refund( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );

		if ( ! $order || ! $refund ) {
			return;
		}

		$applied = $order->get_meta( '_wpcgc_applied_cards' );

		if ( empty( $applied ) || ! is_array( $applied ) ) {
			return;
		}

		$refund_amount = abs( $refund->get_total() );

		if ( $refund_amount <= 0 ) {
			return;
		}

		// Get the debit amounts from transactions for this order
		$debits = self::get_order_debits( $order_id, $applied );

		if ( empty( $debits ) ) {
			return;
		}

		$total_debited = array_sum( $debits );

		if ( $total_debited <= 0 ) {
			return;
		}

		// Credit back proportionally
		$remaining = $refund_amount;

		foreach ( $debits as $card_id => $debited ) {
			if ( $remaining <= 0 ) {
				break;
			}

			// Proportion: if refund is partial, credit proportionally
			$credit = min( $debited, $remaining );

			if ( $credit > 0 ) {
				Wpcgc_Balance_Engine::credit(
					$card_id,
					$credit,
					'refund',
					$order_id,
					/* translators: %s: order number */
					sprintf( __( 'Refund from Order #%s', 'wpc-egift-cards' ), $order->get_order_number() )
				);

				$code = array_search( $card_id, $applied, true );
				$order->add_order_note(
					sprintf(
						/* translators: 1: refund amount, 2: gift card code */
						__( 'Refunded %1$s to gift card %2$s.', 'wpc-egift-cards' ),
						wc_price( $credit ),
						$code ? Wpcgc_Card_Manager::format_code( $code ) : '#' . $card_id
					)
				);

				$remaining -= $credit;
			}
		}

		Wpcgc_Analytics::invalidate();
	}

	/**
	 * Reverse all gift card debits when order is cancelled.
	 */
	public static function handle_cancel( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		// Prevent double-refund
		if ( $order->get_meta( '_wpcgc_gc_refunded' ) ) {
			return;
		}

		$applied = $order->get_meta( '_wpcgc_applied_cards' );

		if ( empty( $applied ) || ! is_array( $applied ) ) {
			return;
		}

		$debits = self::get_order_debits( $order_id, $applied );

		foreach ( $debits as $card_id => $debited ) {
			if ( $debited <= 0 ) {
				continue;
			}

			Wpcgc_Balance_Engine::credit(
				$card_id,
				$debited,
				'refund',
				$order_id,
				/* translators: %s: order number */
				sprintf( __( 'Order #%s cancelled', 'wpc-egift-cards' ), $order->get_order_number() )
			);

			$code = array_search( $card_id, $applied, true );
			$order->add_order_note(
				sprintf(
					/* translators: 1: refund amount, 2: gift card code */
					__( 'Refunded %1$s to gift card %2$s (order cancelled).', 'wpc-egift-cards' ),
					wc_price( $debited ),
					$code ? Wpcgc_Card_Manager::format_code( $code ) : '#' . $card_id
				)
			);
		}

		$order->update_meta_data( '_wpcgc_gc_refunded', 'yes' );
		$order->save();
		Wpcgc_Analytics::invalidate();
	}

	/**
	 * Get total debit amounts per card for a given order from transaction history.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $applied  Applied cards map [ code => card_id ].
	 *
	 * @return array [ card_id => total_debited ]
	 */
	private static function get_order_debits( $order_id, $applied ) {
		global $wpdb;

		$table    = Wpcgc_Install::transactions_table();
		$card_ids = array_values( $applied );

		if ( empty( $card_ids ) ) {
			return [];
		}

		$placeholders = implode( ',', array_fill( 0, count( $card_ids ), '%d' ) );

		// Get net debits (debit - already refunded) per card for this order
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query.
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT card_id,
			        SUM( CASE WHEN type = 'debit' THEN amount ELSE 0 END )
			      - SUM( CASE WHEN type = 'refund' THEN amount ELSE 0 END ) AS net_debit
			 FROM {$table}
			 WHERE card_id IN ({$placeholders})
			   AND order_id = %d
			   AND type IN ('debit', 'refund')
			 GROUP BY card_id",
			...array_merge( $card_ids, [ $order_id ] )
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$debits = [];

		foreach ( $results as $row ) {
			$net = floatval( $row->net_debit );

			if ( $net > 0 ) {
				$debits[ (int) $row->card_id ] = $net;
			}
		}

		return $debits;
	}

	public static function clear_session( $order_id ) {
		Wpcgc_Cart_Handler::clear_applied_cards();
	}

	/**
	 * Hide internal meta keys from admin order item display.
	 *
	 * @param array $hidden Existing hidden meta keys.
	 *
	 * @return array
	 */
	public static function hidden_order_itemmeta( $hidden ) {
		$hidden[] = '_wpcgc_card_id';
		$hidden[] = '_wpcgc_data';

		return $hidden;
	}
}
