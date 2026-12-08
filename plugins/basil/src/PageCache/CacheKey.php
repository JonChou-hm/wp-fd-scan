<?php
/**
 * Full-page cache key derivation.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Builds a SHA-256 key from canonical site and request components.
 */
final class CacheKey {

	private const MAX_PATH_BYTES = 8192;

	/**
	 * Build a cache-key digest.
	 *
	 * Null separators make component boundaries unambiguous. Request methods
	 * are intentionally absent so GET and HEAD share an entry.
	 *
	 * @param string $scheme    HTTP or HTTPS.
	 * @param string $site_host Canonical configured host with optional port.
	 * @param string $path      Exact queryless request path.
	 * @throws CacheEntryException When a component is not canonical and safe.
	 */
	public function build( string $scheme, string $site_host, string $path ): string {
		$scheme = strtolower( $scheme );
		$host   = strtolower( $site_host );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$this->fail( 'invalid_scheme' );
		}

		if ( ! $this->is_valid_host( $host ) ) {
			$this->fail( 'invalid_host' );
		}

		if (
			'' === $path
			|| '/' !== $path[0]
			|| self::MAX_PATH_BYTES < strlen( $path )
			|| false !== strpbrk( $path, '?#\\' )
			|| 1 === preg_match( '/[\x00-\x20\x7F]/', $path )
		) {
			$this->fail( 'invalid_path' );
		}

		return hash( 'sha256', $scheme . "\0" . $host . "\0" . $path );
	}

	/**
	 * Validate a canonical DNS, IPv4, or bracketed IPv6 host and optional port.
	 *
	 * @param string $host Canonical site host.
	 */
	private function is_valid_host( string $host ): bool {
		$hostname = $host;
		$port     = null;

		if ( str_starts_with( $host, '[' ) ) {
			$matched = preg_match( '/\A\[([^]]+)\](?::([0-9]{1,5}))?\z/D', $host, $parts );
			if (
				1 !== $matched
				|| false === filter_var( $parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 )
			) {
				return false;
			}

			$hostname = $parts[1];
			$port     = $parts[2] ?? null;
		} else {
			$matched = preg_match( '/\A([^:]+)(?::([0-9]{1,5}))?\z/D', $host, $parts );
			if ( 1 !== $matched ) {
				return false;
			}

			$hostname = $parts[1];
			$port     = $parts[2] ?? null;
			$is_ip    = false !== filter_var( $hostname, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 );
			$is_name  = false !== filter_var(
				$hostname,
				FILTER_VALIDATE_DOMAIN,
				FILTER_FLAG_HOSTNAME
			);
			if ( ! $is_ip && ! $is_name ) {
				return false;
			}
		}

		return null === $port || ( 1 <= (int) $port && 65535 >= (int) $port );
	}

	/**
	 * Stop key generation with a stable reason.
	 *
	 * @param string $reason Stable failure reason.
	 * @throws CacheEntryException Always.
	 */
	private function fail( string $reason ): never {
		$failure = CacheEntryException::for_reason( $reason );

		throw $failure;
	}
}
