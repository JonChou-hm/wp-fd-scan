<?php
/**
 * Sends orders and customers to PotatOS: live hooks, Action Scheduler jobs, retries, the past-orders import.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Sync {

	const GROUP = 'potatos';

	/** True while the plugin writes its own order meta: saving it fires WooCommerce's update hooks, which must not queue a job. */
	private static $writing = false;

	/** Minutes to wait before retry 1..5 after a server or network failure. */
	const RETRY_MINUTES = array( 1, 5, 15, 60, 240 );

	/** Orders per past-orders batch (one batch a minute). */
	const IMPORT_BATCH = 50;

	/** Batches in a row PotatOS may fail to answer before the past-orders import gives up (one an hour). */
	const IMPORT_MAX_PAUSES = 60;

	/** Register every hook. Job hooks are always registered so a scheduled job never lacks its handler. */
	public static function init() {
		add_action( 'woocommerce_new_order', array( __CLASS__, 'queue_order' ) );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'queue_order' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'queue_order' ) );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'queue_order' ) );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'queue_customer' ) );
		add_action( 'woocommerce_customer_save_address', array( __CLASS__, 'queue_customer' ) );
		add_action( 'profile_update', array( __CLASS__, 'queue_customer' ) );

		add_action( 'potatos_sync_order', array( __CLASS__, 'job_order' ), 10, 2 );
		add_action( 'potatos_sync_customer', array( __CLASS__, 'job_customer' ), 10, 2 );
		add_action( 'potatos_import_batch', array( __CLASS__, 'import_batch' ) );
	}

	/**
	 * Write to WooCommerce's log (WooCommerce, Status, Logs, source potatos). Never the key.
	 *
	 * @param string $message Text.
	 * @param string $level   info, warning or error.
	 */
	public static function log( $message, $level = 'info' ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array( 'source' => 'potatos' ) );
		}
	}

	/**
	 * Hook: an order changed. One pending job per order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function queue_order( $order_id ) {
		$order_id = (int) $order_id;
		if ( self::$writing || $order_id < 1 || ! Potatos_Settings::can_send( 'orders' ) || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		as_enqueue_async_action( 'potatos_sync_order', array( $order_id ), self::GROUP, true );
	}

	/**
	 * Hook: a customer changed.
	 *
	 * @param int $user_id User ID.
	 */
	public static function queue_customer( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! Potatos_Settings::can_send( 'customers' ) || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		as_enqueue_async_action( 'potatos_sync_customer', array( $user_id ), self::GROUP, true );
	}

	/**
	 * Action Scheduler job: send one order (retries pass the attempt).
	 *
	 * @param int $order_id Order ID.
	 * @param int $attempt  Retry number, 0 for the first.
	 */
	public static function job_order( $order_id, $attempt = 0 ) {
		if ( Potatos_Settings::can_send( 'orders' ) ) {
			self::send_order( (int) $order_id, (int) $attempt );
		}
	}

	/**
	 * Action Scheduler job: send one customer.
	 *
	 * @param int $user_id User ID.
	 * @param int $attempt Retry number.
	 */
	public static function job_customer( $user_id, $attempt = 0 ) {
		if ( Potatos_Settings::can_send( 'customers' ) ) {
			self::send_customer( (int) $user_id, (int) $attempt );
		}
	}

	/**
	 * Known problem codes in the shop owner's language; anything else keeps PotatOS's own text.
	 *
	 * @param string $code    Code.
	 * @param string $default Text to use when the code is unknown.
	 * @return string
	 */
	public static function describe( $code, $default ) {
		switch ( $code ) {
			case 'phone_required':
				return __( 'No phone number on this order: PotatOS knows customers by phone', 'potatos-for-woocommerce' );
			case 'no_items':
				return __( 'This order has no lines.', 'potatos-for-woocommerce' );
			case 'too_many_items':
				return __( 'This order has more than 100 lines: PotatOS takes at most 100.', 'potatos-for-woocommerce' );
			case 'discount_too_large':
				return __( 'The discount is larger than the items.', 'potatos-for-woocommerce' );
			case 'gave_up':
				return __( 'PotatOS could not be reached after several tries.', 'potatos-for-woocommerce' );
			case 'too_large':
				return __( 'The order is too large for PotatOS.', 'potatos-for-woocommerce' );
		}
		return $default;
	}

	/**
	 * First problem text from an answer, else its error text.
	 *
	 * @param array $res Client answer.
	 * @return string
	 */
	private static function answer_text( array $res ) {
		if ( ! empty( $res['problems'] ) ) {
			return (string) reset( $res['problems'] );
		}
		return '' !== $res['error'] ? $res['error'] : 'HTTP ' . $res['status'];
	}

	/**
	 * Handle an answer that is the same for orders and customers (key, store, scope, rate limit, server errors).
	 *
	 * @param array  $res     Client answer.
	 * @param string $kind    orders or customers.
	 * @param string $hook    Job hook to reschedule.
	 * @param int    $id      Order or user ID.
	 * @param int    $attempt Retry number.
	 * @param string $what    Order number or user label for the problems list.
	 * @param bool   $later   Schedule the retry itself (false for the past-orders import, which retries its whole page).
	 * @return string Result word or empty when the caller handles the status (2xx, 400, 413).
	 */
	private static function common_failure( array $res, $kind, $hook, $id, $attempt, $what, $later = true ) {
		$status = $res['status'];
		if ( 401 === $status ) {
			Potatos_Settings::set_state( 'invalid_key' );
			self::log( 'PotatOS refused the key (401). Sending stopped.', 'error' );
			return 'stop';
		}
		if ( 403 === $status ) {
			if ( 'missing_scope' === $res['code'] ) {
				Potatos_Settings::block( $kind );
				self::log( 'The key may not send ' . $kind . ' (missing_scope). That kind stopped.', 'error' );
			} else {
				Potatos_Settings::set_state( 'store_unavailable' );
				self::log( 'PotatOS says the store is not available (403). Sending stopped.', 'error' );
			}
			return 'stop';
		}
		if ( 429 === $status ) {
			$wait = $res['retry_after'] > 0 ? $res['retry_after'] : 60;
			if ( $later && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + $wait, $hook, array( $id, $attempt ), self::GROUP );
			}
			self::log( 'Rate limit: ' . $what . ' retried in ' . $wait . ' s.', 'warning' );
			return 'rate_limited';
		}
		if ( 400 === $status || 413 === $status || ( $status >= 200 && $status < 300 ) ) {
			return '';
		}
		// Server error, network failure or anything unexpected: retry later.
		if ( ! $later ) {
			self::log( 'PotatOS did not answer for ' . $what . ' (' . self::answer_text( $res ) . '); past orders pause a minute.', 'warning' );
			return 'retry';
		}
		if ( $attempt >= count( self::RETRY_MINUTES ) ) {
			Potatos_Settings::add_problem( $what, 'gave_up', self::describe( 'gave_up', '' ) );
			self::log( 'Gave up on ' . $what . ': ' . self::answer_text( $res ), 'error' );
			return 'failed';
		}
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + self::RETRY_MINUTES[ $attempt ] * MINUTE_IN_SECONDS, $hook, array( $id, $attempt + 1 ), self::GROUP );
		}
		self::log( 'Will retry ' . $what . ' (' . self::answer_text( $res ) . ').', 'warning' );
		return 'retry';
	}

	/**
	 * Save the order's meta without queueing another job for it.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function save_meta( $order ) {
		self::$writing = true;
		try {
			$order->save_meta_data();
		} finally {
			self::$writing = false;
		}
	}

	/**
	 * Send one order. Used by the live job and the past-orders import.
	 *
	 * @param int  $order_id Order ID.
	 * @param int  $attempt  Retry number.
	 * @param bool $later    Schedule its own retry on a failure (false from the past-orders import).
	 * @return string sent, unchanged, skipped, never, failed, retry, rate_limited or stop.
	 */
	public static function send_order( $order_id, $attempt = 0, $later = true ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return 'never';
		}
		$map = Potatos_Mapper::order( Potatos_Extract::order( $order ) );
		if ( 'never' === $map['action'] ) {
			return 'never';
		}
		$what = (string) $order->get_order_number();
		if ( 'skip' === $map['action'] ) {
			Potatos_Settings::add_problem( $what, $map['code'], self::describe( $map['code'], $map['message'] ) );
			self::log( 'Skipped order ' . $what . ': ' . $map['message'] );
			return 'skipped';
		}
		$hash = sha1( wp_json_encode( $map['payload'] ) );
		if ( (string) $order->get_meta( '_potatos_hash', true ) === $hash ) {
			return 'unchanged';
		}
		$res    = Potatos_Client::request( 'POST', '/orders', $map['payload'] );
		$result = self::common_failure( $res, 'orders', 'potatos_sync_order', $order_id, $attempt, $what, $later );
		if ( '' !== $result ) {
			return $result;
		}
		if ( 200 === $res['status'] || 201 === $res['status'] ) {
			$order->update_meta_data( '_potatos_hash', $hash );
			if ( isset( $res['body']['order']['potatos_number'] ) ) {
				$order->update_meta_data( '_potatos_number', (string) $res['body']['order']['potatos_number'] );
			}
			self::save_meta( $order );
			Potatos_Settings::touch_last_sent();
			self::log( 'Order ' . $what . ' ' . ( isset( $res['body']['result'] ) ? $res['body']['result'] : 'sent' ) . '.' );
			return 'sent';
		}
		// 400 or 413: the same payload would be refused again, so remember it (400) and show the problem.
		if ( 400 === $res['status'] ) {
			$order->update_meta_data( '_potatos_hash', $hash );
			self::save_meta( $order );
		}
		$code = '' !== $res['code'] ? $res['code'] : 'refused';
		Potatos_Settings::add_problem( $what, $code, 413 === $res['status'] ? self::describe( 'too_large', '' ) : self::answer_text( $res ) );
		self::log( 'PotatOS refused order ' . $what . ' (' . $res['status'] . '): ' . self::answer_text( $res ), 'warning' );
		return 'failed';
	}

	/**
	 * Send one registered customer.
	 *
	 * @param int $user_id User ID.
	 * @param int $attempt Retry number.
	 * @return string See send_order().
	 */
	public static function send_customer( $user_id, $attempt = 0 ) {
		$data = Potatos_Extract::user( $user_id );
		if ( ! $data ) {
			return 'never';
		}
		$map = Potatos_Mapper::customer( $data );
		if ( 'send' !== $map['action'] ) {
			return 'skipped'; // No phone: many accounts have none, not a problem.
		}
		$hash = sha1( wp_json_encode( $map['payload'] ) );
		if ( (string) get_user_meta( $user_id, '_potatos_hash', true ) === $hash ) {
			return 'unchanged';
		}
		$what   = 'user #' . $user_id;
		$res    = Potatos_Client::request( 'POST', '/customers', $map['payload'] );
		$result = self::common_failure( $res, 'customers', 'potatos_sync_customer', $user_id, $attempt, $what );
		if ( '' !== $result ) {
			return $result;
		}
		if ( 200 === $res['status'] || 201 === $res['status'] ) {
			update_user_meta( $user_id, '_potatos_hash', $hash );
			Potatos_Settings::touch_last_sent();
			self::log( 'Customer ' . $what . ' sent.' );
			return 'sent';
		}
		if ( 400 === $res['status'] ) {
			update_user_meta( $user_id, '_potatos_hash', $hash );
		}
		Potatos_Settings::add_problem( $what, '' !== $res['code'] ? $res['code'] : 'refused', self::answer_text( $res ) );
		self::log( 'PotatOS refused customer ' . $what . ' (' . $res['status'] . '): ' . self::answer_text( $res ), 'warning' );
		return 'failed';
	}

	// Past orders.

	/**
	 * The query every past-orders step uses.
	 *
	 * @param int $since Unix time of the oldest order, 0 for all.
	 * @return array
	 */
	private static function import_query( $since ) {
		$args = array(
			'type'    => 'shop_order',
			'status'  => array_keys( wc_get_order_statuses() ),
			'orderby' => 'ID',
			'order'   => 'ASC',
		);
		if ( $since > 0 ) {
			$args['date_created'] = '>=' . $since;
		}
		return $args;
	}

	/**
	 * Start (or restart) the past-orders import.
	 *
	 * @param int $months 3, 6, 12 or 0 for all.
	 * @return bool False when sending isn't possible.
	 */
	public static function start_import( $months ) {
		if ( ! Potatos_Settings::can_send( 'orders' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return false;
		}
		$since = $months > 0 ? time() - (int) round( $months * 30.4375 * DAY_IN_SECONDS ) : 0;
		$found = wc_get_orders( array_merge( self::import_query( $since ), array( 'paginate' => true, 'limit' => 1, 'return' => 'ids' ) ) );
		Potatos_Settings::set_import_job(
			array(
				'since'      => $since,
				'months'     => (int) $months,
				'page'       => 1,
				'total'      => (int) $found->total,
				'sent'       => 0,
				'skipped'    => 0,
				'failed'     => 0,
				'started_at' => time(),
				'done_at'    => 0,
				'stopped'    => false,
				'error'      => '',
				'pauses'     => 0,
			)
		);
		as_unschedule_all_actions( 'potatos_import_batch', array(), self::GROUP );
		as_schedule_recurring_action( time() + 5, MINUTE_IN_SECONDS, 'potatos_import_batch', array(), self::GROUP );
		return true;
	}

	/**
	 * Stop the import (the Stop button) or mark it finished.
	 *
	 * @param bool   $stopped True when the owner (or an error) stopped it.
	 * @param string $error   Error code when a refusal stopped it.
	 */
	public static function end_import( $stopped, $error = '' ) {
		$job = Potatos_Settings::import_job();
		if ( $job && empty( $job['done_at'] ) ) {
			$job['done_at'] = time();
			$job['stopped'] = (bool) $stopped;
			$job['error']   = $error;
			Potatos_Settings::set_import_job( $job );
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'potatos_import_batch', array(), self::GROUP );
		}
	}

	/** Action Scheduler job: send the next batch of past orders. */
	public static function import_batch() {
		$job = Potatos_Settings::import_job();
		if ( ! $job || ! empty( $job['done_at'] ) ) {
			self::end_import( false );
			return;
		}
		if ( ! Potatos_Settings::can_send( 'orders' ) ) {
			self::end_import( true, 'cannot_send' );
			return;
		}
		$ids = wc_get_orders( array_merge( self::import_query( (int) $job['since'] ), array( 'limit' => self::IMPORT_BATCH, 'page' => (int) $job['page'], 'return' => 'ids' ) ) );
		if ( empty( $ids ) ) {
			self::end_import( false );
			return;
		}
		$before = $job;
		foreach ( $ids as $id ) {
			$result = self::send_order( (int) $id, 0, false );
			if ( 'rate_limited' === $result || 'retry' === $result ) {
				// Same page next minute; what already went is skipped by its hash. A rate limit is no failure.
				$before['pauses'] = 'retry' === $result ? ( isset( $before['pauses'] ) ? (int) $before['pauses'] : 0 ) + 1 : 0;
				Potatos_Settings::set_import_job( $before );
				if ( $before['pauses'] >= self::IMPORT_MAX_PAUSES ) {
					self::end_import( true, 'unreachable' );
				}
				return;
			}
			if ( 'stop' === $result ) {
				$job['error'] = Potatos_Settings::state() !== 'ok' ? Potatos_Settings::state() : 'missing_scope';
				Potatos_Settings::set_import_job( $job );
				self::end_import( true, $job['error'] );
				return;
			}
			if ( 'sent' === $result || 'unchanged' === $result ) {
				++$job['sent'];
			} elseif ( 'skipped' === $result || 'never' === $result ) {
				++$job['skipped'];
			} else {
				++$job['failed'];
			}
		}
		++$job['page'];
		$job['pauses'] = 0;
		Potatos_Settings::set_import_job( $job );
	}
}
