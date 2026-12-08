<?php
/**
 * Resolve coarse country codes for the current request.
 *
 * @package DevlinGeoPulse\Presence
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Presence;

defined( 'ABSPATH' ) || exit;

final class CountryResolver {

	/**
	 * Resolve a coarse country code from the current request.
	 */
	public function resolve_current_request(): string {
		return $this->resolve_from_server( $_SERVER );
	}

	/**
	 * Resolve a coarse country code from a server array.
	 *
	 * @param array<string, mixed> $server Server data.
	 */
	public function resolve_from_server( array $server ): string {
		$header_keys = array(
			'HTTP_CF_IPCOUNTRY',
			'HTTP_X_COUNTRY_CODE',
			'HTTP_X_GEO_COUNTRY',
			'HTTP_X_APPENGINE_COUNTRY',
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
			'GEOIP_COUNTRY_CODE',
		);

		foreach ( $header_keys as $header_key ) {
			if ( ! isset( $server[ $header_key ] ) ) {
				continue;
			}

			$country_code = self::normalize_country_code( (string) $server[ $header_key ] );
			if ( 'XX' !== $country_code ) {
				return $country_code;
			}
		}

		$remote_addr = isset( $server['REMOTE_ADDR'] ) ? (string) $server['REMOTE_ADDR'] : '';
		if ( $this->is_local_address( $remote_addr ) ) {
			return $this->get_local_country_fallback();
		}

		return 'XX';
	}

	/**
	 * Normalize a country code to ISO-3166 alpha-2 format.
	 */
	public static function normalize_country_code( string $country_code ): string {
		$normalized = strtoupper( preg_replace( '/[^A-Za-z]/', '', trim( $country_code ) ) ?? '' );

		if ( 2 !== strlen( $normalized ) ) {
			return 'XX';
		}

		return $normalized;
	}

	/**
	 * Detect loopback/local development addresses.
	 */
	private function is_local_address( string $remote_addr ): bool {
		return in_array( $remote_addr, array( '127.0.0.1', '::1', 'localhost' ), true );
	}

	/**
	 * Use the WooCommerce base country for local development when available.
	 */
	private function get_local_country_fallback(): string {
		if ( function_exists( 'wc_get_base_location' ) ) {
			$base_location = wc_get_base_location();
			if ( is_array( $base_location ) && isset( $base_location['country'] ) ) {
				return self::normalize_country_code( (string) $base_location['country'] );
			}
		}

		return 'XX';
	}
}
