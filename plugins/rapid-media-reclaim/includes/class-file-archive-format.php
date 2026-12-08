<?php
/**
 * Bounded, self-contained standalone recovery ZIP validation.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Never extracts archive entry names into a filesystem path. */
final class File_Archive_Format {
	/**
	 * Verify all directory entries, manifest fields and uncompressed identities.
	 *
	 * @param string $path Private local ZIP.
	 * @return array Portable plan with fixed payload names.
	 * @throws \RuntimeException Invalid or inconsistent backup.
	 */
	public static function inspect( string $path ): array {
		if ( ! class_exists( '\\ZipArchive' ) || ! Storage::local_path( $path ) || ! is_file( $path ) || filesize( $path ) > File_Recovery_Manifest::BYTES + 1048576 ) {
			throw new \RuntimeException( 'file_archive_invalid' ); }
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			throw new \RuntimeException( 'file_archive_invalid' ); }
		try {
			if ( $zip->numFiles < 2 || $zip->numFiles > 11 ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native ZIP API.
				throw new \RuntimeException( 'file_archive_invalid' ); }
			$entries = array();
			$total   = 0;
			for ( $n = 0; $n < $zip->numFiles; ++$n ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native ZIP API.
				$s     = $zip->statIndex( $n );
				$name  = $s['name'] ?? '';
				$os    = 0;
				$attrs = 0;
				if ( ! is_string( $name ) || ( 'manifest.json' !== $name && ! preg_match( '#^payload/[0-9]\.bin$#D', $name ) ) || isset( $entries[ $name ] ) || ! isset( $s['size'], $s['comp_size'], $s['comp_method'] ) || $s['size'] < 0 || $s['size'] > ( 'manifest.json' === $name ? 65536 : File_Recovery_Manifest::BYTES ) || ! in_array( $s['comp_method'], array( 0, 8 ), true ) || ! empty( $s['encryption_method'] ) || ! $zip->getExternalAttributesIndex( $n, $os, $attrs ) || ( 3 === $os && ( $attrs >> 16 & 0170000 ) && 0100000 !== ( $attrs >> 16 & 0170000 ) ) || ( $s['size'] > 1048576 && $s['size'] > max( 1, $s['comp_size'] ) * 1000 ) ) {
					throw new \RuntimeException( 'file_archive_invalid' ); }
				$total += $s['size'];
				if ( $total > File_Recovery_Manifest::BYTES + 65536 ) {
					throw new \RuntimeException( 'file_archive_invalid' ); }
				$entries[ $name ] = $s;
			}
			$json = isset( $entries['manifest.json'] ) ? $zip->getFromName( 'manifest.json', 65537 ) : false;
			$plan = is_string( $json ) ? json_decode( $json, true, 8 ) : null;
			if ( ! is_array( $plan ) || 'rapid-media-reclaim-files' !== ( $plan['format'] ?? null ) || 1 !== ( $plan['version'] ?? null ) || ! is_string( $plan['site_id'] ?? null ) || ! preg_match( '/^[a-f0-9]{32}$/D', $plan['site_id'] ) || ! is_array( $plan['files'] ?? null ) || ! $plan['files'] || count( $plan['files'] ) > 10 || count( $entries ) !== count( $plan['files'] ) + 1 || array_keys( $plan['files'] ) !== range( 0, count( $plan['files'] ) - 1 ) ) {
				throw new \RuntimeException( 'file_archive_invalid' ); }
			$seen  = array();
			$bytes = 0;
			foreach ( $plan['files'] as $i => $file ) {
				$name = 'payload/' . $i . '.bin';
				if ( ! is_array( $file ) || ! File_Recovery_Manifest::path( $file['path'] ?? null ) || isset( $seen[ strtolower( $file['path'] ) ] ) || ! File_Attributes::valid( $file ) || ! is_int( $file['bytes'] ?? null ) || $file['bytes'] < 0 || ! is_string( $file['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) || ! isset( $entries[ $name ] ) || $entries[ $name ]['size'] !== $file['bytes'] ) {
					throw new \RuntimeException( 'file_archive_invalid' ); }
				$seen[ strtolower( $file['path'] ) ] = true;
				$bytes                              += $file['bytes'];
				$stream                              = $zip->getStream( $name );
				if ( ! $stream ) {
					throw new \RuntimeException( 'file_archive_invalid' ); }
				try {
					$hash = hash_init( 'sha256' );
					$read = 0;
					while ( ! feof( $stream ) ) {
						$chunk = fread( $stream, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Bounded uncompressed stream, never extractTo().
						if ( false === $chunk || ( '' === $chunk && ! feof( $stream ) ) || $read + strlen( $chunk ) > $file['bytes'] ) {
							throw new \RuntimeException( 'file_archive_invalid' ); }
						$read += strlen( $chunk );
						hash_update( $hash, $chunk );
					}
					if ( $read !== $file['bytes'] || ! hash_equals( $file['sha256'], hash_final( $hash ) ) ) {
						throw new \RuntimeException( 'file_archive_invalid' ); }
				} finally {
					fclose( $stream ); } // phpcs:ignore WordPress.WP.AlternativeFunctions -- Always close the verified ZIP member stream.
			}
			if ( $bytes > File_Recovery_Manifest::BYTES ) {
				throw new \RuntimeException( 'file_archive_invalid' ); }
			return $plan;
		} finally {
			$zip->close();
		}
	}
}
