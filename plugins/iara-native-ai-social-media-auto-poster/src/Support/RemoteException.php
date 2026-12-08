<?php
/**
 * Typed exception for remote API failures.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RemoteException extends \RuntimeException {
	/** @var bool */
	private $retryable;

	/** @var int */
	private $retry_after;

	/** @var bool */
	private $uncertain;

	/**
	 * Constructor.
	 *
	 * @param string $message     Error message.
	 * @param int    $code        HTTP status when available.
	 * @param bool   $retryable   Whether the request should be retried.
	 * @param int    $retry_after Provider-requested minimum retry delay in seconds.
	 * @param bool   $uncertain   Whether publication might have been accepted remotely.
	 */
	public function __construct( $message, $code = 0, $retryable = true, $retry_after = 0, $uncertain = false ) {
		parent::__construct( $message, $code );
		$this->uncertain   = (bool) $uncertain;
		$this->retryable   = $this->uncertain ? false : (bool) $retryable;
		$this->retry_after = max( 0, (int) $retry_after );
	}

	/**
	 * Whether retry is appropriate.
	 *
	 * @return bool
	 */
	public function is_retryable() {
		return $this->retryable;
	}

	/** Whether a publication may have been accepted without acknowledgment. */
	public function is_uncertain() {
		return $this->uncertain;
	}

	/**
	 * Minimum provider-requested delay before another attempt.
	 *
	 * @return int Seconds.
	 */
	public function retry_after() {
		return $this->retry_after;
	}
}
