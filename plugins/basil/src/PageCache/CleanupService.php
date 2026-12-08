<?php
/**
 * Bounded cleanup of expired entries and retired cache generations.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use BasilCache\Lifecycle\CacheDirectoryService;
use SplFileObject;
use Throwable;
use WP_Filesystem_Base;

/**
 * Deletes at most one declared batch inside verifiably Basil-owned paths.
 */
final class CleanupService {

	public const MAX_BATCH = 200;

	/**
	 * Create the cleanup boundary.
	 *
	 * @param WP_Filesystem_Base    $filesystem  WordPress filesystem connection.
	 * @param CacheDirectoryService $directories Owned cache generation manager.
	 * @param CacheEntryCodec       $codec       Guarded entry decoder.
	 */
	public function __construct(
		private readonly WP_Filesystem_Base $filesystem,
		private readonly CacheDirectoryService $directories,
		private readonly CacheEntryCodec $codec
	) {
	}

	/**
	 * Run one bounded cleanup batch and return its next active-entry cursor.
	 *
	 * @param int         $limit  Maximum items deleted and active entries inspected.
	 * @param int         $now    Current Unix timestamp.
	 * @param string|null $cursor Prior active shard cursor.
	 * @return array<string, int|string|null>
	 * @phpstan-return array{deleted: int, inspected: int, cursor: string|null}
	 */
	public function run( int $limit, int $now, ?string $cursor ): array {
		if (
			1 > $limit
			|| self::MAX_BATCH < $limit
			|| 0 > $now
			|| ! $this->valid_cursor( $cursor )
			|| ! $this->valid_root()
		) {
			return array(
				'deleted'   => 0,
				'inspected' => 0,
				'cursor'    => $cursor,
			);
		}

		$deleted = $this->clean_retired( $limit );
		if ( $deleted >= $limit || ! $this->directories->is_ready() ) {
			return array(
				'deleted'   => $deleted,
				'inspected' => 0,
				'cursor'    => $cursor,
			);
		}

		$active = $this->clean_active( $limit - $deleted, $now, $cursor );

		return array(
			'deleted'   => $deleted + $active['deleted'],
			'inspected' => $active['inspected'],
			'cursor'    => $active['cursor'],
		);
	}

	/**
	 * Remove retired generation contents in deterministic post-order.
	 *
	 * @param int $limit Maximum deletion count.
	 */
	private function clean_retired( int $limit ): int {
		$items = $this->items( $this->root() );
		if ( null === $items ) {
			return 0;
		}

		$deleted = 0;
		foreach ( $items as $item_key => $item ) {
			if ( $deleted >= $limit ) {
				break;
			}

			$name = $this->item_name( $item_key, $item );
			if (
				null === $name
				|| 1 !== preg_match(
					'/\Aretired-[0-9]{14}-[0-9a-f]{16}\z/D',
					$name
				)
			) {
				continue;
			}

			$path = $this->root() . '/' . $name;
			if ( ! $this->owned_generation( $path ) ) {
				continue;
			}

			$deleted += $this->clean_tree( $path, $limit - $deleted, true );
			if ( $deleted >= $limit || ! $this->generation_has_only_marker( $path ) ) {
				continue;
			}

			if ( $this->filesystem->delete( $path, true ) ) {
				++$deleted;
			} elseif ( $this->filesystem->is_dir( $path ) ) {
				$this->restore_generation_marker( $path );
			}
		}

		return $deleted;
	}

	/**
	 * Delete children of one owned retired path without crossing a symlink.
	 *
	 * @param string $path        Exact path under an owned retired generation.
	 * @param int    $limit       Remaining deletion count.
	 * @param bool   $keep_marker Whether to retain the generation marker.
	 */
	private function clean_tree( string $path, int $limit, bool $keep_marker = false ): int {
		if ( 1 > $limit || ! $this->within_root( $path ) ) {
			return 0;
		}

		$items = $this->items( $path );
		if ( null === $items ) {
			return 0;
		}

		$deleted = 0;
		foreach ( $items as $item_key => $item ) {
			if ( $deleted >= $limit ) {
				break;
			}

			$name = $this->item_name( $item_key, $item );
			if (
				null === $name
				|| ! $this->valid_item_name( $name )
				|| ( $keep_marker && CacheStorage::OWNERSHIP_FILE === $name )
			) {
				continue;
			}

			$child = $path . '/' . $name;
			$type  = isset( $item['type'] ) && is_string( $item['type'] )
				? $item['type']
				: '';
			if ( is_link( $child ) || 'd' !== $type ) {
				if ( $this->filesystem->delete( $child, false, 'f' ) ) {
					++$deleted;
				}

				continue;
			}

			$deleted += $this->clean_tree( $child, $limit - $deleted );
			if (
				$deleted < $limit
				&& $this->directory_is_empty( $child )
				&& $this->filesystem->delete( $child, false, 'd' )
			) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Inspect a bounded active-entry window and delete corrupt or expired files.
	 *
	 * @param int         $limit  Maximum inspections and deletions.
	 * @param int         $now    Current Unix timestamp.
	 * @param string|null $cursor Prior active shard cursor.
	 * @return array{deleted: int, inspected: int, cursor: string|null}
	 */
	private function clean_active( int $limit, int $now, ?string $cursor ): array {
		$cursor_bucket = null;
		$cursor_digest = null;
		if ( null !== $cursor ) {
			$cursor_bucket = substr( $cursor, 0, 2 );
			$cursor_digest = substr( $cursor, 3 );
		}

		$buckets = $this->items( $this->directories->active_path() );
		if ( null === $buckets ) {
			return array(
				'deleted'   => 0,
				'inspected' => 0,
				'cursor'    => $cursor,
			);
		}

		$deleted     = 0;
		$inspected   = 0;
		$next_cursor = null;
		$stopped     = false;
		foreach ( $buckets as $bucket_key => $bucket_item ) {
			$bucket = $this->item_name( $bucket_key, $bucket_item );
			$type   = isset( $bucket_item['type'] ) && is_string( $bucket_item['type'] )
				? $bucket_item['type']
				: '';
			if (
				null === $bucket
				|| 1 !== preg_match( '/\A[0-9a-f]{2}\z/D', $bucket )
				|| 'd' !== $type
				|| ( null !== $cursor_bucket && $bucket < $cursor_bucket )
			) {
				continue;
			}

			$bucket_path = $this->directories->active_path() . '/' . $bucket;
			if ( is_link( $bucket_path ) ) {
				continue;
			}

			$files = $this->items( $bucket_path );
			if ( null === $files ) {
				continue;
			}

			foreach ( $files as $file_key => $file_item ) {
				$name = $this->item_name( $file_key, $file_item );
				if ( null === $name ) {
					continue;
				}

				if ( $inspected >= $limit || $deleted >= $limit ) {
					$stopped = true;
					break 2;
				}

				if ( 1 !== preg_match( '/\A([0-9a-f]{64})\.php\z/D', $name, $matches ) ) {
					continue;
				}

				$digest = $matches[1];
				if (
					null !== $cursor_bucket
					&& $bucket === $cursor_bucket
					&& null !== $cursor_digest
					&& $digest <= $cursor_digest
				) {
					continue;
				}

				++$inspected;
				$next_cursor = $bucket . ':' . $digest;
				if ( $this->delete_if_stale( $bucket, $digest, $now ) ) {
					++$deleted;
				}
			}
		}

		return array(
			'deleted'   => $deleted,
			'inspected' => $inspected,
			'cursor'    => $stopped ? $next_cursor : null,
		);
	}

	/**
	 * Delete one corrupt, mismatched, or expired entry under its per-key lock.
	 *
	 * @param string $bucket Two-character digest bucket.
	 * @param string $digest Complete key digest.
	 * @param int    $now    Current Unix timestamp.
	 */
	private function delete_if_stale( string $bucket, string $digest, int $now ): bool {
		$path = $this->directories->active_path() . '/' . $bucket . '/' . $digest . '.php';
		if (
			! $this->within_active( $path )
			|| is_link( dirname( $path ) )
			|| is_link( $path )
			|| is_link( $path . '.lock' )
			|| ! $this->filesystem->is_file( $path )
		) {
			return false;
		}

		$lock = null;
		try {
			$lock = new SplFileObject( $path . '.lock', 'c' );
			if ( ! $lock->flock( LOCK_EX | LOCK_NB ) ) {
				return false;
			}

			$size = $this->filesystem->size( $path );
			if ( ! is_int( $size ) || 0 > $size ) {
				return false;
			}

			if ( CacheEntryCodec::MAX_FILE_BYTES < $size ) {
				return $this->filesystem->delete( $path, false, 'f' );
			}

			$bytes = $this->filesystem->get_contents( $path );
			if ( false === $bytes ) {
				return false;
			}

			$delete = false;
			try {
				$entry  = $this->codec->decode( $bytes );
				$delete = $digest !== $entry->key_digest
					|| ( null !== $entry->expires_at && $entry->expires_at <= $now );
			} catch ( CacheEntryException ) {
				$delete = true;
			}

			return $delete && $this->filesystem->delete( $path, false, 'f' );
		} catch ( Throwable ) {
			return false;
		} finally {
			if ( $lock instanceof SplFileObject ) {
				$lock->flock( LOCK_UN );
			}
		}
	}

	/**
	 * Confirm the exact root marker and a safe root path.
	 */
	private function valid_root(): bool {
		$root     = $this->root();
		$absolute = str_starts_with( $root, '/' )
			|| 1 === preg_match( '/\A[A-Za-z]:\//D', $root );

		return $this->directories->owns_root()
			&& '' !== $root
			&& '/' !== $root
			&& 1 !== preg_match( '/\A[A-Za-z]:\/\z/D', $root )
			&& $absolute
			&& ! str_contains( $root, "\0" )
			&& ! str_contains( $root, '/../' );
	}

	/**
	 * Confirm one retired generation's exact ownership marker.
	 *
	 * @param string $path Retired generation path.
	 */
	private function owned_generation( string $path ): bool {
		return $this->within_root( $path )
			&& ! is_link( $path )
			&& $this->filesystem->is_dir( $path )
			&& CacheStorage::OWNERSHIP_CONTENT === $this->filesystem->get_contents(
				$path . '/' . CacheStorage::OWNERSHIP_FILE
			);
	}

	/**
	 * Check whether only the retained generation marker remains.
	 *
	 * @param string $path Retired generation path.
	 */
	private function generation_has_only_marker( string $path ): bool {
		$items = $this->items( $path );
		if ( ! is_array( $items ) || 1 !== count( $items ) ) {
			return false;
		}

		$item_key = array_key_first( $items );
		if ( null === $item_key ) {
			return false;
		}

		return CacheStorage::OWNERSHIP_FILE === $this->item_name(
			$item_key,
			$items[ $item_key ]
		);
	}

	/**
	 * Restore the marker after a partially failed empty-generation deletion.
	 *
	 * @param string $path Retired generation path.
	 */
	private function restore_generation_marker( string $path ): void {
		$marker = $path . '/' . CacheStorage::OWNERSHIP_FILE;
		if ( CacheStorage::OWNERSHIP_CONTENT === $this->filesystem->get_contents( $marker ) ) {
			return;
		}

		$mode = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
		$this->filesystem->put_contents( $marker, CacheStorage::OWNERSHIP_CONTENT, $mode );
	}

	/**
	 * Return sorted directory metadata or null on failure.
	 *
	 * @param string $path Directory path.
	 * @return array<int|string, array<string, mixed>>|null
	 */
	private function items( string $path ): ?array {
		$items = $this->filesystem->dirlist( $path, true, false );
		if ( ! is_array( $items ) ) {
			return null;
		}

		uasort(
			$items,
			static function ( array $left, array $right ): int {
				$left_name  = isset( $left['name'] ) && is_string( $left['name'] )
					? $left['name']
					: '';
				$right_name = isset( $right['name'] ) && is_string( $right['name'] )
					? $right['name']
					: '';

				return strcmp( $left_name, $right_name );
			}
		);

		return $items;
	}

	/**
	 * Read an exact entry name without relying on PHP's numeric-key coercion.
	 *
	 * @param int|string           $key  Directory-list array key.
	 * @param array<string, mixed> $item Directory-list metadata.
	 */
	private function item_name( int|string $key, array $item ): ?string {
		if ( isset( $item['name'] ) && is_string( $item['name'] ) ) {
			return $item['name'];
		}

		return is_string( $key ) ? $key : null;
	}

	/**
	 * Confirm a directory has no remaining items.
	 *
	 * @param string $path Directory path.
	 */
	private function directory_is_empty( string $path ): bool {
		$items = $this->items( $path );

		return array() === $items;
	}

	/**
	 * Reject ambiguous directory entry names.
	 *
	 * @param string $name Immediate child name.
	 */
	private function valid_item_name( string $name ): bool {
		return '' !== $name
			&& '.' !== $name
			&& '..' !== $name
			&& false === strpbrk( $name, "/\\\0\r\n" );
	}

	/**
	 * Confirm a path is a strict descendant of Basil's root.
	 *
	 * @param string $path Candidate path.
	 */
	private function within_root( string $path ): bool {
		return str_starts_with( $path, $this->root() . '/' )
			&& ! str_contains( $path, '/../' )
			&& ! str_contains( $path, "\0" );
	}

	/**
	 * Confirm a path is a strict descendant of the active generation.
	 *
	 * @param string $path Candidate entry path.
	 */
	private function within_active( string $path ): bool {
		return str_starts_with( $path, $this->directories->active_path() . '/' )
			&& $this->within_root( $path );
	}

	/**
	 * Validate the persisted shard cursor.
	 *
	 * @param string|null $cursor Candidate cursor.
	 */
	private function valid_cursor( ?string $cursor ): bool {
		return null === $cursor
			|| 1 === preg_match( '/\A[0-9a-f]{2}:[0-9a-f]{64}\z/D', $cursor );
	}

	/**
	 * Return Basil's owned cache root.
	 */
	private function root(): string {
		return dirname( $this->directories->active_path() );
	}
}
