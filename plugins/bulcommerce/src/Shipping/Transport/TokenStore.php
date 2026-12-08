<?php
/**
 * Where courier access tokens are kept between requests.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Transport;

interface TokenStore {

	/** The stored token, or null when missing or expired. */
	public function get( string $key ): ?string;

	/** @param int $expires_at Unix time after which the token must not be used */
	public function set( string $key, string $token, int $expires_at ): void;

	public function forget( string $key ): void;
}
