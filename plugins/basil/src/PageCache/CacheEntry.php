<?php
/**
 * Immutable full-page cache entry.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Carries validated metadata and raw final HTML.
 */
final class CacheEntry {

	/**
	 * Create one self-contained cache entry.
	 *
	 * @param string   $key_digest  SHA-256 cache key.
	 * @param int      $created_at  Unix creation time.
	 * @param int|null $expires_at  Unix expiration time or null.
	 * @param int      $browser_ttl Browser max-age in seconds.
	 * @param string   $content_type HTML content type.
	 * @param string   $etag         Quoted content-derived ETag.
	 * @param string   $rule_id      Winning rule UUID.
	 * @param string   $html         Raw final HTML bytes.
	 */
	public function __construct(
		public readonly string $key_digest,
		public readonly int $created_at,
		public readonly ?int $expires_at,
		public readonly int $browser_ttl,
		public readonly string $content_type,
		public readonly string $etag,
		public readonly string $rule_id,
		public readonly string $html
	) {
	}
}
