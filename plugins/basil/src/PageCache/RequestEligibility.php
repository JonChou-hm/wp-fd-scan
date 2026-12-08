<?php
/**
 * Pre-WordPress full-page cache request safety.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Applies method, query, host, authorization, and cookie safety gates.
 */
final class RequestEligibility {

	/**
	 * Determine whether a request may consume an existing GET entry.
	 *
	 * @param string      $method          HTTP method.
	 * @param string      $query_string    Raw query string.
	 * @param string      $request_host    Validated request host.
	 * @param string      $configured_host Canonical configured site host.
	 * @param string|null $authorization   Authorization header.
	 * @param string|null $cookie_header   Raw Cookie header.
	 */
	public function can_consume(
		string $method,
		string $query_string,
		string $request_host,
		string $configured_host,
		?string $authorization,
		?string $cookie_header
	): bool {
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || '' !== $query_string ) {
			return false;
		}

		$request_host    = strtolower( $request_host );
		$configured_host = strtolower( $configured_host );
		if (
			'' === $request_host
			|| '' === $configured_host
			|| 1 === preg_match( '/[\x00-\x20\x7F]/', $request_host )
			|| ! hash_equals( $configured_host, $request_host )
		) {
			return false;
		}

		if ( null !== $authorization && '' !== trim( $authorization ) ) {
			return false;
		}

		return ! $this->has_personalization_cookie( $cookie_header );
	}

	/**
	 * Determine whether a request may generate a new GET entry.
	 *
	 * @param string      $method          HTTP method.
	 * @param string      $query_string    Raw query string.
	 * @param string      $request_host    Validated request host.
	 * @param string      $configured_host Canonical configured site host.
	 * @param string|null $authorization   Authorization header.
	 * @param string|null $cookie_header   Raw Cookie header.
	 */
	public function can_generate(
		string $method,
		string $query_string,
		string $request_host,
		string $configured_host,
		?string $authorization,
		?string $cookie_header
	): bool {
		return 'GET' === $method
			&& $this->can_consume(
				$method,
				$query_string,
				$request_host,
				$configured_host,
				$authorization,
				$cookie_header
			);
	}

	/**
	 * Detect known authentication, session, cart, and commenter cookies.
	 *
	 * @param string|null $cookie_header Raw Cookie header.
	 */
	private function has_personalization_cookie( ?string $cookie_header ): bool {
		if ( null === $cookie_header || '' === trim( $cookie_header ) ) {
			return false;
		}

		foreach ( explode( ';', $cookie_header ) as $cookie ) {
			$separator = strpos( $cookie, '=' );
			if ( false === $separator ) {
				return true;
			}

			$name = strtolower( trim( substr( $cookie, 0, $separator ) ) );
			if ( '' === $name || $this->is_personalization_cookie_name( $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Match a normalized cookie name against conservative known patterns.
	 *
	 * @param string $name Lowercase cookie name.
	 */
	private function is_personalization_cookie_name( string $name ): bool {
		$prefixes = array(
			'wordpress_',
			'wordpress_logged_in_',
			'wordpress_sec_',
			'wp-postpass_',
			'comment_author_',
			'wp_woocommerce_session_',
		);

		foreach ( $prefixes as $prefix ) {
			if ( str_starts_with( $name, $prefix ) ) {
				return true;
			}
		}

		if (
			in_array(
				$name,
				array( 'phpsessid', 'woocommerce_items_in_cart', 'woocommerce_cart_hash' ),
				true
			)
		) {
			return true;
		}

		return str_contains( $name, 'session' )
			|| str_contains( $name, 'cart' )
			|| str_contains( $name, 'auth' );
	}
}
