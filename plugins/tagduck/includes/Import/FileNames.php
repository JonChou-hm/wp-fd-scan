<?php
/**
 * File names of imported photos (decided on the WordPress side, never sent to TagDuck).
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

defined( 'ABSPATH' ) || exit;

/**
 * The processed file is always a JPEG, so the final name always ends in `.jpg`. Names are sanitised like any
 * upload; duplicates inside one import get `-1`, `-2`, ... (case-insensitive, like most file systems).
 * `wp_unique_filename()` still decides against the files already in the Media Library at sideload time.
 */
final class FileNames {

	/** Longest name without the extension. */
	public const MAX_BASE = 100;

	/**
	 * Sanitised name with `.jpg` forced (any other extension is replaced).
	 *
	 * @param string $name Name typed by the person, from TagDuck, or the original file name.
	 * @return string
	 */
	public static function normalize( string $name ): string {
		$base = (string) pathinfo( wp_basename( $name ), PATHINFO_FILENAME );
		// Dots inside the name would look like extensions to sanitize_file_name().
		$base = str_replace( '.', '-', $base );
		$base = trim( mb_substr( (string) sanitize_file_name( $base . '.jpg' ), 0, -4 ), '.-_ ' );
		$base = trim( mb_substr( $base, 0, self::MAX_BASE ), '.-_ ' );

		return ( '' === $base ? 'image' : $base ) . '.jpg';
	}

	/**
	 * Name of a photo that keeps its original name (saved as `.jpg`).
	 *
	 * @param string $original Original file name.
	 * @return string
	 */
	public static function from_original( string $original ): string {
		return self::normalize( $original );
	}

	/**
	 * First free variant of a name: `name.jpg`, `name-1.jpg`, `name-2.jpg`, ...
	 *
	 * @param string   $name  Normalised name.
	 * @param string[] $taken Names that are already used.
	 * @return string
	 */
	public static function dedupe( string $name, array $taken ): string {
		$used = array_flip( array_map( 'strtolower', $taken ) );
		if ( ! isset( $used[ strtolower( $name ) ] ) ) {
			return $name;
		}
		$base = (string) preg_replace( '/\.jpg$/i', '', $name );
		for ( $i = 1; $i < 10000; ++$i ) {
			$candidate = $base . '-' . $i . '.jpg';
			if ( ! isset( $used[ strtolower( $candidate ) ] ) ) {
				return $candidate;
			}
		}

		return $base . '-' . wp_rand( 10000, 99999 ) . '.jpg';
	}
}
