<?php
/**
 * Read-only, resumable uploads inventory. No finding authorizes deletion.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Upload inventory and explicit ownership classification. */
final class Upload_Audit {
	/**
	 * Resolve a relative path while rejecting symlinks at every component.
	 *
	 * @param string $root Allowed root.
	 * @param string $relative Relative path (empty means root).
	 * @return string|null Existing contained path.
	 */
	public static function resolve( string $root, string $relative ): ?string {
		if ( is_link( $root ) || false !== strpos( $relative, '\\' ) || false !== strpos( $relative, "\0" ) || preg_match( '#(^/|^[A-Za-z]:|(^|/)\.\.?(/|$))#', $relative ) ) {
			return null;
		}
		$base = realpath( $root );
		if ( false === $base || ! is_dir( $base ) ) {
			return null;
		}
		$path = $base;
		foreach ( explode( '/', $relative ) as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$path .= '/' . $part;
			if ( is_link( $path ) ) {
				return null;
			}
		}
		$real = realpath( $path );
		return false !== $real && ( $real === $base || 0 === strpos( $real, $base . '/' ) ) ? $real : null;
	}

	/**
	 * Inspect at most limit directory entries. Persist the returned state server-side.
	 *
	 * State contains a depth-first stack of relative directory paths and offsets.
	 * Inventory is best-effort on a changing directory: restart after writes; the
	 * caller must never use a persisted inventory to authorize destructive work.
	 * At most 32 nested directories are followed; symlinks and cache/quarantine
	 * directories are excluded. Rows are review candidates, never unused verdicts.
	 *
	 * @param string $root Upload root.
	 * @param array  $state Previous trusted job state, or empty to start.
	 * @param int    $limit Entry budget, capped at 200.
	 * @return array State, done, rows, and skipped entry count.
	 */
	public static function step( string $root, array $state = array(), int $limit = 100 ): array {
		$stack     = $state['stack'] ?? array(
			array(
				'path'   => '',
				'offset' => 0,
			),
		);
		$rows      = array();
		$skipped   = 0;
		$iterators = array();
		$limit     = min( 200, max( 1, $limit ) );
		for ( $work = 0; $work < $limit && $stack; ++$work ) {
			$index     = count( $stack ) - 1;
			$frame     = $stack[ $index ];
			$directory = self::resolve( $root, $frame['path'] );
			if ( null === $directory || ! is_dir( $directory ) || ! is_readable( $directory ) ) {
				array_pop( $stack );
				++$skipped;
				continue;
			}
			try {
				if ( ! isset( $iterators[ $directory ] ) ) {
					$iterators[ $directory ] = new \DirectoryIterator( $directory );
					$iterators[ $directory ]->seek( max( 0, (int) $frame['offset'] ) );
				}
				$iterator = $iterators[ $directory ];
				if ( $iterator->key() < (int) $frame['offset'] ) {
					$iterator->next();
				}
			} catch ( \Exception $exception ) {
				array_pop( $stack );
				++$skipped;
				continue;
			}
			if ( ! $iterator->valid() ) {
				array_pop( $stack );
				continue;
			}
			++$stack[ $index ]['offset'];
			$name = $iterator->getFilename();
			if ( $iterator->isDot() ) {
				continue;
			}
			$relative = ltrim( $frame['path'] . '/' . $name, '/' );
			$path     = self::resolve( $root, $relative );
			if ( null === $path || self::excluded( $name, is_dir( $path ) ) ) {
				++$skipped;
				continue;
			}
			if ( is_dir( $path ) ) {
				if ( count( $stack ) < 32 ) {
					$stack[] = array(
						'path'   => $relative,
						'offset' => 0,
					);
				} else {
					++$skipped;
				}
			} elseif ( is_file( $path ) ) {
				$rows[] = array(
					'path'     => $relative,
					'bytes'    => (int) filesize( $path ),
					'modified' => (int) filemtime( $path ),
					'status'   => 'ownership_review_required',
				);
			}
		}
		return array(
			'state'   => array( 'stack' => $stack ),
			'done'    => ! $stack,
			'rows'    => $rows,
			'skipped' => $skipped,
		);
	}

	/**
	 * Omit known caches, private downloads, backups and plugin-managed trees.
	 *
	 * @param string $name One directory entry name, never a user path.
	 * @param bool   $directory Whether this entry is a directory.
	 * @return bool Exclude this entry and any descendants.
	 */
	public static function excluded( string $name, bool $directory ): bool {
		if ( preg_match( '/^(smc-quarantine-|rapid-media-reclaim-|\.)|[\\\\:\x00-\x1f]/i', $name ) ) {
			return true; }
		return $directory && in_array( strtolower( $name ), array( 'cache', 'backups', 'updraft', 'ai1wm-backups', 'wpvividbackups', 'elementor', 'bb-plugin', 'wc-logs', 'woocommerce_uploads', 'wpcf7_uploads', 'wpallimport', 'wp-file-manager-pro' ), true );
	}

	/**
	 * Compare a file with a caller-supplied, complete directory ownership map.
	 *
	 * Each owner has id, original (uploads-relative), and derived (explicit paths
	 * from attachment metadata). Caller must include backup sizes and format
	 * sources. An incomplete map must set complete=false. Filename resemblance
	 * is only an obsolete-thumbnail review hint; it never proves non-usage.
	 *
	 * @param string $relative Inventory path.
	 * @param array  $owners Bounded directory ownership records.
	 * @param bool   $complete Whether all directory owners were inspected.
	 * @return array Classification and matching owner IDs.
	 */
	public static function classify( string $relative, array $owners, bool $complete = false ): array {
		$matches = array();
		foreach ( $owners as $owner ) {
			if ( $relative === $owner['original'] || in_array( $relative, $owner['derived'] ?? array(), true ) ) {
				$matches[] = (int) $owner['id'];
			}
		}
		if ( $matches ) {
			return array(
				'status' => 'owned',
				'owners' => array_values( array_unique( $matches ) ),
			);
		}
		$status = $complete ? 'orphan_review' : 'ownership_review_required';
		if ( $complete && preg_match( '/^(.*)-[0-9]+x[0-9]+(\.[^.]+)$/', $relative, $match ) ) {
			foreach ( $owners as $owner ) {
				if ( $match[1] . $match[2] === $owner['original'] ) {
					$status = 'obsolete_thumbnail_review';
					break;
				}
			}
		}
		return array(
			'status'                => $status,
			'owners'                => array(),
			'requires_usage_review' => true,
		);
	}
}
