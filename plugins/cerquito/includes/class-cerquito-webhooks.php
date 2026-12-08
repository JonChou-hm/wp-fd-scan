<?php
/**
 * Sends orders that contain Cerquito products to Cerquito, signed, with retries.
 *
 * Events: woocommerce_payment_complete -> order.paid; woocommerce_order_status_changed ->
 * order.cancelled | order.refunded | order.updated; woocommerce_order_refunded -> order.refunded.
 * Every delivery is queued (Action Scheduler when WooCommerce provides it, WP-Cron otherwise) so
 * checkout never waits on Cerquito, and re-built from the CURRENT order when it is sent.
 *
 * Signature: header X-Cerquito-Signature = "sha256=" . HMAC-SHA256( secret, timestamp . "." . rawBody ),
 * header X-Cerquito-Timestamp = unix seconds. The delivery id (X-Cerquito-Delivery) is created once per
 * event and reused by every retry, which is how Cerquito recognises a repeat.
 *
 * @package Cerquito_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cerquito_Webhooks {

	const HOOK         = 'cerquito_wc_deliver';
	const MAX_ATTEMPTS = 6;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_payment_complete' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 20, 3 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refunded' ), 20, 1 );
		add_action( self::HOOK, array( __CLASS__, 'deliver' ), 10, 4 );
	}

	/**
	 * Payment completed.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_payment_complete( $order_id ) {
		self::queue( (int) $order_id, 'order.paid' );
	}

	/**
	 * Status changed.
	 *
	 * @param int    $order_id Order id.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_status_changed( $order_id, $from, $to ) {
		if ( $from === $to ) {
			return;
		}
		if ( 'cancelled' === $to ) {
			$topic = 'order.cancelled';
		} elseif ( 'refunded' === $to ) {
			$topic = 'order.refunded';
		} else {
			$topic = 'order.updated';
		}
		self::queue( (int) $order_id, $topic );
	}

	/**
	 * A (partial) refund was created.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_refunded( $order_id ) {
		self::queue( (int) $order_id, 'order.refunded' );
	}

	/**
	 * Ask the plugin to ignore the next events of an order for a minute. Used when Cerquito itself
	 * marks the order shipped, so that change does not bounce back to Cerquito as a new event.
	 *
	 * @param int $order_id Order id.
	 */
	public static function suppress( $order_id ) {
		set_transient( 'cerquito_wc_skip_' . (int) $order_id, 1, 60 );
	}

	/**
	 * Tell Cerquito an order changed (an `order.updated` delivery, queued). Used when the store owner flags or unflags
	 * an order as a Cerquito test, so Cerquito re-reads it and applies its test-order rules.
	 *
	 * @param int $order_id Order id.
	 */
	public static function notify_updated( $order_id ) {
		self::queue( (int) $order_id, 'order.updated' );
	}

	/**
	 * Queue one delivery, if this store is connected and the order has a Cerquito product.
	 *
	 * @param int    $order_id Order id.
	 * @param string $topic    Topic.
	 */
	private static function queue( $order_id, $topic ) {
		if ( $order_id <= 0 || ! Cerquito_Settings::is_connected() ) {
			return;
		}
		if ( get_transient( 'cerquito_wc_skip_' . $order_id ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Cerquito_Products::order_has_cerquito_items( $order ) ) {
			return;
		}
		$delivery = $order_id . ':' . $topic . ':' . $order->get_status() . ':' . time();
		// Send at the end of THIS request (a quiet store may get no visitor to run the scheduler for hours);
		// a failed send schedules its own retry inside deliver(), and Cerquito's recovery poll covers the rest.
		self::$immediate[] = array( (int) $order_id, (string) $topic, (string) $delivery );
		if ( ! has_action( 'shutdown', array( __CLASS__, 'flush_immediate' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'flush_immediate' ), 999 );
		}
	}

	/**
	 * Deliveries queued during this request, sent on shutdown.
	 *
	 * @var array
	 */
	private static $immediate = array();

	/**
	 * Shutdown callback: first attempt of every delivery queued in this request.
	 */
	public static function flush_immediate() {
		$items           = self::$immediate;
		self::$immediate = array();
		foreach ( $items as $item ) {
			self::deliver( $item[0], $item[1], $item[2], 1 );
		}
	}

	/**
	 * Put a delivery in the queue.
	 *
	 * @param int    $order_id Order id.
	 * @param string $topic    Topic.
	 * @param string $delivery Delivery id (stable across retries).
	 * @param int    $attempt  Attempt number, from 1.
	 * @param int    $delay    Seconds from now.
	 */
	private static function schedule( $order_id, $topic, $delivery, $attempt, $delay ) {
		$args = array( (int) $order_id, (string) $topic, (string) $delivery, (int) $attempt );
		$when = time() + max( 0, (int) $delay );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $when, self::HOOK, $args, 'cerquito' );
		} else {
			wp_schedule_single_event( $when, self::HOOK, $args );
		}
	}

	/**
	 * Queue callback: build the order JSON now, send it, and decide whether to retry.
	 *
	 * @param int    $order_id Order id.
	 * @param string $topic    Topic.
	 * @param string $delivery Delivery id.
	 * @param int    $attempt  Attempt number.
	 */
	public static function deliver( $order_id, $topic, $delivery, $attempt ) {
		$order_id = (int) $order_id;
		$attempt  = max( 1, (int) $attempt );
		if ( ! Cerquito_Settings::is_connected() ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$res = self::post(
			$topic,
			$delivery,
			array(
				'topic'       => $topic,
				'delivery_id' => $delivery,
				'sent_at'     => time(),
				'order'       => Cerquito_Products::order_payload( $order ),
			)
		);
		$ref = '#' . $order->get_order_number();
		if ( $res['ok'] ) {
			Cerquito_Settings::log( 'ok', 'delivery_ok', $ref . ' ' . $topic );
			return;
		}
		$status = (int) $res['status'];
		if ( 401 === $status || 403 === $status ) {
			Cerquito_Settings::mark_needs_reconnect();
			Cerquito_Settings::log( 'error', 'delivery_rejected', $ref . ' HTTP ' . $status );
			return;
		}
		if ( $status >= 400 && $status < 500 && 408 !== $status && 429 !== $status ) {
			Cerquito_Settings::log( 'error', 'delivery_failed', $ref . ' HTTP ' . $status );
			return;
		}
		if ( $attempt >= self::MAX_ATTEMPTS ) {
			Cerquito_Settings::log( 'error', 'delivery_gave_up', $ref );
			return;
		}
		$delays = array( 60, 300, 1800, 7200, 21600 );
		$delay  = $delays[ min( $attempt, count( $delays ) ) - 1 ];
		Cerquito_Settings::log( 'error', 'delivery_retry', $ref . ' ' . ( $status ? 'HTTP ' . $status : 'network' ) );
		self::schedule( $order_id, $topic, $delivery, $attempt + 1, $delay );
	}

	/**
	 * Sign and POST one body to channel-webhook/woocommerce.
	 *
	 * @param string $topic    Topic header.
	 * @param string $delivery Delivery id header.
	 * @param array  $body     Body, encoded exactly once and signed as sent.
	 * @return array array( ok => bool, status => int, error => string ).
	 */
	public static function post( $topic, $delivery, array $body ) {
		$secret = Cerquito_Settings::secret();
		if ( '' === $secret || ! Cerquito_Settings::api_configured() ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => 'not_connected',
			);
		}
		$raw = wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $raw ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => 'json',
			);
		}
		$timestamp = (string) time();
		$res       = wp_remote_post(
			Cerquito_Settings::api_url( 'channel-webhook/woocommerce' ),
			array(
				'timeout'     => doing_action( 'shutdown' ) ? 5 : 15,
				'redirection' => 0,
				'blocking'    => true,
				'data_format' => 'body',
				'body'        => $raw,
				'headers'     => array(
					'Content-Type'          => 'application/json',
					'X-Cerquito-Store'      => Cerquito_Settings::store_id(),
					'X-Cerquito-Topic'      => $topic,
					'X-Cerquito-Delivery'   => $delivery,
					'X-Cerquito-Timestamp'  => $timestamp,
					'X-Cerquito-Signature'  => Cerquito_Settings::sign( $secret, $timestamp, $raw ),
					'X-Cerquito-Plugin'     => CERQUITO_WC_VERSION,
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => 'network',
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		return array(
			'ok'     => $code >= 200 && $code < 300,
			'status' => $code,
			'error'  => '',
		);
	}
}
