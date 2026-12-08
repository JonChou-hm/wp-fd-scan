<?php
/**
 * The store's signature on a receipt: its word that an offer became a paid order.
 *
 *   POST /wp-json/open-network/v1/receipts
 *   {"receipt": {...}, "proof": {...}, "order": 123, "order_key": "wc_order_...", "buyer_key": "...", "buyer_sig": "..."}
 *   → {"store_sig": "...", "id": "<the offer's id>"}
 *
 * The buyer's agent sends the receipt it signed, the offer's proof, and the order it placed (the order's key is in
 * the buyer's order confirmation, so only the buyer has it). The store signs only when the order is really there:
 * paid, placed after the offer, with that product at that price. One receipt for each product of an order.
 * The agent then sends the receipt with both signatures to the network (docs/DEALS.md of the network).
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Receipts {

	const META = '_opnet_receipts';

	/** Receipts one caller may send in one minute (Opnet_Limit). */
	const PER_MINUTE = 20;

	public static function routes() {
		register_rest_route(
			OPNET_REST,
			'/receipts',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'answer' ),
				// Public on purpose: the buyer's agent has no login here. Only the order's own key, which only the buyer
				// has, and both signatures let it through, and the answer holds only the store's signature.
				'permission_callback' => '__return_true',
				// WordPress checks these before the callback. The receipt and the proof are not changed: they are signed.
				'args'                => array(
					'receipt'   => array(
						'type'     => 'object',
						'required' => true,
					),
					'proof'     => array(
						'type'     => 'object',
						'required' => true,
					),
					'order'     => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'order_key' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 100,
					),
					'buyer_key' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 100,
					),
					'buyer_sig' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 200,
					),
				),
			)
		);
	}

	/**
	 * @param string $message Why not.
	 * @param int    $status  HTTP status.
	 */
	private static function no( $message, $status = 422 ) {
		return new WP_Error( 'opnet_receipt', $message, array( 'status' => $status ) );
	}

	/**
	 * @param mixed    $value  A decoded JSON value.
	 * @param string[] $fields The only keys it may have.
	 */
	private static function has_only( $value, array $fields ) {
		if ( ! is_array( $value ) || count( $value ) !== count( $fields ) ) {
			return false;
		}
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param string $address A product's page.
	 */
	private static function page( $address ) {
		return untrailingslashit( strtolower( (string) strtok( (string) $address, '?#' ) ) );
	}

	/**
	 * @param WP_REST_Request $req The receipt to sign.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function answer( WP_REST_Request $req ) {
		$s    = Opnet_Settings::get();
		$keys = $s['sign'] && $s['listed'] ? Opnet_Sign::keys( true ) : null;
		if ( ! $keys ) {
			return self::no( 'This store does not sign receipts.', 404 );
		}
		if ( Opnet_Limit::reached( 'receipts', self::PER_MINUTE ) ) {
			return self::no( 'Too many receipts in this minute. Send it again in a minute.', 429 );
		}
		$body    = $req->get_json_params();
		$receipt = is_array( $body ) ? ( $body['receipt'] ?? null ) : null;
		$proof   = is_array( $body ) ? ( $body['proof'] ?? null ) : null;
		$doc     = is_array( $proof ) ? ( $proof['doc'] ?? null ) : null;

		if ( ! self::has_only( $receipt, array( 'v', 'type', 'offer', 'store', 'price', 'currency', 'at' ) ) || 1 !== $receipt['v'] || 'receipt' !== $receipt['type'] ) {
			return self::no( 'Send {"receipt", "proof", "order", "order_key", "buyer_key", "buyer_sig"}; the receipt has v, type, offer, store, price, currency and at.' );
		}
		if ( ! self::has_only( $doc, array( 'v', 'type', 'store', 'title', 'price', 'currency', 'in_stock', 'url', 'request', 'issued', 'expires' ) ) || 'offer' !== $doc['type'] ) {
			return self::no( 'The proof does not hold an offer.' );
		}
		$store = Opnet_Settings::domain();
		if ( $doc['store'] !== $store || $receipt['store'] !== $store ) {
			return self::no( 'The offer is another store\'s.' );
		}
		if ( $receipt['offer'] !== Opnet_Sign::id( $doc ) ) {
			return self::no( 'The receipt names another offer.' );
		}
		if ( ! ( is_int( $receipt['price'] ) || is_float( $receipt['price'] ) ) || Opnet_Sign::canonical( $receipt['price'] ) !== Opnet_Sign::canonical( $doc['price'] ) || $receipt['currency'] !== $doc['currency'] ) {
			return self::no( 'The receipt\'s price or currency is not the offer\'s.' );
		}
		// The store's own offers are checked here. An offer the network witnessed is checked by the network, with
		// its own key, when the receipt reaches it.
		$by = $proof['by'] ?? '';
		if ( 'store' === $by ) {
			if ( ! Opnet_Sign::verify( $doc, $proof['sig'] ?? '', $keys['public'] ) ) {
				return self::no( 'The offer was not signed by this store.' );
			}
		} elseif ( 'network' !== $by ) {
			return self::no( 'The proof is signed by nobody the store knows.' );
		}
		$buyer_key = $body['buyer_key'] ?? '';
		if ( $buyer_key === $keys['public'] || ! Opnet_Sign::verify( $receipt, $body['buyer_sig'] ?? '', $buyer_key ) ) {
			return self::no( 'The buyer\'s signature does not match the buyer\'s key.' );
		}

		$order = isset( $body['order'] ) && is_numeric( $body['order'] ) ? wc_get_order( (int) $body['order'] ) : false;
		$key   = isset( $body['order_key'] ) && is_string( $body['order_key'] ) ? $body['order_key'] : '';
		if ( ! $order instanceof WC_Order || '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			return self::no( 'There is no such order with that key.' );
		}
		if ( ! $order->is_paid() ) {
			return self::no( 'The order is not paid yet.' );
		}
		$created = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
		$issued  = strtotime( (string) $doc['issued'] );
		$at      = strtotime( (string) $receipt['at'] );
		if ( ! $issued || $created < $issued - MINUTE_IN_SECONDS ) {
			return self::no( 'The order was placed before the offer was made.' );
		}
		if ( ! $at || $at < $created - 5 * MINUTE_IN_SECONDS || $at > time() + 5 * MINUTE_IN_SECONDS ) {
			return self::no( 'The receipt\'s time is not the order\'s.' );
		}
		if ( strtoupper( (string) $order->get_currency() ) !== $receipt['currency'] ) {
			return self::no( 'The order was paid in another currency.' );
		}

		// The product of the offer must be in the order, at the offer's price for one piece.
		$product_id = 0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product || self::page( get_permalink( $item->get_product_id() ) ) !== self::page( $doc['url'] ) ) {
				continue;
			}
			$with_tax    = (float) $order->get_item_subtotal( $item, true, true );
			$without_tax = (float) $order->get_item_subtotal( $item, false, true );
			if ( abs( $with_tax - (float) $receipt['price'] ) < 0.006 || abs( $without_tax - (float) $receipt['price'] ) < 0.006 ) {
				$product_id = (int) $item->get_product_id();
				break;
			}
		}
		if ( ! $product_id ) {
			return self::no( 'The order does not hold the offer\'s product at the offer\'s price.' );
		}

		// One receipt for each product of an order. The same receipt sent again gets the same signature.
		$signed = $order->get_meta( self::META );
		$signed = is_array( $signed ) ? $signed : array();
		$print  = md5( Opnet_Sign::canonical( $receipt ) );
		if ( isset( $signed[ $product_id ] ) ) {
			if ( $signed[ $product_id ]['print'] !== $print ) {
				return self::no( 'This order already has a receipt for this product.' );
			}
			return new WP_REST_Response(
				array(
					'store_sig' => $signed[ $product_id ]['sig'],
					'id'        => $receipt['offer'],
				),
				200
			);
		}
		$signature = Opnet_Sign::sign( $receipt );
		if ( '' === $signature ) {
			return self::no( 'The store could not sign.', 500 );
		}
		$signed[ $product_id ] = array(
			'print' => $print,
			'sig'   => $signature,
		);
		$order->update_meta_data( self::META, $signed );
		$order->add_order_note( __( '0cean: the store signed a receipt for this order. It says an AI agent\'s offer became this purchase.', '0cean-for-woocommerce' ) );
		$order->save();
		Opnet_Settings::count( 'receipts' );

		return new WP_REST_Response(
			array(
				'store_sig' => $signature,
				'id'        => $receipt['offer'],
			),
			200
		);
	}
}
