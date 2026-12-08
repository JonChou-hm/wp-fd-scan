<?php
/**
 * Bounded, read-only recovery snapshots before a merge duplicate is quarantined.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** A live backup is never a quarantine purge receipt. */
final class Live_Recovery_Snapshot {
	/**
	 * Core attachment identity, independent of quarantine bookkeeping.
	 *
	 * @param int $id Attachment ID.
	 * @return array Allowlisted reconstruction fields.
	 */
	public static function identity( int $id ): array {
		return array(
			'metadata'      => Recovery_Format::meta( $id, '_wp_attachment_metadata' ),
			'backup_sizes'  => Recovery_Format::backups( $id ),
			'post'          => Recovery_Format::post( $id ),
			'context'       => Recovery_Format::context( $id ),
			'attached_file' => Recovery_Format::meta( $id, '_wp_attached_file' ),
		);
	}

	/**
	 * Capture existing attachment data and all ownership-checked payloads.
	 *
	 * @param array $ids Editable attachment IDs.
	 * @return array Format-three manifest and bounded archive entries.
	 * @throws \RuntimeException Unsafe, missing or excessive live payloads.
	 */
	public static function read( array $ids ): array {
		$ids = array_values( array_unique( array_map( 'absint', $ids ) ) );
		sort( $ids, SORT_NUMERIC );
		if ( ! $ids || count( $ids ) > 10 || Quarantine::records_for( $ids ) ) {
			throw new \RuntimeException( 'retirement_live_backup_required' ); }
		$items = array();
		$files = array();
		$total = 0;
		foreach ( $ids as $id ) {
			if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'delete_post', $id ) || Quarantine::shared_with( $id ) || Recovery_Import::is_protected( $id ) ) {
				throw new \RuntimeException( 'retirement_attachment_unavailable' ); }
			$metadata = Recovery_Format::meta( $id, '_wp_attachment_metadata' );
			$backups  = Recovery_Format::backups( $id );
			$attached = Recovery_Format::meta( $id, '_wp_attached_file' );
			$paths    = Quarantine::attachment_files( $id );
			if ( is_wp_error( $paths ) || ! $paths ) {
				throw new \RuntimeException( 'retirement_payload_unavailable' ); }
			sort( $paths, SORT_STRING );
			$manifest = array();
			foreach ( $paths as $relative ) {
				$file = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $relative, Recovery_Export::MAX_FILE );
				if ( empty( $file['sha256'] ) || ! Recovery_Export::relative( $relative ) ) {
					throw new \RuntimeException( 'retirement_payload_unavailable' ); }
				$total += $file['bytes'];
				if ( $total > Recovery_Export::MAX_FILE || count( $files ) >= 100 ) {
					throw new \RuntimeException( 'retirement_backup_budget' ); }
				$entry      = array(
					'from'   => $relative,
					'to'     => $relative,
					'bytes'  => $file['bytes'],
					'sha256' => $file['sha256'],
				);
				$manifest[] = $entry;
				$files[]    = array_merge(
					$entry,
					array(
						'id'      => $id,
						'archive' => 'payload/' . $id . '/' . $relative,
					)
				);
			}
			$items[] = array(
				'attachment_id' => $id,
				'record_id'     => 0,
				'owner_id'      => 0,
				'files'         => $manifest,
				'metadata'      => $metadata,
				'backup_sizes'  => $backups,
				'post'          => Recovery_Format::post( $id ),
				'context'       => Recovery_Format::context( $id ),
				'attached_file' => $attached,
			);
		}
		$data = array(
			'format'  => 'rapid-media-reclaim-recovery',
			'version' => 3,
			'site_id' => Recovery_Format::site(),
			'home'    => untrailingslashit( get_option( 'home' ) ),
			'items'   => $items,
		);
		Recovery_Format::validate(
			array(
				'manifest' => $data,
				'items'    => $items,
			)
		);
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) || strlen( $json ) > Recovery_Archive::MANIFEST_LIMIT ) {
			throw new \RuntimeException( 'retirement_backup_budget' ); }
		return array(
			'ids'         => $ids,
			'manifest'    => $data,
			'files'       => $files,
			'fingerprint' => hash( 'sha256', $json ),
		);
	}
}
