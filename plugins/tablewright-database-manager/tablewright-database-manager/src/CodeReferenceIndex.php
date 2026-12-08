<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Finds which installed code mentions a name, so we can say who owns a row.
 *
 * Source keys look like `core`, `plugin:slug`, `theme:slug`, `mu:file`.
 */
final class CodeReferenceIndex {
	private const MAX_FILES_PER_SOURCE = 8000;
	private const MAX_FILE_BYTES       = 1500000;

	/**
	 * Scans one source's PHP files for the needles.
	 * A needle counts only right after a quote or a closing brace, so `'wpseo_titles'` and
	 * `{$wpdb->prefix}yoast_indexable` match but `_yoast_wpseo_title` does not match `yoast_`.
	 * Case is ignored: MySQL often stores table names in lower case while code writes `wfAuditEvents`.
	 *
	 * @param list<string> $dirs    Directories (or single files) that make up the source.
	 * @param list<string> $needles Names or prefixes to look for.
	 * @return array{refs:list<string>,finished:bool,capped:bool} Needles found; finished=false means the deadline hit first.
	 */
	public static function scanSource( array $dirs, array $needles, float $deadline ): array {
		$found  = array();
		$files  = 0;
		$capped = false;
		foreach ( $dirs as $dir ) {
			$paths = is_file( $dir ) ? array( $dir ) : self::phpFiles( $dir );
			foreach ( $paths as $path ) {
				if ( microtime( true ) > $deadline ) {
					return array(
						'refs'     => array(),
						'finished' => false,
						'capped'   => false,
					);
				}
				if ( ++$files > self::MAX_FILES_PER_SOURCE ) {
					$capped = true;
					break 2;
				}
				$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false === $size || $size > self::MAX_FILE_BYTES ) {
					continue;
				}
				$code = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $code ) {
					continue;
				}
				$lower = strtolower( $code );
				foreach ( $needles as $needle ) {
					if ( ! isset( $found[ $needle ] ) && str_contains( $lower, strtolower( $needle ) ) && 1 === preg_match( '/[\'"}]' . preg_quote( $needle, '/' ) . '/i', $code ) ) {
						$found[ $needle ] = true;
					}
				}
				if ( count( $found ) === count( $needles ) ) {
					break 2;
				}
			}
		}
		return array(
			'refs'     => array_keys( $found ),
			'finished' => true,
			'capped'   => $capped,
		);
	}

	/** @return \Generator<string> */
	private static function phpFiles( string $dir ): \Generator {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
				yield $file->getPathname();
			}
		}
	}
}
