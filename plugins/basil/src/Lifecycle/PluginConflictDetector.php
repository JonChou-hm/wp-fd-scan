<?php
/**
 * Read-only detection of likely full-page cache plugin conflicts.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Lifecycle;

/**
 * Identifies active plugins that are known or explicitly described as page caches.
 */
final class PluginConflictDetector {

	/**
	 * Known WordPress.org and commercial page-cache plugin directory slugs.
	 *
	 * @var list<string>
	 */
	private const PAGE_CACHE_SLUGS = array(
		'breeze',
		'cache-enabler',
		'comet-cache',
		'hummingbird-performance',
		'litespeed-cache',
		'sg-cachepress',
		'swift-performance-lite',
		'w3-total-cache',
		'wp-fastest-cache',
		'wp-rocket',
		'wp-super-cache',
	);

	/**
	 * Return active plugin display names that may contend for advanced-cache.php.
	 *
	 * The active list and plugin metadata are supplied by the WordPress-facing
	 * caller so this classifier remains deterministic and easy to test.
	 *
	 * @param array<string>                       $active_plugins Plugin basenames.
	 * @param array<string, array<string, mixed>> $plugins        Plugin metadata by basename.
	 * @return list<string>
	 */
	public function detect( array $active_plugins, array $plugins ): array {
		$conflicts = array();

		foreach ( $active_plugins as $basename ) {
			if (
				! is_string( $basename )
				|| '' === $basename
				|| str_starts_with( $basename, 'basil/' )
			) {
				continue;
			}

			$slug_part = strtok( $basename, '/' );
			$slug      = strtolower( false !== $slug_part ? $slug_part : '' );
			$name      = isset( $plugins[ $basename ]['Name'] )
				&& is_string( $plugins[ $basename ]['Name'] )
				? trim( $plugins[ $basename ]['Name'] )
				: $basename;

			if ( ! $this->is_page_cache( $slug, $name ) ) {
				continue;
			}

			$conflicts[] = '' !== $name ? $name : $basename;
		}

		$conflicts = array_values( array_unique( $conflicts ) );
		natcasesort( $conflicts );

		return array_values( $conflicts );
	}

	/**
	 * Match a known slug or an explicit full-page/static-page cache description.
	 *
	 * @param string $slug Plugin directory slug.
	 * @param string $name Plugin display name.
	 */
	private function is_page_cache( string $slug, string $name ): bool {
		if ( in_array( $slug, self::PAGE_CACHE_SLUGS, true ) ) {
			return true;
		}

		return 1 === preg_match(
			'/\b(?:full[ -]?page|page|static)\s+cach(?:e|ing)\b/i',
			$name
		);
	}
}
