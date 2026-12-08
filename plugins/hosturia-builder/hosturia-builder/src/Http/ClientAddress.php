<?php
/**
 * Visitor address for rate limits.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The visitor's address, and a simple per-minute limit keyed on it.
 *
 * Uses REMOTE_ADDR. A proxy header (for example CF-Connecting-IP behind
 * Cloudflare) is used only when the site owner names it with the filter
 * hosturia_builder/client_ip_header, and only when the request really comes
 * from a proxy (a private or local REMOTE_ADDR, or one the filter
 * hosturia_builder/trusted_proxies lists), so visitors cannot fake it.
 * IPv6 clients usually own a whole /64, so they are counted per network.
 */
final class ClientAddress {

	/**
	 * Rate-limit key of the current visitor.
	 */
	public static function bucket(): string {
		$remote = self::address();
		if ( false !== filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return bin2hex( substr( (string) inet_pton( $remote ), 0, 8 ) ) . '/64';
		}

		return $remote;
	}

	/**
	 * The visitor's IP address (see the class comment for proxies).
	 */
	public static function address(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Request header that carries the visitor's address behind a proxy,
		 * for example 'CF-Connecting-IP' (Cloudflare) or 'X-Forwarded-For'.
		 *
		 * @param string $header Header name. Default '' (use REMOTE_ADDR only).
		 */
		$header = (string) apply_filters( 'hosturia_builder/client_ip_header', '' );
		$key    = 'HTTP_' . strtoupper( str_replace( '-', '_', sanitize_key( $header ) ) );
		if ( '' === $header || ! isset( $_SERVER[ $key ] ) || ! self::is_proxy( $remote ) ) {
			return $remote;
		}

		// X-Forwarded-For may list several addresses: the first is the visitor.
		$forwarded = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) )[0] );

		return false !== filter_var( $forwarded, FILTER_VALIDATE_IP ) ? $forwarded : $remote;
	}

	/**
	 * Whether a request address is a proxy in front of the site: local or
	 * private, or listed by the filter.
	 *
	 * @param string $remote REMOTE_ADDR.
	 */
	private static function is_proxy( string $remote ): bool {
		if ( false === filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		/**
		 * Addresses of proxies allowed to set the visitor address header (besides local and private ones).
		 *
		 * @param string[] $proxies IP addresses.
		 */
		$proxies = (array) apply_filters( 'hosturia_builder/trusted_proxies', array() );

		return in_array( $remote, $proxies, true ) || false === filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Count one request; false once the visitor went over the limit.
	 *
	 * @param string $scope Name of what is limited (form, ...).
	 * @param int    $limit Requests allowed per window.
	 * @param int    $window Window in seconds.
	 */
	public static function within_limit( string $scope, int $limit, int $window = MINUTE_IN_SECONDS ): bool {
		$key   = 'hosturia_builder_rl_' . md5( $scope . '|' . self::bucket() );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );

		return true;
	}
}
