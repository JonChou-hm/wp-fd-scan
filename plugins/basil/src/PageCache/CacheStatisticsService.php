<?php
/**
 * Read-only statistics for the active page-cache generation.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use BasilCache\Lifecycle\CacheDirectoryService;
use WP_Filesystem_Base;

/**
 * Counts canonical cache entries without decoding or executing their content.
 */
final class CacheStatisticsService {

	/**
	 * Create the statistics reader.
	 *
	 * @param WP_Filesystem_Base    $filesystem  Read-only filesystem connection.
	 * @param CacheDirectoryService $directories Owned cache-directory boundary.
	 */
	public function __construct(
		private readonly WP_Filesystem_Base $filesystem,
		private readonly CacheDirectoryService $directories
	) {
	}

	/**
	 * Return exact active-entry totals or an unavailable result.
	 *
	 * @return array{available: bool, entries: int, bytes: int}
	 */
	public function inspect(): array {
		$empty = array(
			'available' => false,
			'entries'   => 0,
			'bytes'     => 0,
		);
		if ( ! $this->directories->is_ready() ) {
			return $empty;
		}

		$buckets = $this->filesystem->dirlist( $this->directories->active_path() );
		if ( ! is_array( $buckets ) ) {
			return $empty;
		}

		$entries = 0;
		$bytes   = 0;
		foreach ( $buckets as $bucket ) {
			if ( $this->is_canonical_link( $bucket, $this->directories->active_path(), 2 ) ) {
				return $empty;
			}

			if ( ! $this->is_bucket( $bucket ) ) {
				continue;
			}

			$bucket_name = $bucket['name'];
			$files       = $this->filesystem->dirlist(
				$this->directories->active_path() . '/' . $bucket_name
			);
			if ( ! is_array( $files ) ) {
				return $empty;
			}

			foreach ( $files as $file ) {
				$bucket_path = $this->directories->active_path() . '/' . $bucket_name;
				if ( $this->is_canonical_link( $file, $bucket_path, 68 ) ) {
					return $empty;
				}

				$size = $this->entry_size( $file, $bucket_name );
				if ( null === $size ) {
					continue;
				}

				$entries = PHP_INT_MAX === $entries ? PHP_INT_MAX : $entries + 1;
				$bytes   = PHP_INT_MAX - $bytes < $size ? PHP_INT_MAX : $bytes + $size;
			}
		}

		return array(
			'available' => true,
			'entries'   => $entries,
			'bytes'     => $bytes,
		);
	}

	/**
	 * Detect a canonical cache name redirected through a symbolic link.
	 *
	 * @param mixed  $item            WordPress Filesystem directory-list item.
	 * @param string $parent_path     Validated parent directory.
	 * @param int    $expected_length Canonical name length.
	 */
	private function is_canonical_link(
		mixed $item,
		string $parent_path,
		int $expected_length
	): bool {
		if (
			! is_array( $item )
			|| ! isset( $item['name'] )
			|| ! is_string( $item['name'] )
			|| strlen( $item['name'] ) !== $expected_length
		) {
			return false;
		}

		$pattern = 2 === $expected_length
			? '/\A[0-9a-f]{2}\z/D'
			: '/\A[0-9a-f]{64}\.php\z/D';

		return 1 === preg_match( $pattern, $item['name'] )
			&& is_link( $parent_path . '/' . $item['name'] );
	}

	/**
	 * Validate one canonical two-character shard directory.
	 *
	 * @param mixed $item WordPress Filesystem directory-list item.
	 */
	private function is_bucket( mixed $item ): bool {
		return is_array( $item )
			&& isset( $item['type'], $item['name'] )
			&& 'd' === $item['type']
			&& is_string( $item['name'] )
			&& 1 === preg_match( '/\A[0-9a-f]{2}\z/D', $item['name'] );
	}

	/**
	 * Return the bounded size of one canonical entry file.
	 *
	 * @param mixed  $item        WordPress Filesystem directory-list item.
	 * @param string $bucket_name Validated shard name.
	 */
	private function entry_size( mixed $item, string $bucket_name ): ?int {
		if (
			! is_array( $item )
			|| ! isset( $item['type'], $item['name'], $item['size'] )
			|| 'f' !== $item['type']
			|| ! is_string( $item['name'] )
			|| 1 !== preg_match( '/\A[0-9a-f]{64}\.php\z/D', $item['name'] )
			|| ! str_starts_with( $item['name'], $bucket_name )
		) {
			return null;
		}

		$size = $item['size'];
		if ( is_int( $size ) ) {
			return 0 <= $size ? $size : null;
		}

		if ( ! is_string( $size ) || ! ctype_digit( $size ) ) {
			return null;
		}

		$canonical = ltrim( $size, '0' );
		$canonical = '' === $canonical ? '0' : $canonical;
		$maximum   = (string) PHP_INT_MAX;
		if (
			strlen( $canonical ) > strlen( $maximum )
			|| (
				strlen( $canonical ) === strlen( $maximum )
				&& 0 < strcmp( $canonical, $maximum )
			)
		) {
			return null;
		}

		return (int) $canonical;
	}
}
