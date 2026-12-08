<?php
/**
 * ErpNet.FP fiscal printer server (github.com/erpnet/ErpNet.FP), used from the
 * web server. The same response rules apply to answers the admin's browser
 * relays (see parse()).
 *
 * Interface facts used: GET /printers (object keyed by printer id);
 * POST /printers/{id}/receipt and /reversalreceipt with ?asyncTimeout=… —
 * the answer is either the result {ok, messages[], receiptNumber,
 * receiptDateTime, receiptAmount, fiscalMemorySerialNumber} or {taskId}, polled
 * with GET /printers/taskinfo?id=… until taskStatus is "finished" (the result
 * is then in "result"); device and validation errors come with HTTP 200 and
 * ok = false; 404 = unknown printer; 405 = server not ready.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Fiscal;

use BulCommerce\Shipping\Transport\HttpTransport;

final class ErpNetClient {

	public const PRINTED   = 'printed';
	public const REFUSED   = 'refused';
	public const UNCERTAIN = 'uncertain';

	/** @param \Closure(int):void|null $sleep milliseconds */
	public function __construct(
		private HttpTransport $transport,
		private string $base_url,
		private ?\Closure $sleep = null,
		private int $wait_seconds = 90
	) {}

	/** Status of a queued task: enqueued, running, finished, unknown (or unknown when it cannot be read). */
	public function task_status( string $task ): string {
		$response = $this->transport->get( $this->url( '/printers/taskinfo' ) . '?id=' . rawurlencode( $task ), array( 'Accept' => 'application/json' ), 5 );
		$data     = self::json( $response );
		return is_array( $data ) && is_string( $data['taskStatus'] ?? null ) ? $data['taskStatus'] : 'unknown';
	}

	/** @return array<string,array<string,mixed>> printer id => info */
	public function printers(): array {
		$response = $this->transport->get( $this->url( '/printers' ), array( 'Accept' => 'application/json' ), 15 );
		$data     = self::json( $response );
		if ( null === $response['status'] || 200 !== (int) $response['status'] || ! is_array( $data ) ) {
			throw new \RuntimeException( sprintf( 'The ErpNet.FP server did not answer at %1$s (%2$s).', $this->base_url, $response['error'] ?: 'HTTP ' . $response['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return array_filter( $data, 'is_array' );
	}

	/**
	 * @param string $kind receipt|reversalreceipt
	 * @return array{result:string,receipt:array,messages:string[]}
	 */
	public function print( string $printer, string $kind, array $request ): array {
		$url      = $this->url( '/printers/' . rawurlencode( $printer ) . '/' . ( 'reversalreceipt' === $kind ? 'reversalreceipt' : 'receipt' ) ) . '?asyncTimeout=25000';
		$response = $this->transport->post_json( $url, (string) json_encode( $request, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ), array( 'Accept' => 'application/json' ), 30 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- also runs outside WordPress (unit tests).
		if ( null === $response['status'] ) {
			// The request may have reached the printer: never treat it as not printed.
			return self::outcome( self::UNCERTAIN, array(), array( 'No answer from the ErpNet.FP server: ' . $response['error'] ) );
		}
		$status = (int) $response['status'];
		if ( 404 === $status ) {
			return self::outcome( self::REFUSED, array(), array( sprintf( 'The printer "%s" is not known to the ErpNet.FP server.', $printer ) ) );
		}
		if ( 405 === $status ) {
			return self::outcome( self::REFUSED, array(), array( 'The ErpNet.FP server is not ready yet (still detecting printers). Try again in a minute.' ) );
		}
		$data = self::json( $response );
		if ( 200 !== $status || ! is_array( $data ) ) {
			return self::outcome( 400 === $status ? self::REFUSED : self::UNCERTAIN, array(), array( sprintf( 'Unexpected answer from the ErpNet.FP server (HTTP %d).', $status ) ) );
		}
		if ( isset( $data['taskId'] ) && ! isset( $data['ok'] ) ) {
			return $this->wait( (string) $data['taskId'] );
		}
		return self::parse( $data );
	}

	/**
	 * Result of a print request (or of the "result" of a finished task).
	 *
	 * @return array{result:string,receipt:array,messages:string[]}
	 */
	public static function parse( mixed $data ): array {
		if ( ! is_array( $data ) || ! array_key_exists( 'ok', $data ) ) {
			return self::outcome( self::UNCERTAIN, array(), array( 'The printer server answered without a result.' ) );
		}
		$ok       = true === $data['ok'] || 'true' === $data['ok'];
		$messages = array();
		foreach ( (array) ( $data['messages'] ?? array() ) as $message ) {
			if ( is_array( $message ) && in_array( $message['type'] ?? '', array( 'error', 'warning' ), true ) ) {
				$messages[] = trim( ( $message['code'] ?? '' ) . ' ' . ( $message['text'] ?? '' ) );
			}
		}
		if ( ! $ok ) {
			return self::outcome( self::REFUSED, array(), $messages ?: array( 'The printer refused the receipt.' ) );
		}
		$receipt = array(
			'receipt_number'   => (string) ( $data['receiptNumber'] ?? '' ),
			'receipt_datetime' => (string) ( $data['receiptDateTime'] ?? '' ),
			'fiscal_memory'    => (string) ( $data['fiscalMemorySerialNumber'] ?? '' ),
			'amount'           => isset( $data['receiptAmount'] ) ? (float) $data['receiptAmount'] : null,
		);
		if ( '' === $receipt['receipt_number'] || '' === $receipt['fiscal_memory'] ) {
			return self::outcome( self::UNCERTAIN, $receipt, array_merge( $messages, array( 'The printer reported success without a receipt number.' ) ) );
		}
		return self::outcome( self::PRINTED, $receipt, $messages );
	}

	private function wait( string $task ): array {
		// Bounded by the clock as well as by attempts: the whole wait stays far below the
		// time a receipt stays locked as "being printed".
		$deadline = $this->wait_seconds * 1000;
		$started  = microtime( true );
		for ( $waited = 0; $waited <= $deadline && ( microtime( true ) - $started ) < $this->wait_seconds + 5; $waited += 1000 ) {
			$response = $this->transport->get( $this->url( '/printers/taskinfo' ) . '?id=' . rawurlencode( $task ), array( 'Accept' => 'application/json' ), 5 );
			$data     = self::json( $response );
			if ( is_array( $data ) && 'finished' === ( $data['taskStatus'] ?? '' ) ) {
				return self::parse( $data['result'] ?? null );
			}
			if ( is_array( $data ) && 'unknown' === ( $data['taskStatus'] ?? '' ) ) {
				break; // lost (e.g. the server restarted): the outcome cannot be known
			}
			$this->sleep ? ( $this->sleep )( 1000 ) : usleep( 1000000 );
		}
		return self::outcome( self::UNCERTAIN, array( 'task' => $task ), array( 'The printer did not report the result in time (task ' . $task . ').' ) );
	}

	private function url( string $path ): string {
		if ( ! preg_match( '#^https?://#', $this->base_url ) ) {
			throw new \RuntimeException( 'The ErpNet.FP server address is not set.' );
		}
		return rtrim( $this->base_url, '/' ) . $path;
	}

	private static function json( array $response ): mixed {
		return is_string( $response['body'] ?? null ) ? json_decode( $response['body'], true ) : null;
	}

	/** @return array{result:string,receipt:array,messages:string[]} */
	private static function outcome( string $result, array $receipt, array $messages ): array {
		return array(
			'result'   => $result,
			'receipt'  => $receipt,
			'messages' => array_values( array_filter( $messages ) ),
		);
	}
}
