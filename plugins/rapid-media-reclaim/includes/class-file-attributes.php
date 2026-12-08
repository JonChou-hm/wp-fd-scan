<?php
/**
 * Portable permission/mtime preservation for standalone recovery.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Never restores setuid, setgid, sticky bits, owners or filesystem ACLs. */
final class File_Attributes {
	/**
	 * Capture ordinary permission bits and mtime from a safe local regular file.
	 *
	 * @param string $root Root.
	 * @param string $relative Relative path.
	 * @return array Allowlisted attributes.
	 * @throws \RuntimeException Unsafe or unreadable source.
	 */
	public static function read( string $root, string $relative ): array {
		$path = Upload_Audit::resolve( $root, $relative );
		$stat = $path && is_file( $path ) ? stat( $path ) : false;
		if ( ! $stat || 0 > $stat['mtime'] ) {
			throw new \RuntimeException( 'file_attributes_unavailable' ); }
		return array(
			'mode'  => $stat['mode'] & 0777,
			'mtime' => (int) $stat['mtime'],
		);
	}
	/**
	 * Validate portable attributes without permitting special Unix bits.
	 *
	 * @param array $file Entry.
	 * @return bool Supported attributes.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function valid( array $file ): bool {
		return is_int( $file['mode'] ?? null ) && 0 <= $file['mode'] && 0777 >= $file['mode'] && (bool) ( $file['mode'] & 0400 ) && is_int( $file['mtime'] ?? null ) && 0 <= $file['mtime'];
	}
	/**
	 * Apply attributes only to a validated private payload before publication.
	 *
	 * @param string $root Root.
	 * @param string $relative Existing contained private file.
	 * @param array  $file Entry.
	 * @throws \RuntimeException Attribute write/verification failed.
	 */
	public static function apply( string $root, string $relative, array $file ): void {
		if ( ! isset( $file['mode'] ) ) {
			return; }
		$path = Upload_Audit::resolve( $root, $relative );
		if ( ! $path || ! self::valid( $file ) || ! chmod( $path, $file['mode'] ) || ! touch( $path, $file['mtime'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Exact local private payload; ordinary mode bits and mtime only, before atomic publication.
			throw new \RuntimeException( 'file_attributes_write_failed' ); }
		clearstatcache( true, $path );
		if ( self::read( $root, $relative ) !== array(
			'mode'  => $file['mode'],
			'mtime' => $file['mtime'],
		) ) {
			throw new \RuntimeException( 'file_attributes_write_failed' ); }
	}
}
