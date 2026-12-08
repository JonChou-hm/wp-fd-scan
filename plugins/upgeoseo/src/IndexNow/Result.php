<?php
/**
 * The outcome of one IndexNow request.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\IndexNow;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP status (0 when no response arrived), a readable message and the start of the response body.
 */
final class Result {

	/**
	 * HTTP status code; 0 when the request failed before any response.
	 *
	 * @var int
	 */
	public $status;

	/**
	 * Human-readable explanation of the status.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Start of the response body.
	 *
	 * @var string
	 */
	public $body;

	/**
	 * Number of URLs in the request.
	 *
	 * @var int
	 */
	public $count;

	/**
	 * Builds a result.
	 *
	 * @param int    $status  HTTP status code, or 0.
	 * @param string $message Explanation.
	 * @param string $body    Response body.
	 * @param int    $count   Number of URLs sent.
	 */
	public function __construct( int $status, string $message, string $body, int $count ) {
		$this->status  = $status;
		$this->message = $message;
		$this->body    = substr( $body, 0, 300 );
		$this->count   = $count;
	}

	/**
	 * 200 and 202 mean the engines took the URLs.
	 */
	public function ok(): bool {
		return 200 === $this->status || 202 === $this->status;
	}

	/**
	 * No response, 429 and 5xx are worth another try later.
	 */
	public function retryable(): bool {
		return 0 === $this->status || 429 === $this->status || $this->status >= 500;
	}
}
