<?php
/**
 * Atomic local storage for full-page cache entries.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

use SplFileObject;
use Throwable;
use WP_Filesystem_Base;

/**
 * Restricts entry operations to one verified Basil-owned cache root.
 */
final class CacheStorage {

	public const OWNERSHIP_FILE    = '.basil-cache-owned';
	public const OWNERSHIP_CONTENT = "basil-cache-owned-v1\n";

	/**
	 * Whether the root ownership marker was verified.
	 *
	 * @var bool
	 */
	private bool $ready;

	/**
	 * Create the local cache store.
	 *
	 * @param WP_Filesystem_Base $filesystem WordPress local filesystem boundary.
	 * @param CacheEntryCodec    $codec      Guarded entry codec.
	 * @param string             $root       Absolute Basil-owned cache root.
	 */
	public function __construct(
		private readonly WP_Filesystem_Base $filesystem,
		private readonly CacheEntryCodec $codec,
		private readonly string $root
	) {
		$this->ready = $this->validate_root();
	}

	/**
	 * Determine whether ownership and directory checks passed.
	 */
	public function is_ready(): bool {
		return $this->ready;
	}

	/**
	 * Read and validate one complete entry.
	 *
	 * @param string $key_digest Canonical SHA-256 key.
	 */
	public function read( string $key_digest ): ?CacheEntry {
		$path = $this->entry_path( $key_digest );
		if (
			! $this->ready
			|| null === $path
			|| ! $this->safe_entry_path( $path )
			|| ! $this->filesystem->is_file( $path )
		) {
			return null;
		}

		$size = $this->filesystem->size( $path );
		if (
			! is_int( $size )
			|| 0 > $size
			|| CacheEntryCodec::MAX_FILE_BYTES < $size
		) {
			return null;
		}

		$bytes = $this->filesystem->get_contents( $path );
		if ( false === $bytes ) {
			return null;
		}

		try {
			return $this->codec->decode( $bytes );
		} catch ( CacheEntryException ) {
			return null;
		}
	}

	/**
	 * Publish one entry under a non-blocking per-key lock.
	 *
	 * Concurrent misses may render normally; only the lock owner writes.
	 *
	 * @param CacheEntry $entry Valid cache entry.
	 */
	public function write( CacheEntry $entry ): bool {
		$path = $this->entry_path( $entry->key_digest );
		if ( ! $this->ready || null === $path ) {
			return false;
		}

		$directory = dirname( $path );
		if (
			is_link( $directory )
			|| (
				! $this->filesystem->is_dir( $directory )
			&& ! $this->filesystem->mkdir( $directory, $this->directory_mode() )
			)
		) {
			return false;
		}

		$lock_path = $path . '.lock';
		$temp_path = null;
		$lock      = null;

		try {
			$temp_path = $directory . '/.basil-' . bin2hex( random_bytes( 16 ) ) . '.tmp';
			$lock      = new SplFileObject( $lock_path, 'c' );
			if ( ! $lock->flock( LOCK_EX | LOCK_NB ) ) {
				return false;
			}

			$bytes = $this->codec->encode( $entry );
			$temp  = new SplFileObject( $temp_path, 'x+b' );
			if ( ! $this->write_all( $temp, $bytes ) || ! $temp->fflush() ) {
				return false;
			}

			$this->filesystem->chmod( $temp_path, $this->file_mode() );

			return $this->filesystem->move( $temp_path, $path, true );
		} catch ( Throwable ) {
			return false;
		} finally {
			if ( null !== $temp_path && $this->filesystem->is_file( $temp_path ) ) {
				$this->filesystem->delete( $temp_path, false, 'f' );
			}

			if ( $lock instanceof SplFileObject ) {
				$lock->flock( LOCK_UN );
			}
		}
	}

	/**
	 * Delete one owned entry without touching its parent or foreign files.
	 *
	 * @param string $key_digest Canonical SHA-256 key.
	 */
	public function delete( string $key_digest ): bool {
		$path = $this->entry_path( $key_digest );
		if ( ! $this->ready || null === $path || ! $this->safe_entry_path( $path ) ) {
			return false;
		}

		return ! $this->filesystem->is_file( $path )
			|| $this->filesystem->delete( $path, false, 'f' );
	}

	/**
	 * Write all bytes to a same-filesystem temporary stream.
	 *
	 * @param SplFileObject $file  Temporary file.
	 * @param string        $bytes Encoded entry bytes.
	 */
	private function write_all( SplFileObject $file, string $bytes ): bool {
		$length  = strlen( $bytes );
		$written = 0;
		while ( $written < $length ) {
			$count = $file->fwrite( substr( $bytes, $written ) );
			if ( false === $count || 0 === $count ) {
				return false;
			}

			$written += $count;
		}

		return true;
	}

	/**
	 * Resolve a digest to an owned bucket path.
	 *
	 * @param string $key_digest Canonical SHA-256 key.
	 */
	private function entry_path( string $key_digest ): ?string {
		if ( 1 !== preg_match( '/\A[0-9a-f]{64}\z/D', $key_digest ) ) {
			return null;
		}

		return $this->root . '/' . substr( $key_digest, 0, 2 ) . '/' . $key_digest . '.php';
	}

	/**
	 * Reject entry files and shard directories redirected through symlinks.
	 *
	 * @param string $path Canonical entry path.
	 */
	private function safe_entry_path( string $path ): bool {
		return ! is_link( $this->root )
			&& ! is_link( dirname( $path ) )
			&& ! is_link( $path );
	}

	/**
	 * Verify an absolute, non-root directory and exact ownership marker.
	 */
	private function validate_root(): bool {
		if (
			'' === $this->root
			|| DIRECTORY_SEPARATOR !== $this->root[0]
			|| DIRECTORY_SEPARATOR === $this->root
			|| str_contains( $this->root, "\0" )
			|| preg_match( '#(?:\A|/)\.\.(?:/|\z)#D', $this->root )
			|| is_link( $this->root )
			|| ! $this->filesystem->is_dir( $this->root )
		) {
			return false;
		}

		$marker = $this->filesystem->get_contents( $this->root . '/' . self::OWNERSHIP_FILE );

		return self::OWNERSHIP_CONTENT === $marker;
	}

	/**
	 * Return the configured WordPress directory mode or its safe default.
	 */
	private function directory_mode(): int {
		return defined( 'FS_CHMOD_DIR' ) ? FS_CHMOD_DIR : 0755;
	}

	/**
	 * Return the configured WordPress file mode or its safe default.
	 */
	private function file_mode(): int {
		return defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
	}
}
