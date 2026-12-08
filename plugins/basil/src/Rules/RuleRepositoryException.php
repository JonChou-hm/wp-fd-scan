<?php
/**
 * Rule persistence failure.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use RuntimeException;

/**
 * Carries a non-rendered reason code for a failed repository operation.
 */
final class RuleRepositoryException extends RuntimeException {

	/**
	 * Create a persistence failure.
	 *
	 * @param string $reason Repository-safe reason code.
	 */
	private function __construct( private readonly string $reason ) {
		parent::__construct( 'Rule persistence failed.' );
	}

	/**
	 * Create a failure with a stable reason code.
	 *
	 * @param string $reason Repository-safe reason code.
	 */
	public static function for_reason( string $reason ): self {
		return new self( $reason );
	}

	/**
	 * Return the non-rendered reason code.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
