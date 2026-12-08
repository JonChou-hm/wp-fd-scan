<?php
namespace Attic\Reference;

defined( 'ABSPATH' ) || exit;

/**
 * One pass over wp-content with the full needle set. Literal hit = strong,
 * prefix hit = weak (dynamic names like get_option($prefix . '_settings')
 * never literal-match, but a weak signal is enough to demote a finding out
 * of high confidence — which is the whole job).
 */
final class Indexer {

	private const MAX_FILE_BYTES  = 2097152; // 2MB.
	private const SKIP_DIRS       = [ 'node_modules', '.git', '.svn', 'dist', 'build', 'vendor' ];
	private const ALLOWED_EXT     = [ 'php', 'js', 'json', 'inc' ];

	/** @var string[] */
	public array $files;

	public bool $unreadable = false;

	public function __construct() {
		$this->files = self::inventory();
		$this->unreadable = ! $this->files && ! self::roots_readable();
	}

	public static function inventory(): array {
		$files = [];
		// Attic's own attribution map and rules name every prefix it knows,
		// so indexing ourselves would give every finding a code reference.
		$self = realpath( dirname( \Attic\ATTIC_FILE ) );

		foreach ( self::roots() as $root ) {
			if ( is_file( $root ) ) {
				$files[] = $root;
				continue;
			}
			if ( ! is_dir( $root ) || ! is_readable( $root ) ) {
				continue;
			}
			try {
				// Prune skip-listed directories DURING iteration — walking
				// node_modules/vendor trees fully defeats the point.
				$it = new \RecursiveIteratorIterator(
					new \RecursiveCallbackFilterIterator(
						new \RecursiveDirectoryIterator(
							$root,
							\FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO
						),
						static function ( \SplFileInfo $current ) use ( $self ): bool {
							if ( $current->isDir() ) {
								return ! in_array( $current->getFilename(), self::SKIP_DIRS, true )
									&& $current->getRealPath() !== $self;
							}
							return true;
						}
					),
					\RecursiveIteratorIterator::LEAVES_ONLY
				);
				foreach ( $it as $file ) {
					$files[] = $file->getPathname();
				}
			} catch ( \UnexpectedValueException $e ) {
				continue;
			}
		}

		return self::filter( array_values( array_unique( $files ) ) );
	}

	private static function roots(): array {
		$content_dir = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH . 'wp-content';
		return apply_filters(
			'attic_reference_scan_roots',
			[
				$content_dir . '/plugins',
				$content_dir . '/mu-plugins',
				$content_dir . '/themes',
				ABSPATH . 'wp-config.php',
			]
		);
	}

	private static function roots_readable(): bool {
		foreach ( self::roots() as $root ) {
			if ( is_file( $root ) || is_dir( $root ) ) {
				return true;
			}
		}
		return false;
	}

	private static function filter( array $paths ): array {
		$out = [];
		foreach ( $paths as $path ) {
			$name = basename( $path );

			if ( substr( $name, -strlen( '.min.js' ) ) === '.min.js' ) {
				continue;
			}
			foreach ( self::SKIP_DIRS as $dir ) {
				if ( false !== strpos( $path, '/' . $dir . '/' ) || substr( $path, -strlen( '/' . $dir ) ) === '/' . $dir ) {
					continue 2;
				}
			}

			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, self::ALLOWED_EXT, true ) ) {
				continue;
			}

			$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable files are skipped deliberately.
			if ( false === $size || $size > self::MAX_FILE_BYTES ) {
				continue;
			}

			$out[] = $path;
		}
		return $out;
	}

	/**
	 * Needles from candidate findings: exact names for literal hits, plus
	 * weak prefixes (the segment before the first underscore).
	 *
	 * @param array[] $rows findings rows
	 * @return array{literal:string[],prefix:string[]}
	 */
	public static function needles_for( array $rows ): array {
		global $wpdb;

		$literal = [];
		$prefix  = [];

		foreach ( $rows as $row ) {
			$key   = (string) $row['target_key'];
			$type  = (string) $row['target_type'];
			$table_prefix = $wpdb->prefix;

			switch ( $type ) {
				case 'option':
				case 'transient':
				case 'cron':
					$needle = $key;
					break;
				case 'table':
					// Search both the bare name and the suffix without our prefix.
					$needle = 0 === strncmp( $key, $table_prefix, strlen( $table_prefix ) )
						? substr( $key, strlen( $table_prefix ) )
						: $key;
					break;
				default:
					continue 2;
			}

			if ( '' !== $needle ) {
				$literal[] = $needle;
				$pos       = strpos( $needle, '_' );
				if ( $pos > 0 ) {
					$prefix[] = substr( $needle, 0, $pos );
				}
			}
		}

		return [
			'literal' => array_values( array_unique( $literal ) ),
			'prefix'  => array_values( array_unique( array_diff( $prefix, $literal ) ) ),
		];
	}

	/**
	 * Scan a slice of files against the needle set.
	 *
	 * Static because it operates purely on its parameters — no instance
	 * state is needed.  This lets callers avoid constructing an Indexer
	 * (which walks the directory tree) just to call this method.
	 *
	 * @param string[]              $files    full inventory
	 * @param int                   $offset   start index
	 * @param int                   $count    max files this call
	 * @param array{literal:string[],prefix:string[]} $needles
	 * @return array{hits:array{literal:array<string,int>,prefix:array<string,int>},next:int,done:bool}
	 */
	public static function scan_slice( array $files, int $offset, int $count, array $needles ): array {
		$hits = [
			'literal' => [],
			'prefix'  => [],
		];

		$slice   = array_slice( $files, $offset, $count );
		$pointer = $offset;

		foreach ( $slice as $path ) {
			++$pointer;

			$contents = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_read__file_get_contents -- streaming many files; WP_Filesystem adds no value here and can be unavailable.
			if ( false === $contents ) {
				continue;
			}

			foreach ( $needles['literal'] as $needle ) {
				if ( isset( $hits['literal'][ $needle ] ) ) {
					continue;
				}
				if ( false !== strpos( $contents, $needle ) ) {
					$hits['literal'][ $needle ] = 1;
				}
			}

			foreach ( $needles['prefix'] as $needle ) {
				if ( isset( $hits['prefix'][ $needle ] ) ) {
					continue;
				}
				if ( false !== strpos( $contents, $needle ) ) {
					$hits['prefix'][ $needle ] = 1;
				}
			}

			// Stop early once every needle has been found somewhere.
			if ( count( $hits['literal'] ) >= count( $needles['literal'] )
				&& count( $hits['prefix'] ) >= count( $needles['prefix'] ) ) {
				$done = $pointer >= count( $files );
				return [ 'hits' => $hits, 'next' => $pointer, 'done' => $done ];
			}
		}

		$done = $pointer >= count( $files );
		return [ 'hits' => $hits, 'next' => $pointer, 'done' => $done ];
	}
}
