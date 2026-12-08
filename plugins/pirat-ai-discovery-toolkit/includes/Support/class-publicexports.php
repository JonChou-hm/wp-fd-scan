<?php
/**
 * Explicit public-export boundary for FREE.
 *
 * Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™.
 *
 * @package P_I_R_A_T_Tools
 */

namespace AIST\Support;

use AIST\Services\ClassicSitemap;
use AIST\Services\LargeSitemaps;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Explicit FREE publication boundary; never accepts log, backup or arbitrary data paths. */
final class PublicExports {
	/**
	 * Determine whether a filename is eligible for public publication.
	 *
	 * @param string $name Candidate export filename.
	 * @return bool
	 */
	public static function allows( string $name ): bool {
		if ( ! preg_match( '/\A[a-z0-9][a-z0-9.-]*\z/D', $name ) ) {
			return false;
		}
		return in_array( $name, Helpers::file_list(), true )
			|| ClassicSitemap::INDEX_FILE === $name
			|| LargeSitemaps::is_dynamic_filename( $name )
			|| ClassicSitemap::is_dynamic_filename( $name );
	}

	/**
	 * Write an eligible export through the existing guarded backend.
	 *
	 * @param string $name Export filename.
	 * @param string $content Export contents.
	 * @return bool
	 */
	public static function write( string $name, string $content ): bool {
		if ( ! self::allows( $name ) || '' === $content ) {
			return false;
		}
		return Helpers::write_atomic( $name, $content );
	}

	/** Public reads do not initiate probes, create files, or grant private write access. */
	public static function storage_available(): bool {
		$root = Helpers::storage_dir();
		if ( '' === $root || ! Helpers::storage_marker_valid( $root ) ) {
			return false; }
		$status = Helpers::storage_setup_status();
		return false !== ( $status['ok'] ?? null );
	}

	/**
	 * Read an eligible public export without changing storage.
	 *
	 * @param string $name Export filename.
	 * @return string|null
	 */
	public static function read( string $name ): ?string {
		if ( ! self::allows( $name ) || ! Helpers::is_allowed_generated_file( $name ) ) {
			return null;
		}
		$path = Helpers::file_path( $name );
		$root = Helpers::storage_dir();
		if ( '' === $root || '' === $path || ! self::storage_available() || is_link( $path ) || is_link( $root ) ) {
			return null;
		}
		$canonical = realpath( $path );
		if ( ! is_string( $canonical ) || wp_normalize_path( $canonical ) !== wp_normalize_path( $path ) ) {
			return null;
		}
		return Helpers::read_file( $name );
	}
}
