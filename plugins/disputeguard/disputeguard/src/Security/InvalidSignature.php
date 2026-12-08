<?php
/**
 * Thrown when a DisputeGuard signature cannot be verified.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Signature verification failure. The code is a machine-readable reason.
 */
class InvalidSignature extends \RuntimeException {

	const MISSING_HEADER = 'missing_header';
	const MALFORMED      = 'malformed_header';
	const EXPIRED        = 'timestamp_outside_tolerance';
	const MISMATCH       = 'no_matching_signature';
	const NO_SECRET      = 'no_signing_secret';

	/**
	 * Reason code.
	 *
	 * @var string
	 */
	private $reason;

	/**
	 * Constructor.
	 *
	 * @param string $reason  Reason code (class constant).
	 * @param string $message Human-readable message.
	 */
	public function __construct( string $reason, string $message ) {
		parent::__construct( $message );
		$this->reason = $reason;
	}

	/**
	 * Machine-readable reason.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
