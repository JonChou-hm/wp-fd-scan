<?php
/**
 * Invalid cache-entry data.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use RuntimeException;

/**
 * Reports a stable, non-rendered cache-entry failure reason.
 */
final class CacheEntryException extends RuntimeException {

	/**
	 * Create a cache-entry failure.
	 *
	 * @param string $reason Stable failure reason.
	 */
	private function __construct( private readonly string $reason ) {
		parent::__construct( 'Cache entry validation failed.' );
	}

	/**
	 * Create a failure from a stable reason.
	 *
	 * @param string $reason Stable failure reason.
	 */
	public static function for_reason( string $reason ): self {
		return new self( $reason );
	}

	/**
	 * Return the non-rendered reason.
	 */
	public function reason(): string {
		return $this->reason;
	}
}
