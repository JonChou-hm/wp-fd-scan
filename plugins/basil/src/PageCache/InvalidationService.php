<?php
/**
 * Correctness-first full and single-URL cache invalidation.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use BasilCache\Lifecycle\CacheDirectoryService;

/**
 * Rotates the active generation or deletes one validated same-site entry.
 */
final class InvalidationService {

	public const RESULT_PURGED      = 'purged';
	public const RESULT_INVALID_URL = 'invalid_url';
	public const RESULT_FOREIGN_URL = 'foreign_url';
	public const RESULT_UNAVAILABLE = 'unavailable';

	/**
	 * Create the invalidation boundary.
	 *
	 * @param CacheDirectoryService $directories Owned generation manager.
	 * @param CacheStorage          $storage     Owned entry storage.
	 * @param CacheKey              $keys        Canonical cache key builder.
	 * @param string                $site_url    Configured WordPress home URL.
	 */
	public function __construct(
		private readonly CacheDirectoryService $directories,
		private readonly CacheStorage $storage,
		private readonly CacheKey $keys,
		private readonly string $site_url
	) {
	}

	/**
	 * Atomically retire the complete active generation.
	 */
	public function purge_all(): bool {
		return $this->directories->rotate();
	}

	/**
	 * Delete only the entry addressed by an absolute, queryless same-site URL.
	 *
	 * @param string $url User-supplied absolute URL after field-level unslashing.
	 */
	public function purge_url( string $url ): string {
		if ( '' === $url || trim( $url ) !== $url ) {
			return self::RESULT_INVALID_URL;
		}

		$site   = $this->parse_url( $this->site_url );
		$target = $this->parse_url( $url );
		if ( null === $site || null === $target ) {
			return self::RESULT_INVALID_URL;
		}

		if (
			$site['scheme'] !== $target['scheme']
			|| $site['host'] !== $target['host']
			|| $site['port'] !== $target['port']
		) {
			return self::RESULT_FOREIGN_URL;
		}

		try {
			$key = $this->keys->build(
				$site['scheme'],
				$this->key_host( $site ),
				$target['path']
			);
		} catch ( CacheEntryException ) {
			return self::RESULT_INVALID_URL;
		}

		return $this->storage->delete( $key )
			? self::RESULT_PURGED
			: self::RESULT_UNAVAILABLE;
	}

	/**
	 * Parse only absolute HTTP URLs without credentials, queries, or fragments.
	 *
	 * @param string $url Candidate URL.
	 * @return array<string, int|string|null>|null
	 * @phpstan-return array{
	 *     scheme: string, host: string, port: int,
	 *     explicit_port: int|null, path: string
	 * }|null
	 */
	private function parse_url( string $url ): ?array {
		$parts = wp_parse_url( $url );
		if (
			! is_array( $parts )
			|| ! isset( $parts['scheme'], $parts['host'] )
			|| ! is_string( $parts['scheme'] )
			|| ! is_string( $parts['host'] )
			|| array_key_exists( 'user', $parts )
			|| array_key_exists( 'pass', $parts )
			|| array_key_exists( 'query', $parts )
			|| array_key_exists( 'fragment', $parts )
		) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
			return null;
		}

		$explicit_port = $parts['port'] ?? null;
		if ( null !== $explicit_port && ! is_int( $explicit_port ) ) {
			return null;
		}

		$path = $parts['path'] ?? '/';
		if ( ! is_string( $path ) || '' === $path ) {
			$path = '/';
		}

		return array(
			'scheme'        => $scheme,
			'host'          => $host,
			'port'          => $explicit_port ?? ( 'https' === $scheme ? 443 : 80 ),
			'explicit_port' => $explicit_port,
			'path'          => $path,
		);
	}

	/**
	 * Build the exact configured host component used by cache keys.
	 *
	 * @param array<string, int|string|null> $site Parsed site URL.
	 * @phpstan-param array{
	 *     scheme: string, host: string, port: int,
	 *     explicit_port: int|null, path: string
	 * } $site
	 */
	private function key_host( array $site ): string {
		$host = $site['host'];
		if ( str_contains( $host, ':' ) && ! str_starts_with( $host, '[' ) ) {
			$host = '[' . $host . ']';
		}

		return null === $site['explicit_port']
			? $host
			: $host . ':' . $site['explicit_port'];
	}
}
