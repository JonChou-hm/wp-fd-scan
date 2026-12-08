<?php
/**
 * Live sync, delivery to the Apps Script web app, retry and log.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */

namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;

/**
 * Sync engine.
 */
class Sync {

	const ACTION      = 'otgs_sync_order';
	const GROUP       = 'otgs';
	const SYNCED_META = '_otgs_synced';
	const LOG         = 'otgs_log';
	const WAITING     = 'otgs_waiting';
	const WAIT_LIMIT  = 5000;

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( self::ACTION, array( $this, 'run_order' ), 10, 2 );
		if ( 'yes' !== otgs_get_option( 'enabled', 'yes' ) ) {
			return;
		}
		add_action( 'woocommerce_new_order', array( $this, 'on_new_order' ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refund' ), 20 );
	}

	/**
	 * Statuses that put an order on the sheet.
	 *
	 * @return string[]
	 */
	public static function trigger_statuses() {
		$statuses = get_option( 'otgs_trigger_statuses', array( 'processing', 'on-hold', 'completed' ) );
		return array_values( array_filter( array_map( 'sanitize_key', is_array( $statuses ) ? $statuses : array() ) ) );
	}

	/**
	 * Created directly in a trigger status (admin, REST, imports).
	 *
	 * @param int       $order_id Id.
	 * @param \WC_Order $order    Order.
	 */
	public function on_new_order( $order_id, $order = null ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( $order && in_array( $order->get_status(), self::trigger_statuses(), true ) ) {
			self::queue( $order->get_id() );
		}
	}

	/**
	 * First arrival in a trigger status adds the row; any later change updates it.
	 *
	 * @param int       $order_id Id.
	 * @param string    $from     Old status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    Order.
	 */
	public function on_status_changed( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( $order->get_meta( self::SYNCED_META ) || in_array( $to, self::trigger_statuses(), true ) ) {
			self::queue( $order->get_id() );
		}
	}

	/**
	 * Refund totals change the row.
	 *
	 * @param int $order_id Id.
	 */
	public function on_refund( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && $order->get_meta( self::SYNCED_META ) ) {
			self::queue( $order_id );
		}
	}

	/**
	 * Queue one order (deduplicated while pending).
	 *
	 * @param int $order_id Id.
	 * @param int $attempt  Attempt.
	 * @param int $delay    Seconds.
	 */
	public static function queue( $order_id, $attempt = 1, $delay = 0 ) {
		if ( ! Connection::connected() ) {
			// Kept, and sent once the sheet is connected.
			self::wait( $order_id );
			return;
		}
		$args = array( (int) $order_id, (int) $attempt );
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			( new self() )->run_order( (int) $order_id, (int) $attempt );
			return;
		}
		if ( as_has_scheduled_action( self::ACTION, $args, self::GROUP ) ) {
			return;
		}
		if ( $delay ) {
			as_schedule_single_action( time() + $delay, self::ACTION, $args, self::GROUP );
		} else {
			as_enqueue_async_action( self::ACTION, $args, self::GROUP );
		}
	}

	/**
	 * Orders that should be on the sheet but could not be sent yet.
	 *
	 * @return int[]
	 */
	public static function waiting() {
		$ids = get_option( self::WAITING, array() );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * Keep an order to send later.
	 *
	 * @param int $order_id Id.
	 */
	private static function wait( $order_id ) {
		$ids = self::waiting();
		if ( in_array( (int) $order_id, $ids, true ) ) {
			return;
		}
		$ids[] = (int) $order_id;
		update_option( self::WAITING, array_slice( $ids, -self::WAIT_LIMIT ), false );
	}

	/**
	 * Drop an order from the waiting list.
	 *
	 * @param int $order_id Id.
	 */
	private static function unwait( $order_id ) {
		$ids = self::waiting();
		if ( in_array( (int) $order_id, $ids, true ) ) {
			update_option( self::WAITING, array_values( array_diff( $ids, array( (int) $order_id ) ) ), false );
		}
	}

	/**
	 * Queue every waiting order. Called when a send or a connection test works again.
	 *
	 * @return int Orders queued.
	 */
	public static function resend_waiting() {
		$ids = self::waiting();
		if ( ! $ids || ! Connection::connected() ) {
			return 0;
		}
		delete_option( self::WAITING );
		foreach ( $ids as $id ) {
			self::queue( $id );
		}
		return count( $ids );
	}

	/**
	 * Send one order.
	 *
	 * @param int $order_id Id.
	 * @param int $attempt  Attempt.
	 * @return bool
	 */
	public function run_order( $order_id, $attempt = 1 ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return false;
		}
		$result = self::post( array( Rows::row( $order ) ) );
		/* translators: %s: order number */
		self::log( sprintf( __( 'Order #%s', 'app-wizards-order-sync' ), $order->get_order_number() ), $result, (int) $attempt );
		if ( $result['ok'] ) {
			$order->update_meta_data( self::SYNCED_META, time() );
			$order->save_meta_data();
			self::unwait( $order_id );
			// The sheet answers again: send what could not be sent before.
			self::resend_waiting();
		} elseif ( $result['retry'] && (int) $attempt < 3 ) {
			self::queue( $order_id, (int) $attempt + 1, 300 * (int) $attempt );
		} else {
			// Not retried (a wrong secret, a deployment not open to Anyone, or retries used up): keep it.
			self::wait( $order_id );
		}
		return $result['ok'];
	}

	/**
	 * POST rows to the web app and follow Google's redirect to read the reply.
	 *
	 * @param array[] $rows Rows (header => value).
	 * @return array ok, code, error, retry, appended, updated.
	 */
	public static function post( $rows ) {
		$fail = static function ( $code, $error, $retry ) {
			return array(
				'ok'       => false,
				'code'     => $code,
				'error'    => $error,
				'retry'    => $retry,
				'appended' => 0,
				'updated'  => 0,
			);
		};
		if ( ! Connection::connected() ) {
			return $fail( 0, __( 'Not connected to a Google Sheet yet.', 'app-wizards-order-sync' ), false );
		}
		$payload  = array(
			'secret'  => Connection::secret(),
			'sheet'   => Connection::sheet(),
			'key'     => Rows::key_header(),
			'headers' => Rows::headers(),
			'rows'    => array_values( $rows ),
		);
		$response = wp_safe_remote_post(
			Connection::url(),
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $fail( 0, $response->get_error_message(), true );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		// Apps Script answers with a redirect to script.googleusercontent.com, which holds the JSON reply.
		if ( in_array( $code, array( 301, 302, 303, 307 ), true ) ) {
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			$host     = (string) wp_parse_url( $location, PHP_URL_HOST );
			if ( 'accounts.google.com' === $host ) {
				// Google is asking the store to sign in: the deployment is not open to "Anyone".
				return $fail( $code, self::reply_hint( 401, '' ), false );
			}
			if ( '' === $location || ! in_array( $host, array( 'script.googleusercontent.com', 'script.google.com' ), true ) ) { // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Validating the redirect host of an API reply.
				return $fail( $code, __( 'Unexpected redirect from Google.', 'app-wizards-order-sync' ), false );
			}
			$response = wp_safe_remote_get( $location, array( 'timeout' => 30 ) );
			if ( is_wp_error( $response ) ) {
				return $fail( 0, $response->get_error_message(), true );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			// Google returns an HTML page when the deployment is not public or the URL is wrong.
			return $fail( $code, self::reply_hint( $code, (string) wp_remote_retrieve_body( $response ) ), 429 === $code || $code >= 500 );
		}
		if ( empty( $body['ok'] ) ) {
			return $fail( $code, isset( $body['error'] ) ? (string) $body['error'] : __( 'The script reported an error.', 'app-wizards-order-sync' ), isset( $body['error'] ) && false !== stripos( (string) $body['error'], 'busy' ) );
		}
		return array(
			'ok'       => true,
			'code'     => $code,
			'error'    => '',
			'retry'    => false,
			'appended' => isset( $body['appended'] ) ? (int) $body['appended'] : 0,
			'updated'  => isset( $body['updated'] ) ? (int) $body['updated'] : 0,
		);
	}

	/**
	 * What to tell the merchant when Google answers with something other than the script's reply.
	 * A deployment that is not open to "Anyone" answers 401 with an HTML page; an archived one answers 404.
	 *
	 * @param int    $code HTTP code.
	 * @param string $raw  Response body.
	 * @return string
	 */
	private static function reply_hint( $code, $raw ) {
		if ( 200 === $code ) {
			return __( 'Google did not return the script reply. Check the deployment is a Web app with access for "Anyone".', 'app-wizards-order-sync' );
		}
		if ( 401 === $code || 403 === $code ) {
			/* translators: %d: HTTP response code */
			return sprintf( __( 'Google refused the request (code %d). The web app must be open to "Anyone": in Apps Script, open Deploy > Manage deployments, edit the deployment and set "Who has access" to "Anyone".', 'app-wizards-order-sync' ), $code );
		}
		if ( 404 === $code ) {
			return __( 'Google could not find this web app (code 404). Check the Web app URL, and that the deployment has not been archived.', 'app-wizards-order-sync' );
		}
		$text = trim( wp_strip_all_tags( $raw ) );
		if ( '' === $text || false !== stripos( $raw, '<html' ) || false !== stripos( $raw, '<!doctype' ) ) {
			/* translators: %d: HTTP response code */
			return sprintf( __( 'Google answered with code %d and no reply from the script.', 'app-wizards-order-sync' ), $code );
		}
		return mb_substr( $text, 0, 160 );
	}

	/**
	 * Log a delivery (last 50).
	 *
	 * @param string $what    What was sent.
	 * @param array  $result  Result.
	 * @param int    $attempt Attempt.
	 */
	public static function log( $what, $result, $attempt = 1 ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'     => time(),
				'what'     => $what,
				'ok'       => $result['ok'],
				'code'     => $result['code'],
				'error'    => $result['error'],
				'appended' => $result['appended'],
				'updated'  => $result['updated'],
				'attempt'  => $attempt,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 50 ), false );
	}
}
