<?php

declare(strict_types=1);

namespace ScanAndPay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress-backed nonce cache using Transients API.
 */
final class WPNonceStore implements NonceStore
{
	/** @var string */
	private $prefix = 'scanpay_nonce_';

	public function has( string $nonce ): bool {
		return false !== get_transient( $this->prefix . $nonce );
	}

	public function remember( string $nonce, int $ttlSeconds ): void {
		set_transient( $this->prefix . $nonce, 1, $ttlSeconds );
	}
}
