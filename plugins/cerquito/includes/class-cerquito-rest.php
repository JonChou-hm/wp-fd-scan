<?php
/**
 * REST endpoints Cerquito calls on the store (namespace cerquito/v1). Every request must carry
 * the store secret's signature; there is no other way in, and no WooCommerce API key is involved.
 *
 *   GET  /wp-json/cerquito/v1/ping               connection check + proof of the secret
 *   GET  /wp-json/cerquito/v1/orders/{id}        one order that contains a Cerquito product
 *   GET  /wp-json/cerquito/v1/orders             recovery poll: Cerquito orders modified at/after ?modified_after=, oldest first (ids + status + time only)
 *   POST /wp-json/cerquito/v1/fulfillment        mark an order shipped, with its tracking number
 *   POST /wp-json/cerquito/v1/delivered          the parcel arrived: keep the order Completed, save the delivery date, add an order note, plugin >= 1.2.0
 *   POST /wp-json/cerquito/v1/products           create or update one Cerquito VARIABLE product (found by _cerquito_product_id), plugin >= 1.1.0
 *
 * Signed text: timestamp . "." . METHOD . "." . route . "." . rawBody, where route is the REST route
 * ("/cerquito/v1/fulfillment"), HMAC-SHA256 with the store secret, header X-Cerquito-Signature
 * ("sha256=" + hex) and X-Cerquito-Timestamp (unix seconds, 5 minutes of tolerance).
 *
 * @package Cerquito_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cerquito_REST {

	const NS        = 'cerquito/v1';
	const TOLERANCE = 300;

	/**
	 * The secret that verified the current request (the ping answers with a proof made from it).
	 *
	 * @var string
	 */
	private static $verified_secret = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => array( __CLASS__, 'authenticate' ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'list_orders' ),
				'permission_callback' => array( __CLASS__, 'authenticate' ),
			)
		);
		register_rest_route(
			self::NS,
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_order' ),
				'permission_callback' => array( __CLASS__, 'authenticate' ),
			)
		);
		register_rest_route(
			self::NS,
			'/products',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'publish_product' ),
				'permission_callback' => array( __CLASS__, 'authenticate' ),
			)
		);
		register_rest_route(
			self::NS,
			'/delivered',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'delivered' ),
				'permission_callback' => array( __CLASS__, 'authenticate' ),
			)
		);
		register_rest_route(
			self::NS,
			'/fulfillment',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'fulfillment' ),
				'permission_callback' => array( __CLASS__, 'authenticate' ),
			)
		);
	}

	/**
	 * A 401 error in the WordPress REST shape.
	 *
	 * @param string $code    Error code.
	 * @param string $message Translated message.
	 * @return WP_Error
	 */
	private static function unauthorized( $code, $message ) {
		return new WP_Error( $code, $message, array( 'status' => 401 ) );
	}

	/**
	 * Permission callback: verify the signature. Returns true or a 401.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function authenticate( $request ) {
		$secrets = Cerquito_Settings::secrets();
		if ( empty( $secrets ) ) {
			return self::unauthorized( 'cerquito_not_connected', __( 'This store is not connected to Cerquito.', 'cerquito' ) );
		}
		$bad       = self::unauthorized( 'cerquito_bad_signature', __( 'The signature is not valid.', 'cerquito' ) );
		$timestamp = (string) $request->get_header( 'x_cerquito_timestamp' );
		$signature = strtolower( (string) $request->get_header( 'x_cerquito_signature' ) );
		$signature = preg_replace( '/^sha256=/', '', $signature );
		if ( ! preg_match( '/^\d{1,12}$/', $timestamp ) || abs( time() - (int) $timestamp ) > self::TOLERANCE ) {
			return $bad;
		}
		if ( ! is_string( $signature ) || ! preg_match( '/^[0-9a-f]{64}$/', $signature ) ) {
			return $bad;
		}
		$store = strtolower( (string) $request->get_header( 'x_cerquito_store' ) );
		if ( '' !== $store && Cerquito_Settings::store_id() !== $store ) {
			return $bad;
		}
		$message = $timestamp . '.' . strtoupper( $request->get_method() ) . '.' . $request->get_route() . '.' . $request->get_body();
		foreach ( $secrets as $secret ) {
			if ( hash_equals( hash_hmac( 'sha256', $message, $secret ), $signature ) ) {
				self::$verified_secret = $secret;
				return true;
			}
		}
		return $bad;
	}

	/**
	 * GET /ping.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function ping( $request ) {
		$data  = array(
			'ok'             => true,
			'plugin_version' => CERQUITO_WC_VERSION,
			'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'wp_version'     => get_bloginfo( 'version' ),
			'store'          => Cerquito_Settings::store_id(),
			'time'           => time(),
		);
		$nonce = (string) $request->get_header( 'x_cerquito_nonce' );
		if ( '' !== self::$verified_secret && preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $nonce ) ) {
			$data['nonce'] = $nonce;
			$data['proof'] = hash_hmac( 'sha256', 'pong.' . $nonce . '.' . Cerquito_Settings::store_id(), self::$verified_secret );
		}
		return rest_ensure_response( $data );
	}

	/**
	 * Find an order that concerns Cerquito, or a 404.
	 *
	 * @param int $order_id Order id.
	 * @return WC_Order|WP_Error
	 */
	private static function cerquito_order( $order_id ) {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! ( $order instanceof WC_Order ) || ! Cerquito_Products::order_has_cerquito_items( $order ) ) {
			return new WP_Error( 'cerquito_order_not_found', __( 'Order not found.', 'cerquito' ), array( 'status' => 404 ) );
		}
		return $order;
	}

	/**
	 * GET /orders/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_order( $request ) {
		$order = self::cerquito_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return rest_ensure_response( Cerquito_Products::order_payload( $order ) );
	}

	/**
	 * GET /orders?modified_after=<ISO 8601>&limit=<1-200>: the recovery poll for webhooks that never arrived.
	 * Orders modified at or after the instant, OLDEST FIRST, only those that contain a Cerquito product, and only {id, status, date_modified_gmt}
	 * (Cerquito then re-reads each one through GET /orders/{id}, like for a webhook). `last_modified_gmt` is the modification time of the last order scanned
	 * (ours or not) and `has_more` says there are more after it, so the caller can move its window forward without page numbers.
	 * Read-only, signed like every route. UNVERIFIED: never executed against WooCommerce (orderby 'modified' and the '>=' date_modified filter are per the WC docs).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_orders( $request ) {
		$since = strtotime( (string) $request->get_param( 'modified_after' ) );
		if ( false === $since || $since < 0 ) {
			return new WP_Error( 'cerquito_bad_request', __( 'The request is not valid.', 'cerquito' ), array( 'status' => 400 ) );
		}
		$limit = (int) $request->get_param( 'limit' );
		$limit = $limit > 0 ? min( $limit, 200 ) : 100;

		$ids = wc_get_orders(
			array(
				'limit'         => $limit + 1,
				'orderby'       => 'modified',
				'order'         => 'ASC',
				'date_modified' => '>=' . (int) $since,
				'return'        => 'ids',
				'type'          => 'shop_order',
			)
		);
		$has_more = count( $ids ) > $limit;
		$ids      = array_slice( $ids, 0, $limit );

		$rows     = array();
		$last_gmt = null;
		foreach ( $ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! ( $order instanceof WC_Order ) ) {
				continue;
			}
			$modified = $order->get_date_modified();
			if ( ! $modified ) {
				continue;
			}
			$last_gmt = gmdate( 'Y-m-d\TH:i:s', $modified->getTimestamp() );
			if ( ! Cerquito_Products::order_has_cerquito_items( $order ) ) {
				continue;
			}
			$rows[] = array(
				'id'                => (int) $order->get_id(),
				'status'            => $order->get_status(),
				'date_modified_gmt' => $last_gmt,
			);
		}
		return rest_ensure_response(
			array(
				'orders'            => $rows,
				'has_more'          => $has_more,
				'last_modified_gmt' => $last_gmt,
			)
		);
	}

	/**
	 * POST /products: create or update a variable product published by Cerquito.
	 * Signature-authenticated like every route (no capability check: there is no WordPress user).
	 * Reply: {ok, product_id, created, status, variation_ids: {sku: id}, permalink}.
	 * UNVERIFIED: never executed against WooCommerce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish_product( $request ) {
		$params = $request->get_json_params();
		$result = Cerquito_Publisher::publish( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * POST /delivered: Cerquito tells the store the parcel arrived (the print shop confirmed it, or no
	 * confirmation came after the waiting period). The order is made sure to be Completed, the date is
	 * saved as order meta and a PRIVATE order note says what happened (the buyer is not e-mailed again:
	 * the "on its way" note already went out when the order shipped).
	 * Body: {order_id, delivered_at (ISO 8601), source: partner|fallback, idempotency_key}. Repeating is harmless.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delivered( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new WP_Error( 'cerquito_bad_request', __( 'The request is not valid.', 'cerquito' ), array( 'status' => 400 ) );
		}
		$order_id = isset( $params['order_id'] ) ? (int) $params['order_id'] : 0;
		$source   = ( isset( $params['source'] ) && 'fallback' === $params['source'] ) ? 'fallback' : 'partner';
		$at       = ( isset( $params['delivered_at'] ) && is_string( $params['delivered_at'] ) ) ? strtotime( substr( $params['delivered_at'], 0, 40 ) ) : false;
		if ( false === $at || $at <= 0 || $at > time() + DAY_IN_SECONDS ) {
			$at = time();
		}
		$order = self::cerquito_order( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$status = $order->get_status();
		if ( ! in_array( $status, array( 'processing', 'completed' ), true ) ) {
			return new WP_Error( 'cerquito_order_not_shippable', __( 'This order cannot be marked as delivered in its current status.', 'cerquito' ), array( 'status' => 409 ) );
		}
		if ( '' !== (string) $order->get_meta( '_cerquito_delivered_at' ) && 'completed' === $status ) {
			return rest_ensure_response(
				array(
					'ok'      => true,
					'already' => true,
					'status'  => $status,
				)
			);
		}

		$order->update_meta_data( '_cerquito_delivered_at', gmdate( 'c', $at ) );
		$order->update_meta_data( '_cerquito_delivered_source', $source );
		$order->save();

		if ( 'fallback' === $source ) {
			$note = __( 'Cerquito: this order is marked as delivered automatically, because no delivery confirmation arrived.', 'cerquito' );
		} else {
			$note = __( 'Cerquito: the print shop confirmed that this order was delivered to the customer.', 'cerquito' );
		}
		$order->add_order_note( $note, 0, false ); // private note: no e-mail to the buyer.

		Cerquito_Webhooks::suppress( $order_id );
		if ( 'completed' !== $status ) {
			$order->update_status( 'completed', __( 'Marked as delivered by Cerquito.', 'cerquito' ) );
		}
		Cerquito_Settings::log( 'ok', 'delivered_marked', '#' . $order->get_order_number() );
		return rest_ensure_response(
			array(
				'ok'     => true,
				'status' => 'completed',
			)
		);
	}

	/**
	 * POST /fulfillment: save the tracking number, tell the buyer, mark the order completed.
	 * Repeating the same call is harmless (same tracking number on an already completed order).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function fulfillment( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new WP_Error( 'cerquito_bad_request', __( 'The request is not valid.', 'cerquito' ), array( 'status' => 400 ) );
		}
		$order_id = isset( $params['order_id'] ) ? (int) $params['order_id'] : 0;
		$tracking = isset( $params['tracking_number'] ) ? substr( sanitize_text_field( (string) $params['tracking_number'] ), 0, 100 ) : '';
		$carrier  = isset( $params['carrier'] ) ? substr( sanitize_text_field( (string) $params['carrier'] ), 0, 80 ) : '';
		$url      = '';
		if ( isset( $params['tracking_url'] ) && is_string( $params['tracking_url'] ) && 0 === strpos( $params['tracking_url'], 'https://' ) ) {
			$url = esc_url_raw( substr( $params['tracking_url'], 0, 500 ), array( 'https' ) );
		}
		$extra = isset( $params['note_to_buyer'] ) ? substr( sanitize_textarea_field( (string) $params['note_to_buyer'] ), 0, 500 ) : '';
		if ( '' === $tracking ) {
			return new WP_Error( 'cerquito_bad_request', __( 'The request is not valid.', 'cerquito' ), array( 'status' => 400 ) );
		}
		$order = self::cerquito_order( $order_id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$status = $order->get_status();
		if ( in_array( $status, array( 'pending', 'failed', 'cancelled', 'refunded', 'trash' ), true ) ) {
			return new WP_Error( 'cerquito_order_not_shippable', __( 'This order cannot be marked as shipped in its current status.', 'cerquito' ), array( 'status' => 409 ) );
		}
		$existing = (string) $order->get_meta( '_cerquito_tracking_number' );
		if ( $existing === $tracking && 'completed' === $status ) {
			return rest_ensure_response(
				array(
					'ok'      => true,
					'already' => true,
					'status'  => $status,
				)
			);
		}

		$order->update_meta_data( '_cerquito_tracking_number', $tracking );
		$order->update_meta_data( '_cerquito_carrier', $carrier );
		$order->update_meta_data( '_cerquito_tracking_url', $url );
		$order->update_meta_data( '_cerquito_shipped_at', gmdate( 'c' ) );
		$order->save();

		if ( $existing !== $tracking ) {
			// the customer note is e-mailed to the buyer by WooCommerce; no delivery date is promised
			$note = '' !== $carrier
				? sprintf(
					/* translators: 1: carrier name, 2: tracking number */
					__( 'Your order is on its way. Carrier: %1$s. Tracking number: %2$s.', 'cerquito' ),
					$carrier,
					$tracking
				)
				: sprintf(
					/* translators: %s: tracking number */
					__( 'Your order is on its way. Tracking number: %s.', 'cerquito' ),
					$tracking
				);
			if ( '' !== $url ) {
				/* translators: %s: tracking link */
				$note .= ' ' . sprintf( __( 'Track it here: %s', 'cerquito' ), $url );
			}
			if ( '' !== $extra ) {
				$note .= ' ' . $extra;
			}
			$order->add_order_note( $note, 1, false );
		}

		Cerquito_Webhooks::suppress( $order_id );
		$order->update_status( 'completed', __( 'Marked as shipped by Cerquito.', 'cerquito' ) );
		Cerquito_Settings::log( 'ok', 'fulfillment_marked', '#' . $order->get_order_number() );
		return rest_ensure_response(
			array(
				'ok'     => true,
				'status' => 'completed',
			)
		);
	}
}
