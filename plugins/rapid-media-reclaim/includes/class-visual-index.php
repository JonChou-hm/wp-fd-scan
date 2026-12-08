<?php
/**
 * Immutable per-image visual snapshots with retry-safe bucket publication.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Persist the first snapshot before any band; retry reuses that exact snapshot. */
final class Visual_Index {
	const IMAGES = 50000;

	/**
	 * Capture at most one eligible image, or replay its write-ahead snapshot.
	 *
	 * @param string $token Owned job token.
	 * @param array  $result Private step state.
	 * @return array Rows for the caller to persist before advancing its cursor.
	 * @throws \RuntimeException Inventory or saved state cannot be read safely.
	 */
	public static function step( string $token, array $result ): array {
		global $wpdb;
		$s     = &$result['state'];
		$table = Installer::table( 'discovery' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Prepared high-water cursor, one eligible image; no metadata hydration.
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_status='inherit' AND post_mime_type LIKE %s AND ID>%d AND ID<=%d ORDER BY ID LIMIT 1", 'image/%', $s['after_id'], $s['upper'] ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'visual_inventory_unavailable' ); }
		if ( null === $id || self::IMAGES <= $s['visited'] ) {
			$s['library_cap'] = null !== $id;
			$s['phase']       = 'compare';
			return $result; }
		$id            = (int) $id;
		$s['after_id'] = $id;
		++$s['visited'];
		$result['processed'] = 1;
		$key                 = hash( 'sha256', 'visual:image:' . $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table; exact prepared job/row key; first snapshot makes retries deterministic.
		$saved = $wpdb->get_results( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(payload)<=16384,payload,NULL) AS payload FROM {$table} WHERE job=%s AND row_key=%s LIMIT 1", $token, $key ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'visual_results_unavailable' ); }
		if ( $saved ) {
			$image = is_string( $saved[0]['payload'] ) ? json_decode( $saved[0]['payload'], true, 8 ) : null;
			if ( ! is_array( $image ) || ( $image['attachment_id'] ?? null ) !== $id ) {
				throw new \RuntimeException( 'visual_signature_invalid' ); }
		} else {
			$image = self::capture( $token, $id ); }
		if ( 'visual_skip' === ( $image['type'] ?? '' ) ) {
			if ( ! is_string( $image['reason'] ?? null ) || ! preg_match( '/^[a-z_]{1,64}$/D', $image['reason'] ) ) {
				throw new \RuntimeException( 'visual_signature_invalid' ); }
			$result['rows'][]  = Visual_Discovery::row( 'image:' . $id, 'visual_skip', $image );
			$result['skipped'] = 1;
			return $result;
		}
		if ( ! Visual_Matcher::valid( $image ) ) {
			throw new \RuntimeException( 'visual_signature_invalid' ); }
		$result['rows'][] = Visual_Discovery::row( 'image:' . $id, 'visual_image', $image );
		foreach ( Visual_Matcher::bands( $image ) as $band ) {
			$result['rows'][] = Visual_Discovery::row( $band . ':' . $id, $band, $image ); }
		$path_key         = hash( 'sha256', 'visual:path:' . $image['path'] );
		$result['rows'][] = Visual_Discovery::row( 'path:' . $image['path'], $path_key, $image );
		++$s['indexed'];
		return $result;
	}

	/**
	 * Read a raw path; aliases reuse the captured owner rather than duplicate work.
	 *
	 * @param string $token Private job token.
	 * @param int    $id Attachment ID.
	 * @return array Immutable image or explicit skip.
	 * @throws \RuntimeException Failed database read or corrupt path ownership row.
	 */
	private static function capture( string $token, int $id ): array {
		global $wpdb;
		$table  = Installer::table( 'discovery' );
		$reason = 'permission_denied';
		if ( current_user_can( 'edit_post', $id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded raw metadata; never hydrate serialized PHP classes.
			$paths = $wpdb->get_col( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(meta_value)<=8192,meta_value,NULL) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_wp_attached_file' ORDER BY meta_id LIMIT 2", $id ) );
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'visual_inventory_unavailable' ); }
			$path   = 1 === count( $paths ) ? $paths[0] : null;
			$reason = 'invalid_metadata';
			if ( Recovery_Export::relative( $path ) ) {
				$key = hash( 'sha256', 'visual:path:' . $path );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Exact indexed path identity, prepared values, one bounded payload.
				$aliases = $wpdb->get_col( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(payload)<=16384,payload,NULL) FROM {$table} WHERE job=%s AND fingerprint=%s LIMIT 1", $token, $key ) );
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'visual_results_unavailable' ); }
				if ( $aliases ) {
					$owner = Visual_Discovery::decode( $aliases[0] );
					if ( $path !== $owner['path'] ) {
						throw new \RuntimeException( 'visual_signature_invalid' ); }
					$reason = 'shared_path';
				} else {
					$signature = Duplicate_Scanner::visual_signature( wp_get_upload_dir()['basedir'], $path );
					if ( ! isset( $signature['reason'] ) ) {
						return array(
							'type'          => 'visual_image',
							'attachment_id' => $id,
							'path'          => $path,
							'signature'     => $signature,
							'review_only'   => true,
						); }
					$reason = $signature['reason'];
				}
			}
		}
		return array(
			'type'          => 'visual_skip',
			'attachment_id' => $id,
			'reason'        => $reason,
			'review_only'   => true,
		);
	}
}
