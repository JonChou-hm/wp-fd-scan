<?php
/**
 * Private, resumable recovery archives with manifest-bound receipts.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Recovery archives are private, user-bound and expire after one day. */
final class Recovery_Export {
	const PREFIX    = 'safe_media_cleaner_export_';
	const MAX_FILE  = 67108864;
	const MAX_TOTAL = 536870912;

	/** Register authenticated streaming and bounded expiry cleanup. */
	public static function init(): void {
		add_action( 'admin_post_safe_media_cleaner_export', array( __CLASS__, 'download' ) );
		add_action( 'safe_media_cleaner_export_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Validate/retrieve records and fingerprint the complete recovery state.
	 *
	 * @param array $ids Selected attachment IDs.
	 * @throws \RuntimeException Invalid or incomplete recovery state.
	 */
	public static function snapshot( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids || count( $ids ) > 100 ) {
			throw new \RuntimeException( __( 'Select between 1 and 100 recovery items.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		sort( $ids, SORT_NUMERIC );
		$rows = Quarantine::records_for( $ids );
		if ( count( $rows ) !== count( $ids ) ) {
			throw new \RuntimeException( __( 'Some selected items no longer have recovery records.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$files = array();
		$total = 0;
		$items = array();
		foreach ( $ids as $id ) {
			$row = $rows[ $id ];
			if ( ! empty( $row['owner_id'] ) && ! in_array( (int) $row['owner_id'], $ids, true ) ) {
				throw new \RuntimeException( __( 'Include the payload owner and all shared media items in the export.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			foreach ( Quarantine::shared_with( $id ) as $sibling ) {
				if ( ! in_array( (int) $sibling, $ids, true ) ) {
					throw new \RuntimeException( __( 'Export shared media items together.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
			}
			$manifest = json_decode( $row['files'], true );
			if ( ! is_array( $manifest ) || ( ! $manifest && empty( $row['owner_id'] ) ) ) {
				throw new \RuntimeException( __( 'Recovery manifest is incomplete. Restore or review this item first.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			foreach ( $manifest as $entry ) {
				if ( ! is_array( $entry ) || ! self::relative( $entry['from'] ?? '' ) || ! self::relative( $entry['to'] ?? '' ) || ! preg_match( '/^[a-f0-9]{64}$/D', $entry['sha256'] ?? '' ) || ! isset( $entry['bytes'] ) || $entry['bytes'] < 0 || $entry['bytes'] > self::MAX_FILE ) {
					throw new \RuntimeException( __( 'Export requires verified manifests and files no larger than 64 MiB.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
				$total += (int) $entry['bytes'];
				if ( $total > self::MAX_TOTAL ) {
					throw new \RuntimeException( __( 'Export at most 512 MiB per archive; use smaller selections.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
				$files[] = array(
					'id'      => $id,
					'from'    => $entry['from'],
					'to'      => $entry['to'],
					'sha256'  => $entry['sha256'],
					'bytes'   => (int) $entry['bytes'],
					'archive' => 'payload/' . $id . '/' . $entry['to'],
				);
				if ( count( $files ) > 5000 ) {
					throw new \RuntimeException( __( 'Export at most 5,000 payload files at once.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
			}
			$items[] = array(
				'attachment_id' => $id,
				'record_id'     => (int) $row['id'],
				'owner_id'      => (int) ( $row['owner_id'] ?? 0 ),
				'files'         => $manifest,
				'metadata'      => Recovery_Format::meta( $id, '_wp_attachment_metadata' ),
				'backup_sizes'  => Recovery_Format::backups( $id ),
				'post'          => Recovery_Format::post( $id ),
				'context'       => Recovery_Format::context( $id ),
				'attached_file' => Recovery_Format::meta( $id, '_wp_attached_file' ),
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
			throw new \RuntimeException( __( 'Recovery metadata exceeds the bounded export limit.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		return array(
			'ids'         => $ids,
			'manifest'    => $data,
			'files'       => $files,
			'fingerprint' => hash( 'sha256', $json ),
		);
	}

	/**
	 * Strict relative archive/upload path, with no traversal or control characters.
	 *
	 * @param mixed $path Relative path.
	 */
	public static function relative( $path ): bool {
		return is_string( $path ) && '' !== $path && '/' !== $path[0] && ! preg_match( '~[\\\\:\x00-\x1f]|(?:^|/)\.{1,2}(?:/|$)~', $path ) && false === strpos( $path, '//' );
	}

	/**
	 * Create a private archive job. No existing payload is changed.
	 *
	 * @param array $ids Recovery IDs.
	 * @param bool  $live Read live files without authorizing purge.
	 * @throws \RuntimeException Missing authorization, ZIP support or private storage.
	 */
	public static function start( array $ids, bool $live = false ): array {
		self::authorize();
		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new \RuntimeException( __( 'The PHP ZIP extension is required for recovery exports.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$snapshot = $live ? Live_Recovery_Snapshot::read( $ids ) : self::snapshot( Index::with_copies( array_values( array_filter( array_map( 'absint', $ids ) ) ) ) );
		$token    = bin2hex( random_bytes( 24 ) );
		$root     = self::root();
		$zip      = new \ZipArchive();
		if ( true !== $zip->open( $root . '/' . $token . '.zip', \ZipArchive::CREATE | \ZipArchive::EXCL ) ) {
			throw new \RuntimeException( __( 'Could not create private recovery archive.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$instructions = "Rapid Media Reclaim recovery archive, format 3.\nVerify SHA-256 checksums in manifest.json before restoring payloads.\nEach payload/<attachment ID>/<relative path> maps to the uploads-relative 'from' path.\nDo not overwrite existing files. Use the plugin Restore action while its recovery records remain available.\nAttachment metadata is included as JSON for manual disaster recovery; never execute it as PHP.\n";
		$ok           = $zip->addFromString( 'manifest.json', wp_json_encode( $snapshot['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ) ) && $zip->addFromString( 'RESTORE.txt', $instructions );
		$closed       = $zip->close();
		if ( ! $ok || ! $closed ) {
			wp_delete_file( $root . '/' . $token . '.zip' );
			throw new \RuntimeException( __( 'Could not save recovery manifest.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$job = array(
			'token'        => $token,
			'live'         => $live,
			'storage_root' => $root,
			'owner'        => get_current_user_id(),
			'expires'      => time() + DAY_IN_SECONDS,
			'cursor'       => 0,
			'verified'     => 0,
			'status'       => 'building',
			'snapshot'     => $snapshot,
			'delivered'    => false,
			'confirmed'    => false,
		);
		if ( ! add_option( self::PREFIX . $token, $job, '', false ) ) {
			wp_delete_file( $root . '/' . $token . '.zip' );
			throw new \RuntimeException( __( 'Could not save export progress.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		wp_schedule_single_event( $job['expires'], 'safe_media_cleaner_export_cleanup', array( $token ) );
		return self::present( $job );
	}

	/**
	 * Add one bounded file, preserving source identities and durable progress.
	 *
	 * @param string $token Private job token.
	 * @throws \RuntimeException Invalid source/state or archive I/O.
	 */
	public static function step( string $token ): array {
		global $wpdb;
		self::authorize();
		$lock = 'safe_media_cleaner_export_' . hash( 'sha256', $wpdb->prefix . $token );
		$lock = substr( $lock, 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live lock, not cacheable.
			throw new \RuntimeException( __( 'This export is busy. Retry shortly.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		try {
			$job     = self::job( $token );
			$current = ! empty( $job['live'] ) ? Live_Recovery_Snapshot::read( $job['snapshot']['ids'] ) : self::snapshot( $job['snapshot']['ids'] );
			if ( ! hash_equals( $job['snapshot']['fingerprint'], $current['fingerprint'] ) ) {
				throw new \RuntimeException( __( 'Recovery state changed. Start a new export.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			if ( 'ready' === $job['status'] ) {
				return self::present( $job );
			}
			if ( 'verifying' === $job['status'] ) {
				self::verify_archive( $job );
				if ( count( $job['snapshot']['files'] ) === $job['verified'] ) {
					$job['status'] = 'ready';
					if ( ! empty( $job['live'] ) ) {
						$job['archive_sha256'] = hash_file( 'sha256', self::job_root( $job ) . '/' . $token . '.zip' );
					}
				}
				if ( ! update_option( self::PREFIX . $token, $job, false ) ) {
					throw new \RuntimeException( __( 'Could not save archive verification progress.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
				return self::present( $job );
			}
			$zip = new \ZipArchive();
			if ( true !== $zip->open( self::job_root( $job ) . '/' . $token . '.zip' ) ) {
				throw new \RuntimeException( __( 'Recovery archive is missing or damaged.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			$cursor = (int) $job['cursor'];
			try {
				foreach ( array_slice( $job['snapshot']['files'], $cursor, 1 ) as $file ) {
					$source = ! empty( $job['live'] ) ? wp_get_upload_dir()['basedir'] . '/' . $file['from'] : Quarantine::dir() . '/' . $file['id'] . '/' . $file['to'];
					if ( ! Storage::local_path( $source ) || ! is_file( $source ) || ! is_readable( $source ) || (int) filesize( $source ) !== $file['bytes'] || ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', $source ) ) || ! $zip->addFile( $source, $file['archive'] ) ) {
						throw new \RuntimeException( __( 'A recovery payload is missing, changed or unreadable. Nothing was deleted.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
					}
					++$cursor;
				}
			} finally {
				$closed = $zip->close();
			}
			if ( ! $closed ) {
				throw new \RuntimeException( __( 'Archive write failed. Check private temporary storage.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			$job['cursor'] = $cursor;
			if ( count( $job['snapshot']['files'] ) === $cursor ) {
				$job['status'] = 'verifying';
			}
			if ( ! update_option( self::PREFIX . $token, $job, false ) ) {
				throw new \RuntimeException( __( 'Could not save export progress. Retry this step.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			return self::present( $job );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live lock.
		}
	}

	/**
	 * Verify every archived payload by streaming; completion is never inferred from file existence.
	 *
	 * @param array $job Export state.
	 * @throws \RuntimeException Invalid archived payload.
	 */
	private static function verify_archive( array &$job ): void {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( self::job_root( $job ) . '/' . $job['token'] . '.zip' ) ) {
			throw new \RuntimeException( __( 'Could not verify archive.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		try {
			foreach ( array_slice( $job['snapshot']['files'], $job['verified'], 1 ) as $file ) {
				$stream = $zip->getStream( $file['archive'] );
				if ( ! $stream ) {
					throw new \RuntimeException( __( 'Archive payload is missing.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
				$hash  = hash_init( 'sha256' );
				$bytes = hash_update_stream( $hash, $stream );
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Verify the local ZIP entry stream.
				++$job['verified'];
				if ( $bytes !== $file['bytes'] || ! hash_equals( $file['sha256'], hash_final( $hash ) ) ) {
					throw new \RuntimeException( __( 'Archive checksum verification failed.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
			}
		} finally {
			$zip->close();
		}
	}

	/**
	 * Explicit human attestation, separate from download delivery.
	 *
	 * @param string $token Export job.
	 * @throws \RuntimeException Incomplete or stale export.
	 */
	public static function confirm( string $token ): array {
		self::authorize();
		$job     = self::job( $token );
		$current = ! empty( $job['live'] ) ? Live_Recovery_Snapshot::read( $job['snapshot']['ids'] ) : self::snapshot( $job['snapshot']['ids'] );
		if ( 'ready' !== $job['status'] || ! $job['delivered'] || ! hash_equals( $job['snapshot']['fingerprint'], $current['fingerprint'] ) ) {
			throw new \RuntimeException( __( 'Download a current, complete recovery archive before confirming your saved backup.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		if ( ! empty( $job['live'] ) ) {
			self::live_archive( $job );
		}
		$job['confirmed'] = time();
		self::save_receipt_state( $token, $job );
		if ( ! empty( $job['live'] ) ) {
			return self::present( $job );
		}
		foreach ( $current['manifest']['items'] as $item ) {
			$receipt = array(
				'record_id' => $item['record_id'],
				'digest'    => hash( 'sha256', wp_json_encode( $item ) ),
				'saved'     => time(),
			);
			update_post_meta( $item['attachment_id'], '_safe_media_cleaner_backup', $receipt );
			if ( get_post_meta( $item['attachment_id'], '_safe_media_cleaner_backup', true ) !== $receipt ) {
				throw new \RuntimeException( __( 'Could not save the backup receipt.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
		}
		return self::present( $job );
	}



	/**
	 * Resume an owner-bound live archive without creating another private copy.
	 *
	 * @param string $token Export token.
	 * @return array Public progress.
	 * @throws \RuntimeException Missing or non-live export.
	 */
	public static function live_status( string $token ): array {
		self::authorize();
		$job = self::job( $token );
		if ( empty( $job['live'] ) ) {
			throw new \RuntimeException( 'retirement_saved_backup_required' ); }
		return self::present( $job );
	}

	/**
	 * Validate an owner-confirmed live backup against these exact current items.
	 *
	 * @param string $token Export token.
	 * @param array  $ids Immutable duplicate IDs.
	 * @return string Current logical snapshot digest.
	 * @throws \RuntimeException Missing, stale or undelivered backup.
	 */
	public static function live_proof( string $token, array $ids ): string {
		self::authorize();
		$job     = self::job( $token );
		$current = Live_Recovery_Snapshot::read( $ids );
		if ( empty( $job['live'] ) || 'ready' !== $job['status'] || ! $job['confirmed'] || ! $job['delivered'] || ! hash_equals( $current['fingerprint'], $job['snapshot']['fingerprint'] ) ) {
			throw new \RuntimeException( 'retirement_saved_backup_required' ); }
		self::live_archive( $job );
		return $current['fingerprint'];
	}

	/**
	 * Saved attachment metadata digests remain comparable after payloads move.
	 *
	 * @param string $token Confirmed live archive token.
	 * @param array  $ids Immutable selected IDs.
	 * @return array Attachment ID to metadata digest.
	 * @throws \RuntimeException Wrong or unconfirmed archive.
	 */
	public static function live_metadata( string $token, array $ids ): array {
		self::authorize();
		$job = self::job( $token );
		sort( $ids, SORT_NUMERIC );
		if ( empty( $job['live'] ) || ! $job['confirmed'] || $ids !== $job['snapshot']['ids'] ) {
			throw new \RuntimeException( 'retirement_saved_backup_required' ); }
		$out = array();
		foreach ( $job['snapshot']['manifest']['items'] as $item ) {
			$data = array();
			foreach ( array( 'metadata', 'backup_sizes', 'post', 'context', 'attached_file' ) as $key ) {
				$data[ $key ] = $item[ $key ]; }
			$out[ $item['attachment_id'] ] = hash( 'sha256', wp_json_encode( $data ) );
		}
		return $out;
	}

	/**
	 * A live archive must still match the independently verified completed bytes.
	 *
	 * @param array $job Owner-bound export state.
	 * @throws \RuntimeException Missing or changed archive.
	 */
	private static function live_archive( array $job ): void {
		$file = Duplicate_Scanner::fingerprint( self::job_root( $job ), $job['token'] . '.zip', self::MAX_FILE + Recovery_Archive::MANIFEST_LIMIT + 1048576 );
		if ( empty( $file['sha256'] ) || ! is_string( $job['archive_sha256'] ?? null ) || ! hash_equals( $job['archive_sha256'], $file['sha256'] ) ) {
			throw new \RuntimeException( 'retirement_backup_archive_changed' ); }
	}

	/**
	 * Persist and reread receipt state, treating an unchanged valid retry as success.
	 *
	 * @param string $token Export token.
	 * @param array  $job Complete intended state.
	 * @throws \RuntimeException Receipt state could not be persisted.
	 */
	private static function save_receipt_state( string $token, array $job ): void {
		$saved    = update_option( self::PREFIX . $token, $job, false );
		$verified = get_option( self::PREFIX . $token );
		if ( $verified !== $job || ( ! $saved && ! is_array( $verified ) ) ) {
			throw new \RuntimeException( __( 'Could not save the recovery delivery or confirmation receipt. Retry before deleting media.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at presentation boundaries.
		}
	}

	/**
	 * Verify a saved backup receipt against the exact current recovery record.
	 *
	 * @param int   $id Attachment ID.
	 * @param array $record Current recovery row.
	 */
	public static function is_backed_up( int $id, array $record ): bool {
		$receipt = get_post_meta( $id, '_safe_media_cleaner_backup', true );
		try {
			$item = self::receipt_item( $id, $record );
		} catch ( \RuntimeException $error ) {
			try {
				$item = self::receipt_item( $id, $record, false );
			} catch ( \RuntimeException $invalid ) {
				try {
					$item = self::legacy_receipt_item( $id, $record );
				} catch ( \RuntimeException $unsupported ) {
					return false;
				}
			}
		}
		$v2 = $item;
		unset( $v2['context'] );
		$legacy = $item;
		unset( $legacy['post'], $legacy['backup_sizes'], $legacy['context'] );
		$legacy['metadata'] = in_array( $legacy['metadata'], array( '', false, array() ), true ) ? false : $legacy['metadata'];
		if ( ! is_array( $receipt ) || empty( $receipt['saved'] ) || ! is_string( $receipt['digest'] ?? null ) || (int) ( $receipt['record_id'] ?? 0 ) !== (int) $record['id'] || ( ! hash_equals( $receipt['digest'], hash( 'sha256', wp_json_encode( $item ) ) ) && ! hash_equals( $receipt['digest'], hash( 'sha256', wp_json_encode( $legacy ) ) ) && ! hash_equals( $receipt['digest'], hash( 'sha256', wp_json_encode( $v2 ) ) ) ) ) {
			return false; }
		foreach ( (array) $item['files'] as $file ) {
			if ( ! is_array( $file ) || ! self::relative( $file['to'] ?? '' ) || empty( $file['sha256'] ) ) {
				return false; }
			$path = Quarantine::dir() . '/' . $id . '/' . $file['to'];
			if ( ! Storage::local_path( $path ) || ! is_file( $path ) || (int) filesize( $path ) !== (int) $file['bytes'] || ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', $path ) ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Original format-one receipt contract, independent of reconstruction eligibility.
	 *
	 * @param int   $id Attachment ID.
	 * @param array $row Recovery row.
	 */
	private static function legacy_receipt_item( int $id, array $row ): array {
		return array(
			'attachment_id' => $id,
			'record_id'     => (int) $row['id'],
			'owner_id'      => (int) ( $row['owner_id'] ?? 0 ),
			'files'         => json_decode( $row['files'], true ),
			'metadata'      => Recovery_Format::meta( $id, '_wp_attachment_metadata' ),
			'attached_file' => Recovery_Format::meta( $id, '_wp_attached_file' ),
		);
	}

	/**
	 * Canonical receipt payload, independent of other selected attachments.
	 *
	 * @param int   $id Attachment ID.
	 * @param array $row Recovery row.
	 * @param bool  $context Include version-three context.
	 */
	private static function receipt_item( int $id, array $row, bool $context = true ): array {
		$item = array(
			'attachment_id' => $id,
			'record_id'     => (int) $row['id'],
			'owner_id'      => (int) ( $row['owner_id'] ?? 0 ),
			'files'         => json_decode( $row['files'], true ),
			'metadata'      => Recovery_Format::meta( $id, '_wp_attachment_metadata' ),
			'backup_sizes'  => Recovery_Format::backups( $id ),
			'post'          => Recovery_Format::post( $id ),
			'attached_file' => Recovery_Format::meta( $id, '_wp_attached_file' ),
		);
		if ( $context ) {
			$file = $item['attached_file'];
			unset( $item['attached_file'] );
			$item['context']       = Recovery_Format::context( $id );
			$item['attached_file'] = $file;
		}
		return $item;
	}

	/**
	 * Remove private archives before uninstall removes their discovery options.
	 *
	 * @return bool False retains plugin metadata for a cleanup retry.
	 */
	public static function remove_for_uninstall(): bool {
		global $wpdb;
		$cursor = '';
		do {
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name > %s ORDER BY option_name LIMIT 50", $wpdb->esc_like( self::PREFIX ) . '%', $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stream bounded private export jobs during uninstall.
			if ( $wpdb->last_error ) {
				return false;
			}
			foreach ( $names as $name ) {
				$cursor = $name;
				$token  = substr( $name, strlen( self::PREFIX ) );
				if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
					return false;
				}
				$job = get_option( $name );
				if ( ! is_array( $job ) ) {
					return false;
				}
				$job['expires'] = 0;
				update_option( $name, $job, false );
				self::cleanup( $token );
				if ( false !== get_option( $name ) ) {
					return false;
				}
				wp_clear_scheduled_hook( 'safe_media_cleaner_export_cleanup', array( $token ) );
			}
			$count = count( $names );
		} while ( 50 === $count );
		wp_unschedule_hook( 'safe_media_cleaner_discovery_cleanup' );
		return true;
	}

	/**
	 * Current user-bound export state. Tokens are never sufficient authorization.
	 *
	 * @param string $token Export job.
	 * @throws \RuntimeException Invalid job.
	 */
	private static function job( string $token ): array {
		if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			throw new \RuntimeException( __( 'Invalid recovery export.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$job = get_option( self::PREFIX . $token );
		if ( ! is_array( $job ) || get_current_user_id() !== $job['owner'] || $job['expires'] < time() ) {
			throw new \RuntimeException( __( 'Recovery export expired or belongs to another user.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		return $job;
	}

	/**
	 * Keep each archive bound to its original storage location across runtime configuration changes.
	 *
	 * @param array $job Private export state.
	 * @throws \RuntimeException Original private storage is unavailable or unsafe.
	 */
	private static function job_root( array $job ): string {
		$root = $job['storage_root'] ?? '';
		if ( is_string( $root ) && Storage::local_path( $root ) && false !== realpath( $root ) ) {
			$root = realpath( $root ); }
		if ( ! is_string( $root ) || ! preg_match( '/^rapid-media-reclaim-[a-f0-9]{24}$/D', basename( $root ) ) || ! Storage::local_path( $root ) || ! is_dir( $root ) || ( fileperms( $root ) & 0077 ) ) {
			throw new \RuntimeException( __( 'The original private export storage is unavailable. Restore that storage before retrying cleanup or downloading.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the presentation boundary.
		}
		foreach ( array( ABSPATH, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH, wp_get_upload_dir()['basedir'], $_SERVER['DOCUMENT_ROOT'] ?? '' ) as $public_root ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Server-owned document root is used only for restrictive containment checks.
			$resolved_root = '' !== (string) $public_root ? realpath( (string) $public_root ) : false;
			$public_root   = rtrim( (string) ( false !== $resolved_root ? $resolved_root : $public_root ), '/\\' );
			if ( '' !== $public_root && 0 === strpos( $root . '/', $public_root . '/' ) ) {
				throw new \RuntimeException( __( 'Export storage is inside a public web root. Download and cleanup were refused.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at presentation.
			}
		}
		return $root;
	}

	/**
	 * Create private storage outside the public uploads directory.
	 *
	 * @throws \RuntimeException Unsafe temporary directory.
	 */
	public static function root(): string {
		$temporary = realpath( get_temp_dir() );
		if ( false === $temporary || ! Storage::local_path( get_temp_dir() ) ) {
			throw new \RuntimeException( __( 'Private temporary storage must resolve to a local non-symlink directory.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at presentation.
		}
		$root      = rtrim( $temporary, '/\\' ) . '/rapid-media-reclaim-' . substr( hash_hmac( 'sha256', ABSPATH . ':' . get_current_blog_id(), wp_salt() ), 0, 24 );
		$uploads   = rtrim( wp_get_upload_dir()['basedir'], '/\\' );
		$web_roots = array( ABSPATH, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH, isset( $_SERVER['DOCUMENT_ROOT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) : '' );
		foreach ( $web_roots as $web_root ) {
			$resolved_root = '' !== (string) $web_root ? realpath( (string) $web_root ) : false;
			$web_root      = rtrim( (string) ( false !== $resolved_root ? $resolved_root : $web_root ), '/\\' );
			if ( '' !== $web_root && 0 === strpos( $root . '/', $web_root . '/' ) ) {
				throw new \RuntimeException( __( 'Recovery export storage must be outside every configured public web root.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
		}
		if ( ! Storage::local_path( $root ) || 0 === strpos( $root . '/', $uploads . '/' ) || ! wp_mkdir_p( $root ) ) {
			throw new \RuntimeException( __( 'Private temporary storage is unavailable.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		chmod( $root, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private export directory, never public uploads.
		if ( ! is_writable( $root ) || ( fileperms( $root ) & 0077 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Must verify actual local private-storage permissions without remote filesystem adapters.
			throw new \RuntimeException( __( 'Recovery export storage must be private.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		return $root;
	}

	/**
	 * Require the plugin capability for every public service method.
	 *
	 * @throws \RuntimeException Unauthorized access.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			throw new \RuntimeException( __( 'You cannot export recovery data.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
	}

	/**
	 * Public state omits source paths, internal manifests and private storage.
	 *
	 * @param array $job Internal job state.
	 */
	private static function present( array $job ): array {
		$url = add_query_arg(
			array(
				'action' => 'safe_media_cleaner_export',
				'token'  => $job['token'],
			),
			admin_url( 'admin-post.php' )
		);
		return array(
			'token'        => $job['token'],
			'status'       => $job['status'],
			'completed'    => $job['cursor'],
			'total'        => count( $job['snapshot']['files'] ),
			'expires'      => $job['expires'],
			'confirmed'    => (bool) $job['confirmed'],
			'download_url' => add_query_arg( '_wpnonce', wp_create_nonce( 'safe_media_cleaner_export_' . $job['token'] ), $url ),
		);
	}

	/**
	 * Stream an authenticated export and record delivery, never proof of retention.
	 *
	 * @throws \RuntimeException Unauthorized service access.
	 */
	public static function download(): void {
		global $wpdb;
		self::authorize();
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked immediately below.
		check_admin_referer( 'safe_media_cleaner_export_' . $token );
		$lock    = substr( 'safe_media_cleaner_export_' . hash( 'sha256', $wpdb->prefix . $token ), 0, 64 );
		$locked  = false;
		$problem = null;
		try {
			$locked = '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Coordinate delivery with expiry and archive writes.
			if ( ! $locked ) {
				throw new \RuntimeException( __( 'This export is busy. Retry the download shortly.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped at the error boundary below.
			}
			$job = self::job( $token );
			if ( 'ready' !== $job['status'] ) {
				throw new \RuntimeException( __( 'Recovery export is not ready.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			$path = self::job_root( $job ) . '/' . $token . '.zip';
			if ( ! Storage::local_path( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
				throw new \RuntimeException( __( 'Recovery export is unavailable.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			if ( ! empty( $job['live'] ) ) {
				self::live_archive( $job );
			}
			$job['delivered'] = time();
			self::save_receipt_state( $token, $job );
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="rapid-media-reclaim-recovery.zip"' );
			header( 'Content-Length: ' . filesize( $path ) );
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream the exact authorized private archive.
		} catch ( \RuntimeException $error ) {
			$problem = $error;
		} finally {
			if ( $locked ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release the live delivery lock before terminating the request.
			}
		}
		if ( $problem ) {
			wp_die( esc_html( $problem->getMessage() ), '', array( 'response' => 409 ) );
		}
		exit;
	}

	/**
	 * Delete only this exact expired archive and progress record.
	 *
	 * @param string $token Export job token.
	 */
	public static function cleanup( string $token ): void {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			return;
		}
		$job = get_option( self::PREFIX . $token );
		if ( ! is_array( $job ) || $job['expires'] > time() ) {
			return;
		}
		$lock = substr( 'safe_media_cleaner_export_' . hash( 'sha256', $wpdb->prefix . $token ), 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Coordinate expiry with an active writer.
			wp_schedule_single_event( time() + 60, 'safe_media_cleaner_export_cleanup', array( $token ) );
			return;
		}
		$retry = false;
		try {
			$job = get_option( self::PREFIX . $token );
			if ( ! is_array( $job ) || $job['expires'] > time() ) {
				return;
			}
			$path = self::job_root( $job ) . '/' . $token . '.zip';
			if ( ! Storage::local_path( $path ) ) {
				$retry = true;
				return;
			}
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
			if ( ! file_exists( $path ) ) {
				delete_option( self::PREFIX . $token );
			}
			$retry = false !== get_option( self::PREFIX . $token, false );
		} catch ( \RuntimeException $error ) {
			$retry = true;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live lock.
			if ( $retry ) {
				wp_schedule_single_event( time() + 60, 'safe_media_cleaner_export_cleanup', array( $token ) );
			}
		}
	}
}
