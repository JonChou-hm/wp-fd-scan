<?php
/**
 * Read-only current-state comparison for a verified recovery archive.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Preview never adopts an identity, registers payloads or writes media. */
final class Recovery_Import_Plan {
	/**
	 * Detect changed site IDs, metadata, shared ownership and physical destinations.
	 *
	 * @param array $job Verified job.
	 * @param bool  $internal Include exact private identities for confirmation only.
	 */
	public static function build( array $job, bool $internal = false ): array {
		Recovery_Format::validate( $job['plan'] );
		$manifest    = $job['plan']['manifest'];
		$conflicts   = array();
		$restriction = Storage::mutation_error();
		if ( $restriction ) {
			$conflicts[] = $restriction->get_error_message();
		}
		$adopt = false;
		$site  = get_option( Recovery_Format::SITE, '' );
		if ( 2 <= $manifest['version'] ) {
			if ( untrailingslashit( $manifest['home'] ) !== untrailingslashit( get_option( 'home' ) ) || ( '' !== $site && $site !== $manifest['site_id'] ) ) {
				$conflicts[] = __( 'This backup belongs to a different site. Recovery is not a migration tool.', 'rapid-media-reclaim' );
			} else {
				$adopt = '' === $site;
			}
		}
		$identities = array();
		$items      = array();
		foreach ( $job['plan']['items'] as $id => $item ) {
			$current           = Recovery_Attachments::identity( $id );
			$identities[ $id ] = $current;
			$problem           = '';
			if ( ! empty( $current['missing'] ) ) {
				if ( 3 !== $manifest['version'] ) {
					$problem = __( 'This older backup lacks original association and alt-text context. It can only repair existing attachment records.', 'rapid-media-reclaim' );
				}
			} elseif ( 'attachment' !== $current['type'] || ! current_user_can( 'edit_post', $id ) || $current['file'] !== $item['attached_file'] || ! self::metadata_equal( $current['meta'], $item['metadata'] ) || ( 2 <= $manifest['version'] && ( $current['backups'] !== $item['backup_sizes'] || get_post( $id )->post_mime_type !== $item['post']['post_mime_type'] ) ) ) {
				$problem = __( 'The original ID is occupied, its file or metadata differs, or you cannot edit it. Review the existing media first.', 'rapid-media-reclaim' );
			}
			if ( ! empty( $current['missing'] ) && 3 === $manifest['version'] && ! Recovery_Format::context_matches( $item['context'] ) ) {
				$problem = __( 'The original parent or author is missing, changed, or cannot be edited by you. Recovery cannot detach or reassign this attachment.', 'rapid-media-reclaim' );
			}
			if ( $problem ) {
				$conflicts[] = sprintf( /* translators: 1: attachment ID, 2: recovery conflict */ __( 'Attachment #%1$d: %2$s', 'rapid-media-reclaim' ), $id, $problem );
			}
			$metadata = is_array( $item['metadata'] ) ? $item['metadata'] : array();
			$items[]  = array(
				'id'       => $id,
				'title'    => 2 <= $manifest['version'] ? $item['post']['post_title'] : wp_strip_all_tags( get_post_field( 'post_title', $id ) ),
				'mime'     => 2 <= $manifest['version'] ? $item['post']['post_mime_type'] : wp_check_filetype( $item['attached_file'] )['type'],
				'backups'  => count( $item['backup_sizes'] ?? array() ),
				'file'     => $item['attached_file'],
				'missing'  => ! empty( $current['missing'] ),
				'owner_id' => $item['owner_id'],
				'width'    => is_int( $metadata['width'] ?? null ) ? $metadata['width'] : 0,
				'height'   => is_int( $metadata['height'] ?? null ) ? $metadata['height'] : 0,
				'sizes'    => count( (array) ( $metadata['sizes'] ?? array() ) ),
				'conflict' => $problem,
			);
		}
		// Existing edit-backup metadata is never changed by a version-one repair. Validate
		// its file references against the archive, even though old exports omitted it.
		if ( 1 === $manifest['version'] ) {
			foreach ( $job['plan']['items'] as $id => $item ) {
				if ( ! empty( $identities[ $id ]['missing'] ) ) {
					continue;
				}
				$probe                                 = $job['plan'];
				$probe['items'][ $id ]['backup_sizes'] = $identities[ $id ]['backups'];
				Recovery_Format::validate( $probe );
				$owner   = $item['owner_id'] ? $item['owner_id'] : $id;
				$allowed = array_column( $job['plan']['items'][ $owner ]['files'], 'from' );
				$base    = dirname( $item['attached_file'] );
				foreach ( $identities[ $id ]['backups'] as $backup ) {
					if ( ! is_array( $backup ) || ! is_string( $backup['file'] ?? null ) || ! in_array( ( '.' === $base ? '' : $base . '/' ) . $backup['file'], $allowed, true ) ) {
						$conflicts[] = __( 'Existing edit backups are not covered by this archive. Preserve and review them before recovery.', 'rapid-media-reclaim' );
					}
				}
			}
		}
		$ownership = Quarantine::recovery_ownership( $job['plan']['files'], array_keys( $job['plan']['items'] ) );
		if ( is_wp_error( $ownership ) ) {
			$conflicts[] = $ownership->get_error_message();
		}
		$files = array();
		foreach ( $job['plan']['files'] as $file ) {
			$destination = untrailingslashit( wp_get_upload_dir()['basedir'] ) . '/' . $file['from'];
			$state       = ! Storage::local_path( $destination ) || ( file_exists( $destination ) && ! Recovery_Payload::identical( $destination, $file ) ) ? 'conflict' : ( is_file( $destination ) ? 'identical' : 'missing' );
			if ( 'conflict' === $state ) {
				$conflicts[] = sprintf( /* translators: %s: upload-relative file name */ __( 'File %s is occupied or has an unsafe parent directory. Keep the current file and resolve the conflict before retrying.', 'rapid-media-reclaim' ), $file['from'] );
			}
			$files[] = array(
				'name'  => $file['from'],
				'bytes' => $file['bytes'],
				'state' => $state,
			);
		}
		$rows = Quarantine::records_for( array_keys( $job['plan']['items'] ) );
		foreach ( $rows as $id => $row ) {
			$item   = $job['plan']['items'][ $id ];
			$stored = json_decode( $row['files'], true );
			$actual = array();
			$wanted = array();
			foreach ( $item['files'] as $file ) {
				$wanted[ $file['from'] ] = array( $file['bytes'], $file['sha256'] );
			}
			foreach ( is_array( $stored ) ? $stored : array() as $file ) {
				if ( is_array( $file ) && is_string( $file['from'] ?? null ) ) {
					$actual[ $file['from'] ] = array( $file['bytes'] ?? null, $file['sha256'] ?? null );
				}
			}
			ksort( $wanted );
			ksort( $actual );
			if ( ! is_array( $stored ) || count( $stored ) !== count( $actual ) || $wanted !== $actual || (int) $row['owner_id'] !== $item['owner_id'] ) {
				$conflicts[] = sprintf( /* translators: %d: attachment ID */ __( 'Attachment #%d has different or incomplete quarantine recovery data. Review it in Quarantine before importing.', 'rapid-media-reclaim' ), $id );
			}
		}
		$conflicts = array_values( array_unique( $conflicts ) );
		$result    = array(
			'items'             => $items,
			'files'             => $files,
			'conflicts'         => $conflicts,
			'adoption_required' => $adopt,
			'digest'            => hash( 'sha256', wp_json_encode( array( $job['archive_hash'], $job['plan'], $identities, $files, $rows, $site, $adopt ) ) ),
		);
		if ( $internal ) {
			$result['_initial'] = $identities;
		}
		return $result;
	}

	/**
	 * Treat absent WordPress metadata consistently without changing existing values.
	 *
	 * @param mixed $a Current metadata.
	 * @param mixed $b Archive metadata.
	 */
	private static function metadata_equal( $a, $b ): bool {
		return $a === $b || ( in_array( $a, array( '', false, array() ), true ) && in_array( $b, array( '', false, array() ), true ) );
	}
}
