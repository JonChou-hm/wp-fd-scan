<?php

declare(strict_types=1);

namespace ScanAndPay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replay-protection cache for webhook nonces.
 */
interface NonceStore
{
	/**
	 * Returns true if the nonce has been seen within its TTL.
	 */
	public function has( string $nonce ): bool;

	/**
	 * Marks the nonce as seen. The TTL hint is in seconds.
	 */
	public function remember( string $nonce, int $ttlSeconds ): void;
}
