<?php
/**
 * Reversible quarantine: moves an attachment's files out of their public
 * location, restores them on request, and purges them only when asked.
 *
 * The attachment post and its metadata stay untouched while quarantined, so a
 * restore brings everything back exactly as it was.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Quarantine service. */
final class Quarantine {

	const META          = '_safe_media_cleaner_quarantine_id';
	const DIR_OPTION    = 'safe_media_cleaner_quarantine_dir';
	const PREVIEW_NONCE = 'safe_media_cleaner_preview';
	/**
	 * Whether a quarantine operation owns the process-local guard.
	 *
	 * @var bool
	 */
	private static $operating = false;

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_safe_media_cleaner_preview', array( __CLASS__, 'serve_preview' ) );
		// Deleting a quarantined attachment elsewhere (e.g. the Media Library) must not leave files behind.
		add_filter( 'pre_delete_attachment', array( __CLASS__, 'guard_external_delete' ), PHP_INT_MAX, 3 );
		// Keep quarantined file names reserved so a new upload cannot block a restore.
		add_filter( 'wp_unique_filename', array( __CLASS__, 'reserve_quarantined_names' ), 10, 3 );
	}

	/**
	 * Give a new upload another name when its name (or one of its image sizes)
	 * belongs to a quarantined item in the same folder.
	 *
	 * @param string $filename Unique file name chosen by WordPress.
	 * @param string $ext      Extension with leading dot.
	 * @param string $dir      Absolute target directory.
	 */
	public static function reserve_quarantined_names( $filename, $ext, $dir ) {
		$uploads = self::uploads_dir();
		$dir     = untrailingslashit( str_replace( '\\', '/', (string) $dir ) );
		if ( ! is_string( $filename ) || '' === $filename || ( $dir !== $uploads && 0 !== strpos( $dir, $uploads . '/' ) ) ) {
			return $filename;
		}
		$relative = $dir === $uploads ? '' : substr( $dir, strlen( $uploads ) + 1 ) . '/';
		$reserved = self::reserved_names( $relative );
		if ( ! $reserved ) {
			return $filename;
		}
		$info   = pathinfo( $filename );
		$stem   = $info['filename'];
		$suffix = isset( $info['extension'] ) ? '.' . $info['extension'] : '';
		$name   = $filename;
		$n      = 1;
		while ( self::name_reserved( $name, $reserved ) || file_exists( $dir . '/' . $name ) ) {
			$name = $stem . '-' . $n . $suffix;
			++$n;
		}
		return $name;
	}

	/**
	 * Lower-cased base names held by active quarantine records in a folder.
	 *
	 * @param string $relative Relative folder with trailing slash, or ''.
	 */
	private static function reserved_names( string $relative ): array {
		global $wpdb;
		$table  = self::table();
		$names  = array();
		$cursor = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, files FROM {$table} WHERE status = %s AND id > %d ORDER BY id LIMIT 100", 'quarantined', $cursor ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table name; stream current manifests in bounded batches.
			foreach ( (array) $rows as $row ) {
				$cursor = (int) $row['id'];
				foreach ( (array) json_decode( (string) $row['files'], true ) as $file ) {
					$from = is_array( $file ) && isset( $file['from'] ) ? (string) $file['from'] : '';
					$fdir = dirname( $from );
					$fdir = '.' === $fdir ? '' : $fdir . '/';
					if ( '' !== $from && $fdir === $relative ) {
						$names[ strtolower( wp_basename( $from ) ) ] = true;
					}
				}
			}
			$count = count( (array) $rows );
		} while ( 100 === $count );
		return $names;
	}

	/**
	 * True when a candidate name, or an image size WordPress would derive from
	 * it, matches a reserved quarantined name.
	 *
	 * @param string $name     Candidate base name.
	 * @param array  $reserved Lower-cased reserved names.
	 */
	private static function name_reserved( string $name, array $reserved ): bool {
		$name = strtolower( $name );
		if ( isset( $reserved[ $name ] ) ) {
			return true;
		}
		$stem    = preg_quote( (string) preg_replace( '/\.[^.]+$/', '', $name ), '/' );
		$pattern = '/^' . $stem . '(-\d+x\d+|-scaled|-rotated)?\.[a-z0-9]+(\.(webp|avif))?$/';
		foreach ( array_keys( $reserved ) as $taken ) {
			if ( preg_match( $pattern, $taken ) ) {
				return true;
			}
		}
		return false;
	}

	// ------------------------------------------------------------------
	// Public API.
	// ------------------------------------------------------------------

	/**
	 * Run imported recovery under the SAME lock and process guard as move/restore/purge.
	 *
	 * @param callable $callback Internal recovery operation.
	 * @return mixed Operation result.
	 * @throws \RuntimeException A concurrent/reentrant operation is running.
	 */
	public static function recovery_operation( callable $callback ) {
		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::is_operating() || self::core_deleting() || doing_action( 'delete_attachment' ) || doing_action( 'deleted_post' ) || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Shared live media-operation lock.
			throw new \RuntimeException( __( 'Another media operation is running. Retry shortly.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded at presentation.
		}
		self::$operating = true;
		try {
			return $callback();
		} finally {
			self::$operating = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release shared operation lock.
		}
	}

	/**
	 * Register imported payloads BEFORE copying, preserving existing matching records.
	 *
	 * @param array  $item Validated attachment plan.
	 * @param string $batch Durable import batch.
	 * @return array|\WP_Error Registered recovery row.
	 */
	public static function recovery_record( array $item, string $batch ) {
		if ( ! self::$operating ) {
			return new \WP_Error( 'safe_media_cleaner_lock', __( 'Recovery requires the media operation lock.', 'rapid-media-reclaim' ) );
		}
		$id  = $item['attachment_id'];
		$row = self::records_for( array( $id ) )[ $id ] ?? null;
		if ( $row ) {
			$files    = self::manifest( $row );
			$expected = array();
			foreach ( $item['files'] as $file ) {
				$expected[ $file['from'] ] = array( $file['bytes'], $file['sha256'] );
			}
			if ( is_wp_error( $files ) || count( $files ) !== count( $expected ) || (int) $row['owner_id'] !== $item['owner_id'] ) {
				return new \WP_Error( 'safe_media_cleaner_conflict', __( 'Existing quarantine recovery differs from this backup. Review it in Quarantine first.', 'rapid-media-reclaim' ) );
			}
			foreach ( $files as $file ) {
				if ( ( $expected[ $file['from'] ] ?? null ) !== array( (int) $file['bytes'], $file['sha256'] ?? '' ) ) {
					return new \WP_Error( 'safe_media_cleaner_conflict', __( 'Existing quarantine files differ from this backup.', 'rapid-media-reclaim' ) );
				}
			}
			return $row;
		}
		$files = array();
		foreach ( $item['files'] as $file ) {
			$files[] = array(
				'from'   => $file['from'],
				'to'     => $batch . '/' . $file['from'],
				'bytes'  => $file['bytes'],
				'sha256' => $file['sha256'],
			);
		}
		if ( ! self::insert_record( $id, $batch, $files, array_sum( array_column( $files, 'bytes' ) ), $item['owner_id'] ) ) {
			return new \WP_Error( 'safe_media_cleaner_manifest', __( 'Could not save recovery data. Retry before copying files.', 'rapid-media-reclaim' ) );
		}
		return self::records_for( array( $id ) )[ $id ];
	}

	/**
	 * Use normal identity-checked restore only inside the shared operation wrapper.
	 *
	 * @param int $id Registered payload owner.
	 * @return int|\WP_Error Normal recovery result.
	 */
	public static function recovery_restore( int $id ) {
		return self::$operating ? self::restore_one( $id ) : new \WP_Error( 'safe_media_cleaner_lock', __( 'Recovery requires the media operation lock.', 'rapid-media-reclaim' ) );
	}

	/**
	 * Check live ownership of imported file names using the normal ownership guard.
	 *
	 * @param array $files Payload entries.
	 * @param array $ids Complete shared group.
	 * @return true|\WP_Error Ownership result.
	 */
	public static function recovery_ownership( array $files, array $ids ) {
		$folders = array();
		foreach ( $files as $file ) {
			$dir               = dirname( $file['from'] );
			$dir               = '.' === $dir ? '' : $dir . '/';
			$folders[ $dir ][] = basename( $file['from'] );
		}
		foreach ( $folders as $dir => $names ) {
			$claimed = self::claimed_names( $dir, $ids, $names );
			if ( is_wp_error( $claimed ) ) {
				return $claimed;
			}
			if ( $claimed ) {
				return new \WP_Error( 'safe_media_cleaner_ownership', __( 'Another attachment owns a backup file name. Review that media before retrying.', 'rapid-media-reclaim' ) );
			}
		}
		return true;
	}

	/** Whether a quarantine/restore/purge operation owns this request. */
	public static function is_operating(): bool {
		return self::$operating || File_Recovery::is_operating(); }

	/** Move selected files using existing guarded recovery manifests.
	 *
	 * @param array $ids Attachment IDs.
	 * @return array Move results.
	 */
	public static function move( array $ids ): array {
		foreach ( $ids as $id ) {
			if ( Recovery_Import::is_protected( (int) $id ) ) {
				return array(
					'moved'  => array(),
					'failed' => array( self::failure( (int) $id, __( 'Resume the pending backup recovery in Tools before changing this media.', 'rapid-media-reclaim' ) ) ),
					'bytes'  => 0,
				);
			}
		}
		foreach ( $ids as $id ) {
			if ( Merge::is_protected( (int) $id ) && ! Merge_Retirement::allows( (int) $id ) ) {
				return array(
					'moved'  => array(),
					'failed' => array( self::failure( (int) $id, __( 'This file is protected by a reference recovery journal. Roll back or finish reviewing that operation first.', 'rapid-media-reclaim' ), 'merge_protected' ) ),
					'bytes'  => 0,
				);
			}
		}

		$storage_error = Storage::mutation_error();
		if ( $storage_error ) {
			return array(
				'moved'  => array(),
				'failed' => array( self::failure( 0, $storage_error->get_error_message(), 'audit_only' ) ),
				'bytes'  => 0,
			);
		}

		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::is_operating() || self::core_deleting() || doing_action( 'delete_attachment' ) || doing_action( 'deleted_post' ) || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			return array(
				'moved'  => array(),
				'failed' => array( self::failure( 0, __( 'Another media operation is running. Retry shortly.', 'rapid-media-reclaim' ), 'busy' ) ),
				'bytes'  => 0,
			);
		}
		self::$operating = true;
		try {
			do_action( 'safe_media_cleaner_operation_locked', 'move', $ids );
			return self::move_locked( $ids );
		} finally {
			self::$operating = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
		}
	}

	/**
	 * Move attachment files while holding the operation lock.
	 *
	 * @param array $ids Ids.
	 */
	private static function move_locked( array $ids ): array {
		foreach ( $ids as $id ) {
			if ( Merge::is_protected( (int) $id ) && ! Merge_Retirement::allows( (int) $id ) ) {
				return array(
					'moved'  => array(),
					'failed' => array( self::failure( (int) $id, 'merge_protected', 'merge_protected' ) ),
					'bytes'  => 0,
				);
			}
		}
		foreach ( $ids as $id ) {
			if ( Recovery_Import::is_protected( (int) $id ) ) {
				return array(
					'moved'  => array(),
					'failed' => array( self::failure( (int) $id, __( 'Resume pending recovery in Tools first.', 'rapid-media-reclaim' ) ) ),
					'bytes'  => 0,
				);
			}
		}
		$ids    = self::clean_ids( $ids );
		$batch  = Merge_Retirement::batch( $ids );
		$batch  = '' !== $batch ? $batch : strtolower( wp_generate_password( 12, false ) );
		$result = array(
			'batch'  => $batch,
			'moved'  => array(),
			'failed' => array(),
			'bytes'  => 0,
		);

		if ( ! self::ensure_dir() ) {
			foreach ( $ids as $id ) {
				$result['failed'][] = self::failure( $id, __( 'The quarantine folder could not be created. Check that the uploads folder is writable.', 'rapid-media-reclaim' ) );
			}
			return $result;
		}

		$failed_groups = array();
		$owners        = array(); // attached file => attachment ID whose record holds the moved files.
		foreach ( $ids as $id ) {
			$group_path = (string) get_post_meta( $id, '_wp_attached_file', true );
			if ( isset( $failed_groups[ $group_path ] ) ) {
				$result['failed'][] = self::failure( $id, __( 'Shared group operation incomplete. Restore the group before retrying.', 'rapid-media-reclaim' ) );
				continue;
			}
			$shared = self::shared_with( $id );
			$absent = array_diff( $shared, $ids );
			if ( $absent ) {
				$result['failed'][] = self::failure(
					$id,
					sprintf(
						/* translators: %s: comma-separated media IDs */
						__( 'This file is shared with media item %s (for example a translation). Select them together to quarantine them.', 'rapid-media-reclaim' ),
						'#' . implode( ', #', $absent )
					),
					'shared',
					array( 'shared_with' => array_values( array_map( 'intval', $shared ) ) )
				);
				continue;
			}

			$attached = (string) get_post_meta( $id, '_wp_attached_file', true );
			if ( $shared && isset( $owners[ $attached ] ) ) {
				// The files were already moved with a sibling in this batch. Keep their
				// size for display; totals only count records that hold the files.
				if ( ! self::insert_record( $id, $batch, array(), $owners[ $attached ]['bytes'], $owners[ $attached ]['id'] ) ) {
					$result['failed'][] = self::failure( $id, __( 'Could not save the shared recovery record.', 'rapid-media-reclaim' ) );
					continue;
				}
				$result['moved'][] = $id;
				continue;
			}

			$moved = self::move_one( $id, $batch );
			if ( $shared && ! is_wp_error( $moved ) ) {
				$owners[ $attached ] = array(
					'id'    => $id,
					'bytes' => (int) $moved,
				);
			}
			if ( is_wp_error( $moved ) ) {
				$failed_groups[ $group_path ] = true;
				$result['failed'][]           = self::failure( $id, $moved->get_error_message() );
				continue;
			}
			$result['moved'][] = $id;
			$result['bytes']  += $moved;
		}

		return $result;
	}

	/**
	 * Restore quarantined attachments under the operation lock.
	 *
	 * @param array $ids Ids.
	 */
	public static function restore( array $ids ): array {
		foreach ( $ids as $id ) {
			if ( Recovery_Import::is_protected( (int) $id ) ) {
				return array(
					'restored' => array(),
					'failed'   => array( self::failure( (int) $id, __( 'Resume the pending backup recovery in Tools before changing this media.', 'rapid-media-reclaim' ) ) ),
					'bytes'    => 0,
				);
			}
		}
		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::is_operating() || self::core_deleting() || doing_action( 'delete_attachment' ) || doing_action( 'deleted_post' ) || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			return array(
				'restored' => array(),
				'failed'   => array( self::failure( 0, __( 'Another media operation is running. Retry shortly.', 'rapid-media-reclaim' ), 'busy' ) ),
				'bytes'    => 0,
			);
		}
		self::$operating = true;
		try {
			do_action( 'safe_media_cleaner_operation_locked', 'restore', $ids );
			return self::restore_locked( $ids );
		} finally {
			self::$operating = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
		}
	}

	/**
	 * Restore attachment files while holding the operation lock.
	 *
	 * @param array $ids Ids.
	 */
	private static function restore_locked( array $ids ): array {
		foreach ( $ids as $id ) {
			if ( Recovery_Import::is_protected( (int) $id ) ) {
				return array(
					'restored' => array(),
					'failed'   => array( self::failure( (int) $id, __( 'Resume pending recovery in Tools first.', 'rapid-media-reclaim' ) ) ),
					'bytes'    => 0,
				);
			}
		}
		$result  = array(
			'restored' => array(),
			'failed'   => array(),
			'bytes'    => 0,
		);
		$ids     = self::clean_ids( $ids );
		$initial = self::records_for( $ids );
		foreach ( $ids as $id ) {
			if ( isset( $initial[ $id ] ) && ! self::records_for( array( $id ) ) ) {
				// Already restored together with a sibling that shares its file.
				$result['restored'][] = $id;
				continue;
			}
			$restored = self::restore_one( $id );
			if ( is_wp_error( $restored ) ) {
				$result['failed'][] = self::failure( $id, $restored->get_error_message() );
				continue;
			}
			$result['restored'][] = $id;
			$result['bytes']     += $restored;
		}
		return $result;
	}

	/**
	 * Restore all eligible attachments in a quarantine batch.
	 *
	 * @param string $batch Batch.
	 * @param int    $limit Optional attachment count per call.
	 * @throws \RuntimeException Recovery batch state could not be verified.
	 */
	public static function restore_batch( string $batch, int $limit = 0 ): array {
		global $wpdb;
		$batch = preg_replace( '/[^a-z0-9]/', '', strtolower( $batch ) );
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		$limit_sql = $limit > 0 ? ' LIMIT ' . min( 500, $limit ) : '';
		$ids       = $batch ? $wpdb->get_col(
			$wpdb->prepare( 'SELECT attachment_id FROM ' . self::table() . ' WHERE batch = %s AND status = %s ORDER BY id' . $limit_sql, $batch, 'quarantined' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		) : array();
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( __( 'Could not read the recovery batch. Retry the batch.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST JSON encodes the message.
		}
		$result = self::restore( array_map( 'intval', (array) $ids ) );
		if ( $limit > 0 ) {
			$result['remaining'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE batch=%s AND status='quarantined'", $batch ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal table and prepared batch value.
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( __( 'Could not verify the remaining recovery records. Retry the batch.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- REST JSON encodes the message.
			}
		}
		return $result;
	}

	/**
	 * Purge quarantined attachments under the operation lock.
	 *
	 * @param array $ids Ids.
	 * @param bool  $force Deprecated; never bypasses waiting or backup requirements.
	 * @param bool  $retry_only Retry only.
	 */
	public static function purge( array $ids, bool $force = false, bool $retry_only = false ): array {
		foreach ( $ids as $id ) {
			if ( Recovery_Import::is_protected( (int) $id ) ) {
				return array(
					'purged' => array(),
					'failed' => array( self::failure( (int) $id, __( 'Resume the pending backup recovery in Tools before changing this media.', 'rapid-media-reclaim' ) ) ),
					'bytes'  => 0,
				);
			}
		}
		$storage_error = Storage::mutation_error();
		if ( $storage_error ) {
			return array(
				'purged' => array(),
				'failed' => array( self::failure( 0, $storage_error->get_error_message(), 'audit_only' ) ),
				'bytes'  => 0,
			);
		}

		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::is_operating() || self::core_deleting() || doing_action( 'delete_attachment' ) || doing_action( 'deleted_post' ) || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			return array(
				'purged' => array(),
				'failed' => array( self::failure( 0, __( 'Another media operation is running. Retry shortly.', 'rapid-media-reclaim' ), 'busy' ) ),
				'bytes'  => 0,
			);
		}
		self::$operating = true;
		try {
			do_action( 'safe_media_cleaner_operation_locked', 'purge', $ids );
			return self::purge_locked( $ids, $retry_only );
		} finally {
			self::$operating = false;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
		}
	}

	/**
	 * Purge attachment files while holding the operation lock.
	 *
	 * @param array $ids Ids.
	 * @param bool  $retry_only Retry only.
	 */
	private static function purge_locked( array $ids, bool $retry_only = false ): array {
		foreach ( $ids as $id ) {
			if ( Recovery_Import::is_protected( (int) $id ) ) {
				return array(
					'purged' => array(),
					'failed' => array( self::failure( (int) $id, __( 'Resume pending recovery in Tools first.', 'rapid-media-reclaim' ) ) ),
					'bytes'  => 0,
				);
			}
		}
		$result                        = array(
			'purged' => array(),
			'failed' => array(),
			'bytes'  => 0,
		);
		$result['observation_warning'] = self::observation_warning();
		$result['observation']         = array();
		foreach ( self::clean_ids( $ids ) as $selected ) {
			$result['observation'][ $selected ] = self::observation( $selected );
		}
		$records = self::records_for( self::clean_ids( $ids ) );

		foreach ( self::clean_ids( $ids ) as $id ) {
			$record = self::records_for( array( $id ) )[ $id ] ?? null;
			if ( ! $record ) {
				$result['failed'][] = self::failure( $id, __( 'Only quarantined files can be deleted permanently.', 'rapid-media-reclaim' ), 'not_quarantined' );
				continue;
			}
			if ( ( $retry_only || ! get_post( $id ) ) && empty( $record['purge_intent'] ) ) {
				$result['failed'][] = self::failure( $id, __( 'No verified permanent deletion intent exists. Restore or review this recovery record; its payload was retained.', 'rapid-media-reclaim' ), 'purge_not_authorized' );
				continue;
			}

			// The item may have come back into use after it was quarantined (for
			// example set as a featured image). Never delete it then, even when forced.
			if ( (int) ( $record['hits'] ?? 0 ) > 0 || ( get_post( $id ) && self::in_use_now( $id, $record ) ) ) {
				$result['failed'][] = self::failure( $id, __( 'This file is in use again (for example as a featured image or in content). Restore it instead of deleting it.', 'rapid-media-reclaim' ), 'in_use' );
				continue;
			}

			// A copy that shares this file but is not in quarantine is still live:
			// deleting the file would break it.
			$live = array_values(
				array_filter(
					self::shared_with( $id ),
					static function ( $other ) {
						return 'attachment' === get_post_type( $other ) && ! self::records_for( array( $other ) );
					}
				)
			);
			if ( $live ) {
				$result['failed'][] = self::failure(
					$id,
					sprintf(
						/* translators: %s: comma-separated media IDs */
						__( 'Media item %s still uses this file and is not in quarantine. Restore this item, or quarantine that one too.', 'rapid-media-reclaim' ),
						'#' . implode( ', #', $live )
					),
					'shared_live',
					array( 'shared_with' => array_map( 'intval', $live ) )
				);
				continue;
			}

			$absent = array_diff( array_values( array_diff( array_keys( self::group_records( $id ) ), array( $id ) ) ), self::clean_ids( $ids ) );
			if ( $absent ) {
				$result['failed'][] = self::failure(
					$id,
					sprintf(
						/* translators: %s: comma-separated media IDs */
						__( 'This file is shared with quarantined media item %s. Delete them together.', 'rapid-media-reclaim' ),
						'#' . implode( ', #', $absent )
					),
					'shared',
					array( 'shared_with' => array_values( array_map( 'intval', array_values( array_diff( array_keys( self::group_records( $id ) ), array( $id ) ) ) ) ) )
				);
				continue;
			}

			// Core translation callbacks may delete every sibling at once. Verify
			// all members before any deletion intent is persisted or posts deleted.
			$members = self::group_records( $id );
			if ( ! isset( $members[ $id ] ) ) {
				$result['failed'][] = self::failure( $id, __( 'Could not verify the complete recovery group. Nothing was deleted.', 'rapid-media-reclaim' ), 'recovery_unavailable' );
				continue;
			}
			$eligible = true;
			foreach ( $members as $member => $member_record ) {
				if ( (int) ( $member_record['hits'] ?? 0 ) > 0 || ( get_post( $member ) && self::in_use_now( $member, $member_record ) ) ) {
					$result['failed'][] = self::failure( $id, __( 'A shared file is in use again. Restore the group instead of deleting it.', 'rapid-media-reclaim' ), 'in_use' );
					$eligible           = false;
					break;
				}
				$requirement = self::purge_requirement( $member, $member_record, $retry_only );
				if ( $requirement ) {
					$result['failed'][] = self::failure( $id, $requirement->get_error_message(), $requirement->get_error_code() );
					$eligible           = false;
					break;
				}
			}
			if ( ! $eligible ) {
				continue;
			}
			$purged = self::purge_one( $record, $retry_only );
			if ( is_wp_error( $purged ) ) {
				$result['failed'][] = self::failure( $id, $purged->get_error_message() );
				continue;
			}
			$result['purged'][] = $id;
			$result['bytes']   += (int) $record['bytes'];
		}
		return $result;
	}

	/**
	 * Enforce immutable waiting and current recovery-backup requirements.
	 *
	 * An already authorized interrupted cleanup may resume without rebuilding a
	 * backup from payloads it has already removed. Force is deliberately absent.
	 *
	 * @param int   $id Attachment ID.
	 * @param array $record Current quarantine record under the operation lock.
	 * @param bool  $retry_only Resume a previously authorized cleanup only.
	 * @return \WP_Error|null A policy refusal, or null when requirements pass.
	 */
	private static function purge_requirement( int $id, array $record, bool $retry_only ): ?\WP_Error {
		if ( $retry_only && ! empty( $record['purge_intent'] ) ) {
			return null;
		}
		$days    = max( 14, min( 365, (int) Settings::get()['quarantine_days'] ) );
		$created = strtotime( (string) $record['created_at'] . ' UTC' );
		if ( false === $created || time() - $created < $days * DAY_IN_SECONDS ) {
			return new \WP_Error(
				'too_recent',
				sprintf(
					/* translators: %d: minimum quarantine days. */
					__( 'Keep this file in quarantine for at least %d days before permanent deletion.', 'rapid-media-reclaim' ),
					$days
				)
			);
		}
		if ( ! Recovery_Export::is_backed_up( $id, $record ) ) {
			return new \WP_Error( 'backup_required', __( 'Download and confirm a current recovery archive before permanent deletion.', 'rapid-media-reclaim' ) );
		}
		return null;
	}

	/**
	 * Fresh group observation facts. This never grants or removes manual purge permission.
	 *
	 * @param int $id Attachment ID.
	 * @return array Conservative verification period.
	 */
	public static function observation( int $id ): array {
		global $wpdb;
		$record = self::records_for( array( $id ) )[ $id ] ?? null;
		$failed = (bool) $wpdb->last_error || ! $record;
		wp_cache_delete( $id, 'post_meta' );
		$siblings = self::shared_with( $id );
		$failed   = $failed || (bool) $wpdb->last_error || count( $siblings ) > 500;
		$root     = (int) ( $record['owner_id'] ?? 0 );
		$root     = $root ? $root : $id;
		$ids      = self::clean_ids( array_merge( array( $id, $root ), $siblings ) );
		$table    = self::table();
		$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status=%s AND (owner_id=%d OR attachment_id IN (" . implode( ',', $ids ) . ')) ORDER BY id LIMIT 501', 'quarantined', $root ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded current group, internal table and integer-only IDs; never a scan cache.
		$failed   = $failed || (bool) $wpdb->last_error || ! is_array( $rows ) || count( (array) $rows ) > 500;
		$records  = array();
		foreach ( (array) $rows as $row ) {
			$member                 = (int) $row['attachment_id'];
			$row['recognized_seen'] = Request_Watcher::seen( $member );
			$failed                 = $failed || (bool) $wpdb->last_error;
			$records[ $member ]     = $row;
		}
		$failed = $failed || (bool) array_diff( $ids, array_keys( $records ) );
		if ( $failed ) {
			Routing_Window::interrupt( 'group_unavailable' );
			$records = array();
		}
		return Routing_Window::group( $records, Routing_Window::status(), time(), (int) Settings::get()['quarantine_days'] );
	}

	/** Warning shared by manual deletion clients, irrespective of the age gate. */
	public static function observation_warning(): string {
		return __( 'Manual deletion may proceed with incomplete or browser-only routing verification. Quarantine age is separate from the verified window. No recognized requests does not prove that a file is unused. The minimum waiting period, usage and ownership checks, saved-backup confirmation and permissions still apply.', 'rapid-media-reclaim' );
	}

	/**
	 * Latest active quarantine record per attachment ID.
	 *
	 * @param array $ids Ids.
	 */
	public static function records_for( array $ids ): array {
		global $wpdb;
		$ids = self::clean_ids( $ids );
		if ( ! $ids ) {
			return array();
		}
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE status = %s AND attachment_id IN (' . implode( ',', $ids ) . ') ORDER BY id ASC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				'quarantined'
			),
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$records = array();
		foreach ( (array) $rows as $row ) {
			$records[ (int) $row['attachment_id'] ] = $row;
		}
		return $records;
	}

	/**
	 * Missing-post records, separated by durable deletion authorization (never inferred).
	 *
	 * @param bool $authorized_only Authorized only.
	 */
	public static function orphan_ids( bool $authorized_only = false ): array {
		global $wpdb;
		$table  = self::table();
		$intent = $authorized_only ? ' AND q.purge_intent=1' : ' AND q.purge_intent=0';
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT q.attachment_id FROM {$table} q LEFT JOIN {$wpdb->posts} p ON p.ID=q.attachment_id WHERE q.status=%s AND p.ID IS NULL{$intent} ORDER BY q.attachment_id LIMIT 500", 'quarantined' ) ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
	}

	/**
	 * Return the authorized quarantine preview URL.
	 *
	 * @param int $id Id.
	 */
	public static function preview_url( int $id ): string {
		return add_query_arg(
			array(
				'action'   => 'safe_media_cleaner_preview',
				'id'       => $id,
				'_wpnonce' => wp_create_nonce( self::PREVIEW_NONCE ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Absolute path of the quarantine folder (without trailing slash).
	 *
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public static function dir(): string {
		$name = get_option( self::DIR_OPTION );
		if ( ! $name ) {
			$name = 'smc-quarantine-' . strtolower( wp_generate_password( 16, false ) );
			update_option( self::DIR_OPTION, $name, false );
		}
		if ( ! is_string( $name ) || ! preg_match( '/^smc-quarantine-[a-z0-9]{16}$/D', $name ) ) {
			throw new \RuntimeException( __( 'Invalid quarantine directory setting. Recovery data retained.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data; REST JSON or the admin render boundary escapes output.
		return untrailingslashit( self::uploads_dir() ) . '/' . $name;
	}

	/**
	 * Create and verify quarantine access guards.
	 */
	public static function ensure_dir(): bool {
		$dir = self::dir();
		if ( ! self::inside( $dir, self::uploads_dir() ) || ! wp_mkdir_p( $dir ) || ! self::inside( $dir, self::uploads_dir() ) ) {
			return false;
		}
		$guards = array(
			'.htaccess'  => "# Safe Media Cleaner quarantine: not publicly accessible.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'index.php'  => '',
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $file => $contents ) {
			$path = $dir . '/' . $file;
			if ( ! self::inside( $path, self::uploads_dir() ) ) {
				return false; }
			if ( ! file_exists( $path ) ) {
				$handle = @fopen( $path, 'x' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive local creation must never overwrite a guard; failure is checked immediately.
				if ( ! $handle ) {
					return false; }
				$written = fwrite( $handle, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write the exclusively created local guard and verify its byte count.
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local guard handle after the checked write.
				if ( strlen( $contents ) !== $written ) {
					return false; }
			}
			// Preserve the exact inert legacy index on upgrades; new indexes are always empty.
			$actual = is_file( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the verified local guard.
			if ( 'index.php' === $file && "<?php\n// Silence is golden.\n" === $actual ) {
				continue;
			}
			if ( ! is_file( $path ) || $actual !== $contents ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verify exact local guard contents; this is not a remote URL.
				return false; }
		}
		return is_dir( $dir ) && wp_is_writable( $dir );
	}

	/**
	 * Stream a small preview image of a quarantined attachment to an authorised user.
	 */
	public static function serve_preview(): void {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		if ( ! current_user_can( Plugin::capability() ) || ! check_admin_referer( self::PREVIEW_NONCE ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this file.', 'rapid-media-reclaim' ), '', array( 'response' => 403 ) );
		}
		$record = self::records_for( array( $id ) )[ $id ] ?? null;
		$path   = $record ? self::preview_file( $record ) : null;
		if ( ! $path ) {
			status_header( 404 );
			exit;
		}

		$type = wp_check_filetype( $path );
		nocache_headers();
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Prevent reentrant media moves anywhere inside WordPress attachment deletion.
	 */
	private static function core_deleting(): bool {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Bounded stack inspection prevents reentrant moves during WordPress attachment deletion.
			if ( 'wp_delete_attachment' === ( $frame['function'] ?? '' ) ) {
				return true; }
		}
		return false;
	}

	/**
	 * Quarantined attachments must be deleted through the locked purge operation.
	 *
	 * @param mixed $delete Delete.
	 * @param mixed $post Post.
	 * @param mixed $force Force.
	 */
	public static function guard_external_delete( $delete, $post, $force ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature follows the pre_delete_attachment filter contract.
		if ( Recovery_Import::is_protected( (int) $post->ID ) ) {
			return false;
		}
		if ( isset( self::$purging[ (int) $post->ID ] ) ) {
			return $delete; }
		// Ordinary deletions of media that is not (and does not share a file with
		// anything) in quarantine never touch the plugin's lock.
		if ( ! self::records_for( array_merge( array( (int) $post->ID ), self::shared_with( (int) $post->ID ) ) ) ) {
			return $delete; }
		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::$operating || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $key ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			return false; }
		if ( self::records_for( array( (int) $post->ID ) ) ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			return false;
		}
		// Keep the lock through core deletion and any translation callbacks.
		// Shutdown is a fallback if a later filter cancels WordPress deletion.
		$release = static function () use ( $key ) {
			global $wpdb;
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
		};
		add_action( 'shutdown', $release, PHP_INT_MAX );
		return $delete;
	}

	/**
	 * IDs allowed through WordPress deletion during a locked purge.
	 *
	 * @var array
	 */
	private static $purging = array();

	// ------------------------------------------------------------------
	// Internals.
	// ------------------------------------------------------------------

	/**
	 * Move one.
	 *
	 * @return int|\WP_Error Bytes moved.
	 * @param int    $id Id.
	 * @param string $batch Batch.
	 */
	private static function move_one( int $id, string $batch ) {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new \WP_Error( 'safe_media_cleaner_not_found', __( 'This media item no longer exists.', 'rapid-media-reclaim' ) );
		}
		if ( get_post_meta( $id, self::META, true ) || self::records_for( array( $id ) ) ) {
			return new \WP_Error( 'safe_media_cleaner_already', __( 'This file is already in quarantine.', 'rapid-media-reclaim' ) );
		}

		$files = self::attachment_files( $id );
		if ( is_wp_error( $files ) ) {
			return $files; }
		if ( ! $files ) {
			return new \WP_Error( 'safe_media_cleaner_no_files', __( 'No files were found for this media item.', 'rapid-media-reclaim' ) );
		}

		$uploads = self::uploads_dir();
		$target  = self::dir() . '/' . $id;
		$moved   = array();
		$bytes   = 0;
		foreach ( $files as $relative ) {
			$path = $uploads . '/' . $relative;
			$hash = hash_file( 'sha256', $path );
			if ( ! $hash ) {
				return new \WP_Error( 'safe_media_cleaner_identity', __( 'Could not verify file identity.', 'rapid-media-reclaim' ) );
			}
			$size    = (int) filesize( $path );
			$moved[] = array(
				'from'   => $relative,
				'to'     => $relative,
				'bytes'  => $size,
				'sha256' => $hash,
			);
			$bytes  += $size;
		}
		// Write-ahead manifest: even an interrupted/partial move remains recoverable.
		if ( ! self::insert_record( $id, $batch, $moved, $bytes ) ) {
			return new \WP_Error( 'safe_media_cleaner_manifest', __( 'Could not save recovery data. No files were moved.', 'rapid-media-reclaim' ) );
		}
		$ledger_record = self::records_for( array( $id ) )[ $id ];
		foreach ( $moved as $file ) {
			if ( ! Operation_Ledger::begin( $ledger_record, $file, 'quarantine' ) ) {
				return Operation_Ledger::error();
			}
		}
		$ledger_complete = false;
		try {
			// Phase 1: link every file into quarantine. The public files are untouched,
			// so any failure (no hard links on this filesystem, file owned by another
			// user, disk full) is undone by removing only the links created here.
			$linked = array();
			foreach ( $moved as $file ) {
				$from = $uploads . '/' . $file['from'];
				$to   = $target . '/' . $file['to'];
				if ( ! wp_mkdir_p( dirname( $to ) ) || ! self::link_file( $from, $to ) ) {
					self::abandon_move( $id, $linked, $target );
					return new \WP_Error( 'safe_media_cleaner_move_failed', __( 'This media item could not be moved (the server did not allow it). Recovery data has been retained if cleanup could not finish. Review this item before retrying.', 'rapid-media-reclaim' ) );
				}
				$linked[] = $file;
			}
			// Phase 2: remove the originals. If one cannot be removed, put back the
			// ones already removed so the live site never loses a file.
			$removed = array();
			foreach ( $moved as $file ) {
				if ( ! self::unlink_file( $uploads . '/' . $file['from'] ) ) {
					foreach ( $removed as $back ) {
						self::link_file( $target . '/' . $back['to'], $uploads . '/' . $back['from'] );
					}
					self::abandon_move( $id, $linked, $target );
					return new \WP_Error( 'safe_media_cleaner_move_failed', __( 'This media item could not be moved (a file could not be removed). Recovery data has been retained if cleanup could not finish. Review this item before retrying.', 'rapid-media-reclaim' ) );
				}
				$removed[] = $file;
			}

			$ledger_complete = true;
		} finally {
			$ledger_saved = true;
			foreach ( $moved as $file ) {
				$ledger_saved = Operation_Ledger::finish( $ledger_record, $file, 'quarantine', $ledger_complete ? 'verified' : 'failed' ) && $ledger_saved;
			}
		}
		if ( ! $ledger_saved ) {
			return Operation_Ledger::error();
		}
		do_action( 'safe_media_cleaner_quarantined', $id, $moved );
		return $bytes;
	}

	/**
	 * Persist a quarantine recovery record before file operations.
	 *
	 * @param int    $id Id.
	 * @param string $batch Batch.
	 * @param array  $files Files.
	 * @param int    $bytes Bytes.
	 * @param int    $owner_id Owner id.
	 */
	private static function insert_record( int $id, string $batch, array $files, int $bytes, int $owner_id = 0 ): bool {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'attachment_id' => $id,
				'owner_id'      => $owner_id,
				'status'        => 'quarantined',
				'files'         => wp_json_encode( $files ),
				'bytes'         => $bytes,
				'user_id'       => get_current_user_id(),
				'batch'         => $batch,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery
		$record_id = (int) $wpdb->insert_id;
		if ( ! $inserted || ! $record_id ) {
			return false; }
		update_post_meta( $id, self::META, $record_id );
		clean_post_cache( $id );
		$record = self::records_for( array( $id ) )[ $id ] ?? null;
		return $record && (int) $record['id'] === $record_id && wp_json_encode( $files ) === $record['files'] && (int) get_post_meta( $id, self::META, true ) === $record_id;
	}

	/**
	 * Other attachments that point at the same file (WPML and Polylang create one
	 * attachment per language that share a single file).
	 *
	 * @param int $id Id.
	 */
	public static function shared_with( int $id ): array {
		global $wpdb;
		$attached = get_post_meta( $id, '_wp_attached_file', true );
		if ( ! $attached ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_wp_attached_file' AND pm.meta_value = %s AND pm.post_id <> %d AND p.post_type = 'attachment'",
				$attached,
				$id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Active shared recovery records, including durable owners after metadata deletion.
	 *
	 * @param int $id Id.
	 */
	private static function group_records( int $id ): array {
		global $wpdb;
		$record = self::records_for( array( $id ) )[ $id ] ?? null;
		$owner  = (int) ( $record['owner_id'] ?? 0 );
		$root   = $owner ? $owner : $id;
		$table  = self::table();
		$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT attachment_id FROM {$table} WHERE status=%s AND (owner_id=%d OR attachment_id=%d)", 'quarantined', $root, $root ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		return self::records_for( array_unique( array_merge( array_map( 'intval', $ids ), self::shared_with( $id ) ) ) );
	}

	/**
	 * Restore one.
	 *
	 * @return int|\WP_Error Bytes restored.
	 * @param int $id Id.
	 */
	private static function restore_one( int $id ) {
		$record = self::records_for( array( $id ) )[ $id ] ?? null;
		if ( ! $record ) {
			return new \WP_Error( 'safe_media_cleaner_not_quarantined', __( 'This file is not in quarantine.', 'rapid-media-reclaim' ) );
		}

		$uploads = self::uploads_dir();
		$source  = self::dir() . '/' . $id;
		$files   = self::manifest( $record );
		if ( is_wp_error( $files ) ) {
			return $files; }

		if ( ! $files ) {
			// A sibling that shares this file holds the moved files: restore through it.
			foreach ( self::group_records( $id ) as $sibling ) {
				if ( json_decode( $sibling['files'], true ) ) {
					$restored = self::restore_one( (int) $sibling['attachment_id'] );
					return is_wp_error( $restored ) ? $restored : 0;
				}
			}
			return new \WP_Error( 'safe_media_cleaner_owner_missing', __( 'Shared recovery owner is missing. Recovery data was retained.', 'rapid-media-reclaim' ) );
		}

		// Upgrade the COMPLETE legacy manifest durably before publishing a single file.
		$upgraded = $files;
		foreach ( $upgraded as &$file ) {
			if ( ! empty( $file['sha256'] ) ) {
				continue; }
			$from = $source . '/' . $file['to'];
			$to   = $uploads . '/' . $file['from'];
			if ( ! self::inside( $from, $uploads ) || ! self::inside( $to, $uploads ) || ! is_file( $from ) || file_exists( $to ) ) {
				return new \WP_Error( 'safe_media_cleaner_legacy_identity', __( 'Legacy recovery identity is missing or ambiguous. No files were moved; recovery data was retained.', 'rapid-media-reclaim' ) );
			}
			$hash = hash_file( 'sha256', $from );
			if ( ! $hash || (int) filesize( $from ) !== (int) $file['bytes'] ) {
				return new \WP_Error( 'safe_media_cleaner_legacy_identity', __( 'Legacy recovery payload could not be verified.', 'rapid-media-reclaim' ) ); }
			$file['sha256'] = $hash;
		}
		unset( $file );
		if ( $upgraded !== $files ) {
			global $wpdb;
			$json = wp_json_encode( $upgraded );
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			$saved = $wpdb->update(
				self::table(),
				array( 'files' => $json ),
				array(
					'id'     => $record['id'],
					'status' => 'quarantined',
					'files'  => $record['files'],
				)
			);
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery
			$verified = self::records_for( array( $id ) )[ $id ] ?? null;
			if ( 1 !== $saved || ! $verified || $verified['files'] !== $json ) {
				return new \WP_Error( 'safe_media_cleaner_manifest', __( 'Could not save verified legacy recovery identities. No files were moved.', 'rapid-media-reclaim' ) ); }
			$files = $upgraded;
		}

		$ledger_saved = Operation_Ledger::mark( $record, true );
		$missing      = array();
		foreach ( $files as $file ) {
			$ledger_ready    = Operation_Ledger::begin( $record, $file, 'restore' );
			$ledger_source   = 'present' === Operation_Ledger::storage_state( $record, $file );
			$ledger_complete = false;
			try {

				$from = $source . '/' . $file['to'];
				$to   = $uploads . '/' . $file['from'];
				if ( ! self::inside( $from, self::uploads_dir() ) || ! self::inside( $to, $uploads ) ) {
					return new \WP_Error( 'safe_media_cleaner_path', __( 'Unsafe recovery path. Recovery data was retained.', 'rapid-media-reclaim' ) );
				}
				// A write-ahead identity makes interrupted moves/restores idempotent.
				if ( is_file( $to ) && (int) filesize( $to ) === (int) $file['bytes'] && ! empty( $file['sha256'] ) && hash_equals( $file['sha256'], (string) hash_file( 'sha256', $to ) ) ) {
					if ( is_file( $from ) && ( ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', $from ) ) || ! self::unlink_file( $from ) ) ) {
						return new \WP_Error( 'safe_media_cleaner_cleanup', __( 'Recovery cleanup incomplete. Retry restore.', 'rapid-media-reclaim' ) );
					}
					$ledger_complete = true;
					continue;
				}
				if ( file_exists( $to ) || ! is_file( $from ) || ( ! empty( $file['sha256'] ) && ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', $from ) ) ) ) {
					return new \WP_Error( 'safe_media_cleaner_conflict', __( 'A recovery file is missing, changed, or its destination is occupied. Recovery data was retained.', 'rapid-media-reclaim' ) );
				}
				if ( ! wp_mkdir_p( dirname( $to ) ) || ! self::move_file( $from, $to ) ) {
					return new \WP_Error( 'safe_media_cleaner_restore_failed', __( 'Restore incomplete. Recovery data was retained; retry restore.', 'rapid-media-reclaim' ) );
				}
				$ledger_complete = true;
			} finally {
				$ledger_saved = $ledger_ready && Operation_Ledger::finish( $record, $file, 'restore', $ledger_complete ? ( $ledger_source ? 'verified' : 'unknown' ) : 'failed' ) && $ledger_saved;
			}
		}
		if ( ! $ledger_saved ) {
			return Operation_Ledger::error();
		}

		// Finish sibling states first; retain the owner's manifest if a DB write fails.
		foreach ( self::group_records( $id ) as $sibling ) {
			$sibling_files = self::manifest( $sibling );
			if ( is_wp_error( $sibling_files ) ) {
				return $sibling_files; }
			if ( ! $sibling_files ) {
				delete_post_meta( (int) $sibling['attachment_id'], self::META );
				if ( get_post_meta( (int) $sibling['attachment_id'], self::META, true ) ) {
					return new \WP_Error( 'safe_media_cleaner_meta', __( 'Could not clear shared recovery metadata. Retry restore.', 'rapid-media-reclaim' ) ); }
				if ( ! self::update_record( (int) $sibling['id'], 'restored' ) ) {
					return new \WP_Error( 'safe_media_cleaner_record', __( 'Could not save shared recovery state. Retry restore.', 'rapid-media-reclaim' ) ); }
				delete_post_meta( (int) $sibling['attachment_id'], self::META );
				clean_post_cache( (int) $sibling['attachment_id'] );
				do_action( 'safe_media_cleaner_restored', (int) $sibling['attachment_id'], array() );
			}
		}
		delete_post_meta( $id, self::META );
		if ( get_post_meta( $id, self::META, true ) ) {
			return new \WP_Error( 'safe_media_cleaner_meta', __( 'Could not clear recovery metadata. Retry restore.', 'rapid-media-reclaim' ) ); }
		if ( ! Operation_Ledger::mark( $record, false ) ) {
			return Operation_Ledger::error();
		}
		if ( ! self::update_record( (int) $record['id'], 'restored' ) ) {
			return new \WP_Error( 'safe_media_cleaner_record', __( 'Files restored but recovery state could not be saved. Retry restore.', 'rapid-media-reclaim' ) ); }
		delete_post_meta( $id, self::META );
		self::remove_empty_dirs( $source );
		clean_post_cache( $id );

		do_action( 'safe_media_cleaner_restored', $id, $missing );
		return (int) $record['bytes'];
	}

	/**
	 * Purge one.
	 *
	 * @return true|\WP_Error
	 * @param array $record Record.
	 * @param bool  $retry_only Retry only.
	 */
	private static function purge_one( array $record, bool $retry_only = false ) {
		$id    = (int) $record['attachment_id'];
		$files = self::manifest( $record );
		if ( is_wp_error( $files ) ) {
			return $files; }
		if ( ! $files ) {
			global $wpdb;
			$table       = self::table();
			$owner       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE attachment_id=%d AND batch=%s ORDER BY id DESC LIMIT 1", (int) ( $record['owner_id'] ?? 0 ), $record['batch'] ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			$owner_files = $owner ? self::manifest( $owner ) : null;
			if ( ! $owner || ! in_array( $owner['status'], array( 'quarantined', 'purged' ), true ) || is_wp_error( $owner_files ) || ! $owner_files ) {
				return new \WP_Error( 'safe_media_cleaner_owner_missing', __( 'Shared recovery owner is missing. Restore the group before deleting.', 'rapid-media-reclaim' ) );
			}
		}
		// Incomplete moves/restores must be recovered, never purged.
		foreach ( $files as $file ) {
			if ( get_post( $id ) && ! is_file( self::dir() . '/' . $id . '/' . $file['to'] ) ) {
				return new \WP_Error( 'safe_media_cleaner_incomplete', __( 'Quarantine is incomplete. Restore before deleting.', 'rapid-media-reclaim' ) );
			}
		}
		foreach ( $files as $file ) {
			$path = self::dir() . '/' . $id . '/' . $file['to'];
			if ( ! self::inside( $path, self::uploads_dir() ) || ( is_file( $path ) && ! empty( $file['sha256'] ) && ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', $path ) ) ) ) {
				return new \WP_Error( 'safe_media_cleaner_identity', __( 'Quarantine payload changed. Recovery data retained.', 'rapid-media-reclaim' ) );
			}
		}
		// Translation hooks can delete sibling posts during the first core deletion.
		// Verify and authorize the complete requested group before deleting ANY post.
		$group_records = self::group_records( $id );
		foreach ( $group_records as $member => $member_record ) {
			if ( ( $retry_only || ! get_post( $member ) ) && empty( $member_record['purge_intent'] ) ) {
				return new \WP_Error( 'safe_media_cleaner_purge_intent', __( 'A shared recovery record has no verified deletion intent. Restore or review the group first.', 'rapid-media-reclaim' ) );
			}
		}
		foreach ( $group_records as $member => $member_record ) {
			if ( ! empty( $member_record['purge_intent'] ) ) {
				continue; }
			global $wpdb;
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
			$saved = $wpdb->update(
				self::table(),
				array( 'purge_intent' => 1 ),
				array(
					'id'           => $member_record['id'],
					'status'       => 'quarantined',
					'purge_intent' => 0,
				)
			);
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$verified = self::records_for( array( $member ) )[ $member ] ?? null;
			if ( 1 !== $saved || ! $verified || 1 !== (int) $verified['purge_intent'] ) {
				return new \WP_Error( 'safe_media_cleaner_purge_intent', __( 'Could not save permanent deletion authorization. Nothing was deleted.', 'rapid-media-reclaim' ) ); }
		}
		foreach ( $files as $file ) {
			if ( ! Operation_Ledger::begin( $record, $file, 'remove' ) ) {
				return Operation_Ledger::error();
			}
		}
		if ( $files && ! Operation_Ledger::mark( $record, true ) ) {
			return Operation_Ledger::error();
		}
		$group     = array_unique( array_merge( array( $id ), array_keys( $group_records ), self::shared_with( $id ) ) );
		$protected = array();
		foreach ( $group as $member ) {
			self::$purging[ $member ] = true;
			foreach ( self::metadata_paths( $member ) as $path ) {
				$protected[ wp_normalize_path( $path ) ] = true; }
		}
		$guard = static function ( $path ) use ( $protected ) {
			return isset( $protected[ wp_normalize_path( $path ) ] ) ? '' : $path;
		};
		add_filter( 'wp_delete_file', $guard, PHP_INT_MAX );
		try {
			if ( get_post( $id ) && ! wp_delete_attachment( $id, true ) ) {
				return new \WP_Error( 'safe_media_cleaner_delete_failed', __( 'WordPress could not delete this media item.', 'rapid-media-reclaim' ) );
			}
		} finally {
			remove_filter( 'wp_delete_file', $guard, PHP_INT_MAX );
			self::$purging = array();
		}
		if ( ! self::delete_quarantined_files( $record ) ) {
			return new \WP_Error( 'safe_media_cleaner_cleanup', __( 'Payload cleanup failed. Recovery record retained for retry.', 'rapid-media-reclaim' ) );
		}
		if ( $files && ! Operation_Ledger::mark( $record, false ) ) {
			return Operation_Ledger::error();
		}
		if ( ! self::update_record( (int) $record['id'], 'purged' ) ) {
			return new \WP_Error( 'safe_media_cleaner_record', __( 'Could not save cleanup state.', 'rapid-media-reclaim' ) );
		}
		delete_post_meta( $id, self::META );
		do_action( 'safe_media_cleaner_purged', $id );
		return true;
	}

	/**
	 * Every exact path WordPress may delete, even if currently absent.
	 *
	 * @param int $id Id.
	 */
	private static function metadata_paths( int $id ): array {
		$paths   = array();
		$meta    = wp_get_attachment_metadata( $id );
		$backups = (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		foreach ( array_unique( array_filter( array( get_attached_file( $id, true ), get_attached_file( $id ) ) ) ) as $attached ) {
			$paths[] = $attached;
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				if ( is_array( $size ) && ! empty( $size['file'] ) ) {
					$paths[] = str_replace( wp_basename( $attached ), $size['file'], $attached ); }
			}
			foreach ( array( 'original_image', 'thumb', 'source_image', 'animated_video', 'animated_video_poster' ) as $key ) {
				if ( ! empty( $meta[ $key ] ) && is_string( $meta[ $key ] ) ) {
					$paths[] = str_replace( wp_basename( $attached ), $meta[ $key ], $attached ); }
			}
		}
		foreach ( $backups as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) && ! empty( $meta['file'] ) ) {
				$paths[] = path_join( self::uploads_dir(), path_join( dirname( $meta['file'] ), $size['file'] ) ); }
		}
		return $paths;
	}

	/**
	 * Validate recovery manifests before any filesystem mutation.
	 *
	 * @param array $record Record.
	 */
	private static function manifest( array $record ) {
		$files = json_decode( $record['files'], true );
		if ( ! is_array( $files ) || array_values( $files ) !== $files ) {
			return new \WP_Error( 'safe_media_cleaner_manifest', __( 'Recovery manifest is corrupt. Data was retained.', 'rapid-media-reclaim' ) );
		}
		foreach ( $files as $file ) {
			if ( ! is_array( $file ) || ! isset( $file['from'], $file['to'], $file['bytes'] ) || ! is_string( $file['from'] ) || ! is_string( $file['to'] ) || ! self::relative_path( $file['from'] ) || ! self::relative_path( $file['to'] ) || ( isset( $file['sha256'] ) && ! preg_match( '/^[a-f0-9]{64}$/D', $file['sha256'] ) ) ) {
				return new \WP_Error( 'safe_media_cleaner_manifest', __( 'Recovery manifest is unsafe. Data was retained.', 'rapid-media-reclaim' ) );
			}
		}
		return $files;
	}

	/**
	 * Validate an uploads-relative manifest path.
	 *
	 * @param string $path Path.
	 */
	private static function relative_path( string $path ): bool {
		return '' !== $path && ! preg_match( '~(?:^/|[\\\\\x00-\x1f]|(?:^|/)\.\.?(?:/|$))~', $path );
	}

	/**
	 * Delete only the validated files recorded in a quarantine manifest.
	 *
	 * @param array $record Record.
	 */
	private static function delete_quarantined_files( array $record ): bool {
		$files = self::manifest( $record );
		if ( is_wp_error( $files ) ) {
			return false; }
		$source = self::dir() . '/' . (int) $record['attachment_id'];
		foreach ( $files as $file ) {
			if ( ! Operation_Ledger::begin( $record, $file, 'remove' ) ) {
				return false;
			}
			$path     = $source . '/' . $file['to'];
			$present  = 'present' === Operation_Ledger::storage_state( $record, $file );
			$unlinked = false;
			$removed  = self::inside( $path, self::uploads_dir() ) && ( ! file_exists( $path ) || ( $present && self::unlink_file( $path, $unlinked ) ) );
			$saved    = Operation_Ledger::finish( $record, $file, 'remove', $removed ? ( $present && $unlinked ? 'verified' : 'unknown' ) : 'failed' );
			if ( ! $removed || ! $saved ) {
				return false;
			}
		}
		self::remove_empty_dirs( $source );
		return true;
	}

	/**
	 * Relative paths (to uploads) of every file that belongs to an attachment:
	 * original, intermediate sizes, original_image, edit backups, and
	 * WebP/AVIF siblings created by optimisation plugins.
	 *
	 * @param int $id Id.
	 * @return array|\WP_Error Files or a failed ownership check.
	 */
	public static function attachment_files( int $id ) {
		$uploads  = self::uploads_dir();
		$attached = get_post_meta( $id, '_wp_attached_file', true );
		if ( ! $attached ) {
			return array();
		}
		$attached = str_replace( '\\', '/', (string) $attached );
		// Absolute paths (very old installs) must still live inside uploads.
		if ( 0 === strpos( $attached, $uploads . '/' ) ) {
			$attached = substr( $attached, strlen( $uploads ) + 1 );
		}
		$attached = ltrim( $attached, '/' );
		$dir      = dirname( $attached );
		$dir      = '.' === $dir ? '' : $dir . '/';
		$names    = self::owned_names( $id, $attached );

		// Files that belong to any other attachment in this folder are never ours,
		// even when their names look like one of our WebP/AVIF siblings.
		$possible = array();
		foreach ( $names as $name ) {
			$possible[] = $name;
			$stem       = preg_replace( '/\.[^.]+$/', '', $name );
			foreach ( array( 'webp', 'avif' ) as $ext ) {
				$possible[] = $name . '.' . $ext;
				$possible[] = $stem . '.' . $ext; }
		}
		$claimed = self::claimed_names( $dir, array_merge( array( $id ), self::shared_with( $id ) ), $possible );
		if ( is_wp_error( $claimed ) ) {
			return $claimed; }

		$files = array();
		foreach ( $names as $name ) {
			if ( isset( $claimed[ strtolower( $name ) ] ) ) {
				// Also listed by another attachment: moving it would break that one.
				continue;
			}
			$candidates = array( $name );
			$stem       = preg_replace( '/\.[^.]+$/', '', $name );
			foreach ( array( 'webp', 'avif' ) as $ext ) {
				foreach ( array( $name . '.' . $ext, $stem . '.' . $ext ) as $sibling ) {
					if ( $sibling !== $name && ! isset( $claimed[ strtolower( $sibling ) ] ) ) {
						$candidates[] = $sibling;
					}
				}
			}
			foreach ( array_unique( $candidates ) as $candidate ) {
				$relative = $dir . $candidate;
				$path     = $uploads . '/' . $relative;
				if ( self::inside( $path, $uploads ) && is_file( $path ) ) {
					$files[] = $relative;
				}
			}
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Base names of every file an attachment owns according to WordPress: the
	 * main file, intermediate sizes, original_image and related keys, edit
	 * backups, and WebP/AVIF versions recorded in metadata ("sources").
	 *
	 * @param int    $id       Attachment ID.
	 * @param string $attached Relative attached file.
	 */
	private static function owned_names( int $id, string $attached ): array {
		$names = array( wp_basename( $attached ) );
		$meta  = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) ) {
			$entries = array_merge( array( $meta ), array_values( (array) ( $meta['sizes'] ?? array() ) ) );
			foreach ( $entries as $index => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				if ( $index > 0 && ! empty( $entry['file'] ) && is_string( $entry['file'] ) ) {
					$names[] = wp_basename( $entry['file'] );
				}
				foreach ( (array) ( $entry['sources'] ?? array() ) as $source ) {
					if ( is_array( $source ) && ! empty( $source['file'] ) && is_string( $source['file'] ) ) {
						$names[] = wp_basename( $source['file'] );
					}
				}
			}
			foreach ( array( 'original_image', 'thumb', 'source_image', 'animated_video', 'animated_video_poster' ) as $key ) {
				if ( ! empty( $meta[ $key ] ) && is_string( $meta[ $key ] ) ) {
					$names[] = wp_basename( $meta[ $key ] );
				}
			}
		}
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
				$names[] = wp_basename( $size['file'] );
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Lower-cased base names owned by attachments in a folder, excluding some IDs.
	 *
	 * @param string $dir     Relative folder with trailing slash, or ''.
	 * @param array  $exclude Attachment IDs to ignore (the item and its copies).
	 * @param array  $candidates Optional names to retain.
	 * @return array|\WP_Error Ownership failure blocks the move.
	 */
	private static function claimed_names( string $dir, array $exclude, array $candidates = array() ) {
		global $wpdb;
		$like    = '' === $dir ? '%' : $wpdb->esc_like( $dir ) . '%';
		$exclude = array_flip( array_map( 'intval', $exclude ) );
		$wanted  = array_flip( array_map( 'strtolower', $candidates ) );
		$claimed = array();
		$cursor  = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live bounded ownership reads must not use the scan projection or a stale ownership cache.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,post_id,meta_value FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_id>%d AND meta_value LIKE %s ORDER BY meta_id LIMIT 200", $cursor, $like ) );
			if ( $wpdb->last_error ) {
				return new \WP_Error( 'safe_media_cleaner_ownership', __( 'Could not verify file ownership. No files were moved.', 'rapid-media-reclaim' ) ); }
			$paths = array();
			foreach ( (array) $rows as $row ) {
				$cursor = (int) $row->meta_id;
				$other  = (int) $row->post_id;
				$path   = ltrim( str_replace( '\\', '/', (string) $row->meta_value ), '/' );
				$odir   = dirname( $path );
				$odir   = '.' === $odir ? '' : $odir . '/';
				if ( ! isset( $exclude[ $other ] ) && $odir === $dir ) {
					$paths[ $other ] = $path; }
			}
			// Prime one bounded window, preserve metadata filters, and evict only
			// entries introduced here so root-level uploads cannot fill request memory.
			$introduced = array();
			foreach ( array_keys( $paths ) as $other ) {
				$found = false;
				wp_cache_get( $other, 'post_meta', false, $found );
				if ( ! $found ) {
					$introduced[] = $other; }
			}
			try {
				if ( $paths ) {
					update_meta_cache( 'post', array_keys( $paths ) ); }
				if ( $wpdb->last_error ) {
					return new \WP_Error( 'safe_media_cleaner_ownership', __( 'Could not verify file ownership. No files were moved.', 'rapid-media-reclaim' ) ); }
				foreach ( $paths as $other => $path ) {
					foreach ( self::owned_names( $other, $path ) as $name ) {
						$name = strtolower( $name );
						if ( ! $wanted || isset( $wanted[ $name ] ) ) {
							$claimed[ $name ] = true; }
					}
				}
			} finally {
				foreach ( $introduced as $other ) {
					wp_cache_delete( $other, 'post_meta' ); }
			}
			$count = count( (array) $rows );
		} while ( 200 === $count );
		return $claimed;
	}

	/**
	 * True when a relative uploads path is the main file of some attachment.
	 *
	 * @param string $relative Relative.
	 */
	private static function is_attachment_file( string $relative ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		return (bool) $wpdb->get_var(
			$wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $relative )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Find a safe preview file in a quarantine manifest.
	 *
	 * @param array $record Record.
	 */
	private static function preview_file( array $record ): ?string {
		$source = self::dir() . '/' . (int) $record['attachment_id'];
		$best   = null;
		$best_b = PHP_INT_MAX;
		foreach ( (array) json_decode( $record['files'], true ) as $file ) {
			$path = $source . '/' . $file['to'];
			if ( ! self::inside( $path, $source ) || ! is_file( $path ) || ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $path ) ) {
				continue;
			}
			// Prefer the smallest file that is still a reasonable preview.
			$bytes = (int) filesize( $path );
			$score = $bytes < 8 * KB_IN_BYTES ? $bytes + 10 * MB_IN_BYTES : $bytes;
			if ( $score < $best_b ) {
				$best   = $path;
				$best_b = $score;
			}
		}
		return $best;
	}

	/**
	 * Current evidence that a quarantined item is used: strong index evidence,
	 * a featured-image link, or requests seen while it was quarantined.
	 *
	 * @param int   $id     Attachment ID.
	 * @param array $record Quarantine record.
	 */
	private static function in_use_now( int $id, array $record ): bool {
		global $wpdb;
		if ( (int) ( $record['hits'] ?? 0 ) > 0 || Request_Watcher::seen( $id ) > 0 || Index::usage_count( $id ) > 0 ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live check right before a permanent delete.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s AND p.post_type NOT IN ('revision') AND p.post_status <> 'trash' LIMIT 1", (string) $id ) );
	}

	/**
	 * Hard-link a validated file to a new path without overwriting anything.
	 *
	 * @param string $from From.
	 * @param string $to To.
	 */
	private static function link_file( string $from, string $to ): bool {
		if ( ! self::inside( $from, self::uploads_dir() ) || ! self::inside( $to, self::uploads_dir() ) || ! is_file( $from ) || false === apply_filters( 'safe_media_cleaner_move_file_allowed', true, $from, $to ) ) {
			return false; }
		return @link( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic no-overwrite publication; the return value is checked.
	}

	/**
	 * Undo a move that did not complete: remove the quarantine links created so
	 * far and close the write-ahead record so the item is simply not quarantined.
	 *
	 * @param int    $id     Attachment ID.
	 * @param array  $linked Manifest entries linked into quarantine.
	 * @param string $target Quarantine folder of the item.
	 */
	private static function abandon_move( int $id, array $linked, string $target ): void {
		$clean = true;
		foreach ( $linked as $file ) {
			$copy = $target . '/' . $file['to'];
			// Only drop a quarantine link while the public file is still in place.
			if ( ! is_file( self::uploads_dir() . '/' . $file['from'] ) || ! hash_equals( $file['sha256'], (string) hash_file( 'sha256', self::uploads_dir() . '/' . $file['from'] ) ) || ! self::unlink_file( $copy ) ) {
				$clean = false;
			}
		}
		self::remove_empty_dirs( $target );
		if ( ! $clean ) {
			// Copies remain in quarantine: keep the record so a restore resolves them.
			return;
		}
		$record = self::records_for( array( $id ) )[ $id ] ?? null;
		if ( $record ) {
			if ( ! self::update_record( (int) $record['id'], 'restored' ) ) {
				return;
			}
		}
		delete_post_meta( $id, self::META );
		clean_post_cache( $id );
	}

	/**
	 * Move a validated file without overwriting an existing destination.
	 *
	 * @param string $from From.
	 * @param string $to To.
	 */
	private static function move_file( string $from, string $to ): bool {
		if ( ! self::inside( $from, self::uploads_dir() ) || ! self::inside( $to, self::uploads_dir() ) || ! is_file( $from ) || false === apply_filters( 'safe_media_cleaner_move_file_allowed', true, $from, $to ) ) {
			return false; }
		// Same-filesystem hard-link publication is atomic and never replaces a destination.
		// Fail closed if unsupported; quarantine deliberately stays on the uploads volume.
		if ( ! @link( $from, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic no-overwrite publication is required; the return value is checked.
			return false; }
		return self::unlink_file( $from );
	}

	/**
	 * Delete an exact validated manifest path and verify removal.
	 *
	 * @param string $path Path.
	 * @param bool   $unlinked Native syscall success receipt for accounting.
	 */
	private static function unlink_file( string $path, bool &$unlinked = false ): bool {
		$unlinked = false;
		if ( false === apply_filters( 'safe_media_cleaner_unlink_file_allowed', true, $path ) ) {
			return false; }
		if ( ! self::inside( $path, self::uploads_dir() ) ) {
			return false; }
		$unlinked = @unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete the exact validated manifest path without third-party path filters; verify removal below.
		clearstatcache( true, $path );
		return ! file_exists( $path );
	}

	/**
	 * Remove empty directories beneath the quarantine root.
	 *
	 * @param string $dir Dir.
	 */
	private static function remove_empty_dirs( string $dir ): void {
		$root = self::dir();
		if ( ! self::inside( $dir, $root ) || ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * True when $path resolves to a location inside $root (no traversal).
	 *
	 * @param string $path Path.
	 * @param string $root Root.
	 */
	private static function inside( string $path, string $root ): bool {
		$root = rtrim( wp_normalize_path( $root ), '/' );
		$path = wp_normalize_path( $path );
		if ( 0 !== strpos( $path, $root . '/' ) || ! self::relative_path( substr( $path, strlen( $root ) + 1 ) ) || is_link( $root ) ) {
			return false; }
		$cursor        = $path;
		$root_length   = strlen( $root );
		$cursor_length = strlen( $cursor );
		while ( $cursor_length > $root_length ) {
			if ( is_link( $cursor ) ) {
				return false; }
			$cursor        = dirname( $cursor );
			$cursor_length = strlen( $cursor );
		}
		$existing = dirname( $path );
		while ( ! file_exists( $existing ) && dirname( $existing ) !== $existing ) {
			$existing = dirname( $existing ); }
		$resolved = realpath( $existing );
		$base     = realpath( $root );
		return $resolved && $base && ( $resolved === $base || 0 === strpos( $resolved, $base . DIRECTORY_SEPARATOR ) );
	}

	/**
	 * Persist the status of a quarantine record.
	 *
	 * @param int    $record_id Record id.
	 * @param string $status Status.
	 */
	private static function update_record( int $record_id, string $status ): bool {
		global $wpdb;
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		$updated = $wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array(
				'id'     => $record_id,
				'status' => 'quarantined',
			),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return 1 === $updated;
	}

	/**
	 * Return the current uploads base directory.
	 */
	private static function uploads_dir(): string {
		$uploads = wp_get_upload_dir();
		return untrailingslashit( str_replace( '\\', '/', $uploads['basedir'] ) );
	}

	/**
	 * Resolve an internal plugin table name.
	 */
	private static function table(): string {
		return Installer::table( 'quarantine' );
	}

	/**
	 * Normalize attachment IDs.
	 *
	 * @param array $ids Ids.
	 */
	private static function clean_ids( array $ids ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Build a translated operation failure result.
	 *
	 * @param int    $id Id.
	 * @param string $message Message.
	 * @param string $code Code.
	 * @param array  $extra Extra.
	 */
	private static function failure( int $id, string $message, string $code = 'error', array $extra = array() ): array {
		return array_merge(
			array(
				'id'      => $id,
				'code'    => $code,
				'message' => $message,
			),
			$extra
		);
	}
}
