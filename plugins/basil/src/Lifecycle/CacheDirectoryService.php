<?php
/**
 * Basil-owned cache-directory lifecycle.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Lifecycle;

use BasilCache\PageCache\CacheStorage;
use Throwable;
use WP_Filesystem_Base;

/**
 * Creates, rotates, and removes only verifiably Basil-owned cache directories.
 */
final class CacheDirectoryService {

	public const ROOT_MARKER         = '.basil-cache-root-owned';
	public const ROOT_MARKER_CONTENT = "basil-cache-root-owned-v1\n";

	/**
	 * Resolve local storage without creating upload directories during plugin load.
	 */
	public static function uploads_directory(): string {
		$uploads = wp_upload_dir( null, false );

		return empty( $uploads['error'] ) && is_string( $uploads['basedir'] )
			? $uploads['basedir']
			: '';
	}

	/**
	 * Create the cache-directory boundary.
	 *
	 * @param WP_Filesystem_Base $filesystem WordPress filesystem connection.
	 * @param string             $content_dir Absolute configured uploads base directory.
	 */
	public function __construct(
		private readonly WP_Filesystem_Base $filesystem,
		private readonly string $content_dir
	) {
	}

	/**
	 * Create and mark the root and active generation without claiming foreign paths.
	 */
	public function prepare(): bool {
		if ( ! $this->valid_content_dir() ) {
			return false;
		}

		if (
			! $this->filesystem->is_dir( $this->normalized_content_dir() )
			&& ! $this->filesystem->mkdir(
				$this->normalized_content_dir(),
				$this->directory_mode()
			)
		) {
			return false;
		}

		if (
			$this->filesystem->exists( $this->cache_parent() )
			&& ! $this->filesystem->is_dir( $this->cache_parent() )
		) {
			return false;
		}

		if (
			! $this->filesystem->exists( $this->cache_parent() )
			&& ! $this->filesystem->mkdir( $this->cache_parent(), $this->directory_mode() )
		) {
			return false;
		}

		$root_created = false;
		if ( $this->filesystem->exists( $this->root() ) ) {
			if ( ! $this->owned_root() ) {
				return false;
			}
		} else {
			if ( ! $this->filesystem->mkdir( $this->root(), $this->directory_mode() ) ) {
				return false;
			}

			$root_created = true;
			if ( ! $this->write_root_marker() ) {
				$this->delete_owned_tree( $this->root() );

				return false;
			}
		}

		if ( $this->filesystem->exists( $this->active() ) ) {
			return $this->owned_active();
		}

		if ( $this->create_owned_generation( $this->active() ) ) {
			return true;
		}

		if ( $root_created && $this->owned_root() ) {
			$this->delete_owned_tree( $this->root() );
		}

		return false;
	}

	/**
	 * Confirm both ownership markers before runtime use.
	 */
	public function is_ready(): bool {
		return $this->valid_content_dir() && $this->owned_root() && $this->owned_active();
	}

	/**
	 * Confirm the root marker independently from active-generation health.
	 */
	public function owns_root(): bool {
		return $this->valid_content_dir() && $this->owned_root();
	}

	/**
	 * Atomically replace the active generation and retain the prior one for cleanup.
	 */
	public function rotate(): bool {
		if ( ! $this->is_ready() ) {
			return false;
		}

		try {
			$suffix = gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 8 ) );
		} catch ( Throwable ) {
			return false;
		}

		$pending = $this->root() . '/.pending-' . $suffix;
		$retired = $this->root() . '/retired-' . $suffix;
		if ( ! $this->create_owned_generation( $pending ) ) {
			return false;
		}

		if ( ! $this->filesystem->move( $this->active(), $retired, false ) ) {
			$this->delete_owned_generation( $pending );

			return false;
		}

		if ( $this->filesystem->move( $pending, $this->active(), false ) ) {
			return $this->is_ready();
		}

		$this->filesystem->move( $retired, $this->active(), false );
		$this->delete_owned_generation( $pending );

		return false;
	}

	/**
	 * Remove the complete cache root only when its exact root marker is present.
	 */
	public function remove_all(): bool {
		if ( ! $this->filesystem->exists( $this->root() ) ) {
			return true;
		}

		if ( ! $this->valid_content_dir() || ! $this->owned_root() ) {
			return false;
		}

		return $this->delete_owned_tree( $this->root() );
	}

	/**
	 * Return the active generation path used by cache storage and the drop-in.
	 */
	public function active_path(): string {
		return $this->active();
	}

	/**
	 * Create a marked generation directory.
	 *
	 * @param string $path Exact child generation path.
	 */
	private function create_owned_generation( string $path ): bool {
		if ( ! $this->is_generation_path( $path ) || $this->filesystem->exists( $path ) ) {
			return false;
		}

		if ( ! $this->filesystem->mkdir( $path, $this->directory_mode() ) ) {
			return false;
		}

		$written = $this->filesystem->put_contents(
			$path . '/' . CacheStorage::OWNERSHIP_FILE,
			CacheStorage::OWNERSHIP_CONTENT,
			$this->file_mode()
		);
		if ( ! $written ) {
			$this->filesystem->delete( $path, true );
		}

		return $written;
	}

	/**
	 * Delete one temporary generation only after validating its path and marker.
	 *
	 * @param string $path Exact generation path.
	 */
	private function delete_owned_generation( string $path ): bool {
		if ( ! $this->is_generation_path( $path ) || ! $this->owned_generation( $path ) ) {
			return false;
		}

		return $this->delete_owned_tree( $path );
	}

	/**
	 * Delete one owned tree without descending through a symlink.
	 *
	 * @param string $path Exact root or descendant directory.
	 */
	private function delete_owned_tree( string $path ): bool {
		if ( ! $this->within_root( $path ) || is_link( $path ) ) {
			return false;
		}

		$items = $this->filesystem->dirlist( $path, true, false );
		if ( ! is_array( $items ) ) {
			return false;
		}

		foreach ( $items as $key => $item ) {
			$name = isset( $item['name'] ) && is_string( $item['name'] )
				? $item['name']
				: ( is_string( $key ) ? $key : '' );
			if ( ! $this->valid_item_name( $name ) ) {
				return false;
			}

			$child = $path . '/' . $name;
			$type  = isset( $item['type'] ) && is_string( $item['type'] )
				? $item['type']
				: '';
			if ( is_link( $child ) || 'd' !== $type ) {
				if ( ! $this->filesystem->delete( $child, false, 'f' ) ) {
					return false;
				}

				continue;
			}

			if ( ! $this->delete_owned_tree( $child ) ) {
				return false;
			}
		}

		return $this->filesystem->delete( $path, false, 'd' );
	}

	/**
	 * Confirm the root directory and exact marker.
	 */
	private function owned_root(): bool {
		return ! is_link( $this->root() )
			&& $this->filesystem->is_dir( $this->root() )
			&& self::ROOT_MARKER_CONTENT === $this->filesystem->get_contents(
				$this->root() . '/' . self::ROOT_MARKER
			);
	}

	/**
	 * Confirm the active generation marker.
	 */
	private function owned_active(): bool {
		return $this->owned_generation( $this->active() );
	}

	/**
	 * Confirm one generation directory and exact marker.
	 *
	 * @param string $path Generation path.
	 */
	private function owned_generation( string $path ): bool {
		return ! is_link( $path )
			&& $this->filesystem->is_dir( $path )
			&& CacheStorage::OWNERSHIP_CONTENT === $this->filesystem->get_contents(
				$path . '/' . CacheStorage::OWNERSHIP_FILE
			);
	}

	/**
	 * Write the cache-root ownership marker.
	 */
	private function write_root_marker(): bool {
		return $this->filesystem->put_contents(
			$this->root() . '/' . self::ROOT_MARKER,
			self::ROOT_MARKER_CONTENT,
			$this->file_mode()
		);
	}

	/**
	 * Reject unsafe or ambiguous content-directory inputs.
	 */
	private function valid_content_dir(): bool {
		$content_dir = $this->normalized_content_dir();
		if (
			'' === $content_dir
			|| '/' === $content_dir
			|| 1 === preg_match( '/\A[A-Za-z]:\/\z/D', $content_dir )
			|| false !== strpbrk( $content_dir, "\0\r\n" )
			|| ! (
				str_starts_with( $content_dir, '/' )
				|| 1 === preg_match( '/\A[A-Za-z]:\//D', $content_dir )
			)
		) {
			return false;
		}

		return ! in_array( '..', explode( '/', $content_dir ), true );
	}

	/**
	 * Confirm an exact cache root or strict descendant without resolving links.
	 *
	 * @param string $path Candidate deletion path.
	 */
	private function within_root( string $path ): bool {
		return $this->valid_content_dir()
			&& ( $this->root() === $path || str_starts_with( $path, $this->root() . '/' ) )
			&& ! str_contains( $path, '/../' )
			&& ! str_contains( $path, "\0" );
	}

	/**
	 * Reject ambiguous immediate directory-entry names.
	 *
	 * @param string $name Directory-entry name.
	 */
	private function valid_item_name( string $name ): bool {
		return '' !== $name
			&& '.' !== $name
			&& '..' !== $name
			&& false === strpbrk( $name, "/\\\0\r\n" );
	}

	/**
	 * Verify an exact immediate generation path under the owned root.
	 *
	 * @param string $path Candidate directory path.
	 */
	private function is_generation_path( string $path ): bool {
		if ( dirname( $path ) !== $this->root() ) {
			return false;
		}

		$name = basename( $path );

		return 'active' === $name
			|| 1 === preg_match( '/\A(?:\.pending|retired)-[0-9]{14}-[0-9a-f]{16}\z/D', $name );
	}

	/**
	 * Return Basil's cache root.
	 */
	private function root(): string {
		return $this->cache_parent() . '/basil';
	}

	/**
	 * Return WordPress's shared cache parent without claiming its ownership.
	 */
	private function cache_parent(): string {
		return rtrim( $this->normalized_content_dir(), '/' ) . '/cache';
	}

	/**
	 * Normalize directory separators without resolving untrusted traversal.
	 */
	private function normalized_content_dir(): string {
		return str_replace( '\\', '/', $this->content_dir );
	}

	/**
	 * Return the active cache generation.
	 */
	private function active(): string {
		return $this->root() . '/active';
	}

	/**
	 * Resolve safe directory permissions.
	 */
	private function directory_mode(): int {
		return defined( 'FS_CHMOD_DIR' ) ? FS_CHMOD_DIR : 0755;
	}

	/**
	 * Resolve safe file permissions.
	 */
	private function file_mode(): int {
		return defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
	}
}
