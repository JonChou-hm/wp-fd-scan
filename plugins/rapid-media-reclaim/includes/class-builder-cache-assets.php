<?php
/**
 * Contained, bounded observations of generated builder assets.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** This service never deletes files or accepts filesystem paths from a client. */
final class Builder_Cache_Assets {
	/**
	 * Resolve an expected generated path, including not-yet-created components.
	 *
	 * @param string $relative Internal uploads-relative asset path.
	 * @return string Contained absolute path.
	 * @throws \RuntimeException Unsafe root, component or existing target.
	 */
	public static function path( string $relative ): string {
		$root = wp_get_upload_dir()['basedir'];
		if ( is_link( $root ) || ! realpath( $root ) || preg_match( '~(^/|\\\\|\x00|(^|/)\.\.?(/|$))~', $relative ) ) {
			throw new \RuntimeException( 'cache_path_unsafe' ); }
		$path  = realpath( $root );
		$parts = explode( '/', $relative );
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				throw new \RuntimeException( 'cache_path_unsafe' ); }
			$path .= '/' . $part;
			if ( is_link( $path ) || ( file_exists( $path ) && ( $i < count( $parts ) - 1 ? ! is_dir( $path ) : ! is_file( $path ) ) ) ) {
				throw new \RuntimeException( 'cache_path_unsafe' ); }
		}
		return $path;
	}

	/**
	 * Validate metadata before a builder's native APIs can hydrate its values.
	 *
	 * @param int   $id Source post.
	 * @param array $keys Builder-owned metadata read by the API.
	 * @throws \RuntimeException Ambiguous, oversized or unsafe serialized storage.
	 */
	public static function metadata( int $id, array $keys ): void {
		global $wpdb;
		foreach ( $keys as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live bounded source metadata; identifiers fixed, values prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(meta_value)<=262144,meta_value,NULL) AS bytes FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s LIMIT 2", $id, $key ), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 1 || ( $rows && ! is_string( $rows[0]['bytes'] ) ) ) {
				throw new \RuntimeException( 'cache_metadata_unreadable' ); }
			if ( ! $rows ) {
				continue; }
			$raw = $rows[0]['bytes'];
			if ( is_serialized( $raw ) ) {
				// The wrapper permits scalar/settings metadata while the existing codec
				// rejects arbitrary classes, cycles, aliases and noncanonical bytes.
				Beaver_Codec::decode( 'a:1:{s:1:"v";' . $raw . '}' );
			} elseif ( preg_match( '/^(?:O|C|a|s):/', $raw ) ) {
				throw new \RuntimeException( 'cache_metadata_unreadable' ); }
		}
	}

	/**
	 * Verify API output was actually published, not just reported as successful.
	 *
	 * @param string $relative Expected generated file.
	 * @param string $content Content returned by the supported API.
	 * @return array Logical content observation; no continuous/CDN claim.
	 * @throws \RuntimeException Publication failed or content exceeded bounds.
	 */
	public static function observe( string $relative, string $content ): array {
		$path = self::path( $relative );
		clearstatcache( true, $path );
		if ( strlen( $content ) > 1048576 || ( file_exists( $path ) && filesize( $path ) > 1048576 ) ) {
			throw new \RuntimeException( 'cache_asset_budget' ); }
		if ( '' === $content ) {
			if ( file_exists( $path ) ) {
				throw new \RuntimeException( 'cache_empty_asset_retained' ); }
			return array(
				'path'   => $relative,
				'bytes'  => 0,
				'status' => 'empty',
			);
		}
		$file = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $relative, 1048576 );
		if ( empty( $file['sha256'] ) || hash( 'sha256', $content ) !== $file['sha256'] ) {
			throw new \RuntimeException( 'cache_publication_failed' ); }
		return array(
			'path'   => $relative,
			'bytes'  => $file['bytes'],
			'sha256' => $file['sha256'],
			'status' => 'file',
		);
	}
}
