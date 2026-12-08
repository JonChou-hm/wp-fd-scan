<?php
/**
 * Bounded standalone-file recovery format, independent of attachment records.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** No attachment reconstruction or purge permission is encoded in this format. */
final class File_Recovery_Manifest {
	const VERSION = 2;
	const FILES   = 10;
	const BYTES   = 67108864;

	/**
	 * Validate the entire inert manifest before using any stored path.
	 *
	 * @param mixed $value Decoded JSON.
	 * @return array Validated manifest.
	 * @throws \RuntimeException Invalid, ambiguous or excessive recovery data.
	 */
	public static function validate( $value ): array {
		if ( ! is_array( $value ) || ! in_array( $value['version'] ?? null, array( 1, self::VERSION ), true ) || ! is_string( $value['token'] ?? null ) || ! preg_match( '/^[a-f0-9]{48}$/D', $value['token'] ) || ! is_int( $value['owner'] ?? null ) || 0 >= $value['owner'] || ! is_string( $value['root'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $value['root'] ) || ! is_string( $value['directory'] ?? null ) || ! preg_match( '/^smc-quarantine-[a-z0-9]{16}$/D', $value['directory'] ) || ! in_array( $value['state'] ?? '', array( 'prepared', 'staged', 'quarantining', 'quarantined', 'purging', 'purged', 'discarding', 'restoring', 'restored' ), true ) || ! is_array( $value['files'] ?? null ) || ! $value['files'] || count( $value['files'] ) > self::FILES ) {
			throw new \RuntimeException( 'file_recovery_manifest_invalid' ); }
		$total = 0;
		$seen  = array();
		foreach ( $value['files'] as $i => $file ) {
			if ( ! is_int( $i ) || ! is_array( $file ) || ! self::path( $file['path'] ?? null ) || ! is_int( $file['bytes'] ?? null ) || 0 > $file['bytes'] || self::BYTES < $file['bytes'] || ! is_string( $file['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) || ( $file['payload'] ?? null ) !== 'file-' . $value['token'] . '-' . $i . '.bin' || ! in_array( $file['state'] ?? '', array( 'pending', 'staged', 'restored' ), true ) || isset( $seen[ strtolower( $file['path'] ) ] ) ) {
				throw new \RuntimeException( 'file_recovery_manifest_invalid' ); }
			if ( isset( $file['capture'] ) && 'capture-' . $value['token'] . '-' . $i . '/file.bin' !== $file['capture'] ) {
				throw new \RuntimeException( 'file_recovery_manifest_invalid' );
			}
			if ( 2 === $value['version'] && ! File_Attributes::valid( $file ) ) {
				throw new \RuntimeException( 'file_recovery_manifest_invalid' );
			}
			if ( ( 'restored' === $value['state'] && 'restored' !== $file['state'] ) || ( 'staged' === $value['state'] && 'staged' !== $file['state'] ) ) {
				throw new \RuntimeException( 'file_recovery_manifest_invalid' );
			}
			$seen[ strtolower( $file['path'] ) ] = true;
			$total                              += $file['bytes'];
		}
		if ( self::BYTES < $total || array_keys( $value['files'] ) !== range( 0, count( $value['files'] ) - 1 ) ) {
			throw new \RuntimeException( 'file_recovery_manifest_invalid' ); }
		return $value;
	}

	/**
	 * Standalone paths cannot name hidden/protected directories or executable data.
	 *
	 * This is a recovery-format restriction, not ownership or non-usage evidence.
	 *
	 * @param mixed $path Uploads-relative path.
	 * @return bool Supported path.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function path( $path ): bool {
		if ( ! Recovery_Export::relative( $path ) || strlen( $path ) > 4096 || ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'pdf' ), true ) ) {
			return false; }
		foreach ( explode( '/', $path ) as $part ) {
			if ( Upload_Audit::excluded( $part, true ) ) {
				return false; }
		}
		return true;
	}
}
