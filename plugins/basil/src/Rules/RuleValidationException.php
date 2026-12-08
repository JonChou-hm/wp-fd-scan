<?php
/**
 * Rule validation failure.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use InvalidArgumentException;

/**
 * Identifies the exact field that failed rule validation.
 */
final class RuleValidationException extends InvalidArgumentException {

	/**
	 * Create a validation failure.
	 *
	 * @param string $path   Dot-separated field path.
	 * @param string $reason Human-readable developer reason.
	 */
	private function __construct(
		private string $path,
		private string $reason
	) {
		parent::__construct( 'Rule validation failed.' );
	}

	/**
	 * Create a non-rendering field validation failure.
	 *
	 * @param string $path   Dot-separated field path.
	 * @param string $reason Human-readable developer reason.
	 */
	public static function for_field( string $path, string $reason ): self {
		return new self( $path, $reason );
	}

	/**
	 * Return the invalid field path.
	 */
	public function path(): string {
		return $this->path;
	}

	/**
	 * Return the non-rendered validation reason.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
