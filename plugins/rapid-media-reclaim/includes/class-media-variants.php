<?php
/**
 * Exact file-variant and raw metadata approval for ID-based builder references.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** ID-only controls can render any registered derivative of an attachment. */
final class Media_Variants {
	/**
	 * Capture one attachment's bounded canonical metadata without class hydration.
	 *
	 * @param int $id Attachment ID.
	 * @return array Raw row identities, path and normalized derivative metadata.
	 * @throws \RuntimeException Ambiguous, unreadable or excessive metadata.
	 */
	private static function state( int $id ): array {
		global $wpdb;
		$path = Merge::source( $id, '_wp_attached_file' );
		$meta = Merge::source( $id, '_wp_attachment_metadata' );
		if ( $path['issue'] || ! is_string( $path['value'] ) || ( $meta['issue'] && 'merge_source_missing' !== $meta['issue'] ) || ( ! $meta['issue'] && ! is_array( $meta['value'] ) ) ) {
			throw new \RuntimeException( 'shortcode_variant_metadata_unreadable' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh bounded metadata identity, values prepared, no cache or hydration.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,meta_key,SHA2(meta_value,256) AS fingerprint FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key IN ('_wp_attached_file','_wp_attachment_metadata') ORDER BY meta_id LIMIT 5", $id ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) !== ( $meta['issue'] ? 1 : 2 ) ) {
			throw new \RuntimeException( 'shortcode_variant_metadata_unreadable' );
		}
		$seen = array();
		foreach ( $rows as $row ) {
			$source = '_wp_attached_file' === $row['meta_key'] ? $path : $meta;
			if ( isset( $seen[ $row['meta_key'] ] ) || $source['issue'] || hash( 'sha256', (string) maybe_serialize( $source['value'] ) ) !== $row['fingerprint'] ) {
				throw new \RuntimeException( 'shortcode_variant_metadata_changed' );
			}
			$seen[ $row['meta_key'] ] = true;
		}
		$data  = $meta['issue'] ? array() : $meta['value'];
		$sizes = $data['sizes'] ?? array();
		if ( ! is_array( $sizes ) || count( $sizes ) > 100 ) {
			throw new \RuntimeException( 'shortcode_variant_budget' );
		}
		if ( ! empty( $data['original_image'] ) ) {
			if ( ! is_string( $data['original_image'] ) || isset( $sizes['__safe_media_cleaner_original__'] ) ) {
				throw new \RuntimeException( 'shortcode_variant_metadata_unreadable' );
			}
			$sizes['__safe_media_cleaner_original__'] = array( 'file' => $data['original_image'] );
		}
		ksort( $sizes );
		return array(
			'id'     => $id,
			'rows'   => $rows,
			'path'   => $path['value'],
			'width'  => $data['width'] ?? null,
			'height' => $data['height'] ?? null,
			'sizes'  => $sizes,
		);
	}

	/**
	 * Prove all indexed size names, dimensions and bytes match the canonical item.
	 *
	 * @param array $ids Duplicate to canonical mapping.
	 * @param array $identities Approved original fingerprints.
	 * @return array Versioned proof, included in digest and journal.
	 * @throws \RuntimeException Missing or different variant, changed metadata.
	 */
	public static function capture( array $ids, array $identities ): array {
		$states = array();
		$files  = array();
		$root   = wp_get_upload_dir()['basedir'];
		foreach ( array_unique( array_merge( array_keys( $ids ), array_values( $ids ) ) ) as $id ) {
			$state = self::state( (int) $id );
			if ( ! isset( $identities[ $id ] ) || $state['path'] !== $identities[ $id ]['path'] ) {
				throw new \RuntimeException( 'shortcode_variant_metadata_changed' );
			}
			$states[ $id ] = $state;
		}
		foreach ( $ids as $old_id => $new_id ) {
			$old = $states[ $old_id ];
			$new = $states[ $new_id ];
			if ( $old['width'] !== $new['width'] || $old['height'] !== $new['height'] || array_keys( $old['sizes'] ) !== array_keys( $new['sizes'] ) ) {
				throw new \RuntimeException( 'shortcode_variant_mismatch' );
			}
			foreach ( $old['sizes'] as $size => $old_size ) {
				$new_size = $new['sizes'][ $size ];
				if ( ! is_array( $old_size ) || ! is_array( $new_size ) ) {
					throw new \RuntimeException( 'shortcode_variant_metadata_unreadable' ); }
				foreach ( array( 'width', 'height', 'mime-type' ) as $field ) {
					if ( ( $old_size[ $field ] ?? null ) !== ( $new_size[ $field ] ?? null ) ) {
						throw new \RuntimeException( 'shortcode_variant_mismatch' ); }
				}
				$pair = array();
				foreach ( array( array( $old, $old_size ), array( $new, $new_size ) ) as $item ) {
					if ( ! is_string( $item[1]['file'] ?? null ) || wp_basename( $item[1]['file'] ) !== $item[1]['file'] ) {
						throw new \RuntimeException( 'shortcode_variant_metadata_unreadable' ); }
					$path = ( '.' === dirname( $item[0]['path'] ) ? '' : dirname( $item[0]['path'] ) . '/' ) . $item[1]['file'];
					$file = Duplicate_Scanner::fingerprint( $root, $path );
					if ( empty( $file['sha256'] ) ) {
						throw new \RuntimeException( 'shortcode_variant_unreadable' ); }
					$files[ $path ] = $file;
					$pair[]         = $file['sha256'];
				}
				if ( $pair[0] !== $pair[1] ) {
					throw new \RuntimeException( 'shortcode_variant_mismatch' ); }
			}
		}
		foreach ( $states as $id => $state ) {
			if ( self::state( (int) $id ) !== $state ) {
				throw new \RuntimeException( 'shortcode_variant_metadata_changed' ); }
		}
		return array(
			'version' => 1,
			'states'  => $states,
			'files'   => $files,
		);
	}

	/**
	 * Revalidate raw metadata and all derivative payloads before every step.
	 *
	 * @param array $write Approved source write.
	 * @throws \RuntimeException Changed or missing proof.
	 */
	public static function verify( array $write ): void {
		if ( ! in_array( $write['writer'] ?? '', array( 'shortcode-builders:1', 'content:2' ), true ) ) {
			return; }
		$proof = $write['variant_proof'] ?? null;
		if ( ! is_array( $proof ) || 1 !== ( $proof['version'] ?? null ) || empty( $proof['states'] ) || count( $proof['states'] ) > 11 || count( $proof['files'] ?? array() ) > 1111 ) {
			throw new \RuntimeException( 'shortcode_variant_proof_missing' ); }
		foreach ( $proof['states'] as $id => $state ) {
			if ( self::state( (int) $id ) !== $state ) {
				throw new \RuntimeException( 'shortcode_variant_metadata_changed' ); }
		}
		foreach ( $proof['files'] as $path => $file ) {
			$fresh = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $path );
			if ( empty( $fresh['sha256'] ) || $file['sha256'] !== $fresh['sha256'] ) {
				throw new \RuntimeException( 'shortcode_variant_payload_changed' ); }
		}
	}

	/**
	 * Fence the approved metadata identities in the same source CAS statement.
	 *
	 * @param array $write Verified write.
	 * @return string Prepared predicates.
	 */
	public static function sql_guard( array $write ): string {
		if ( ! in_array( $write['writer'] ?? '', array( 'shortcode-builders:1', 'content:2' ), true ) ) {
			return ''; }
		global $wpdb;
		$sql = '';
		foreach ( $write['variant_proof']['states'] as $id => $state ) {
			$sql .= $wpdb->prepare( " AND %d=(SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key IN ('_wp_attached_file','_wp_attachment_metadata'))", count( $state['rows'] ), $id );
			foreach ( $state['rows'] as $row ) {
				$sql .= $wpdb->prepare( " AND EXISTS(SELECT 1 FROM {$wpdb->postmeta} WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=%s AND SHA2(meta_value,256)=%s)", $row['meta_id'], $id, $row['meta_key'], $row['fingerprint'] );
			}
		}
		return $sql;
	}
}
