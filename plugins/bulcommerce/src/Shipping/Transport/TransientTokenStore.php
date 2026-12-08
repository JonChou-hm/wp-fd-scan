<?php
/**
 * Access tokens in WordPress transients, renewed a minute before they expire.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Transport;

final class TransientTokenStore implements TokenStore {

	private const MARGIN = 60;

	public function get( string $key ): ?string {
		$token = get_transient( $this->name( $key ) );
		return is_string( $token ) && '' !== $token ? $token : null;
	}

	public function set( string $key, string $token, int $expires_at ): void {
		$ttl = $expires_at - time() - self::MARGIN;
		if ( $ttl > 0 ) {
			set_transient( $this->name( $key ), $token, $ttl );
		}
	}

	public function forget( string $key ): void {
		delete_transient( $this->name( $key ) );
	}

	private function name( string $key ): string {
		// The key includes the account name; hash it so it never appears in option names.
		return 'bulcom_token_' . md5( $key );
	}
}
