<?php
/**
 * Explicit, backup-gated duplicate quarantine with a durable recovery intent.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** The request-local exception authorizes only ordinary quarantine moves. */
final class Merge_Retirement {
	/** Approved IDs within the locked, validated move call only.
	 *
	 * @var array
	 */
	private static $moving = array();

	/** Batch identifier published before any retirement move.
	 *
	 * @var string
	 */
	private static $batch = '';

	/**
	 * Return a batch only for this request's approved IDs.
	 *
	 * @param array $ids Quarantine selection.
	 */
	public static function batch( array $ids ): string {
		return self::$moving && ! array_diff( $ids, self::$moving ) ? self::$batch : '';
	}

	/**
	 * Bind restoration to the write-ahead batch, refusing unrelated recovery rows.
	 *
	 * @param array $job Validated reference job.
	 * @return array Owned active recovery IDs.
	 * @throws \RuntimeException An unrelated batch replaced recovery state.
	 */
	public static function recovery_ids( array $job ): array {
		$rows = Quarantine::records_for( $job['plan']['retired'] );
		foreach ( $rows as $row ) {
			if ( empty( $job['retirement']['batch'] ) || $row['batch'] !== $job['retirement']['batch'] ) {
				throw new \RuntimeException( 'retirement_recovery_batch_changed' ); }
		}
		return array_keys( $rows );
	}


	/** Reject recursive media callbacks in this request.
	 *
	 * @var bool
	 */
	private static $operating = false;

	/** Whether a retirement transaction owns this request. */
	public static function busy(): bool {
		return self::$operating; }

	/**
	 * Whether this request can move an otherwise merge-protected duplicate.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function allows( int $id ): bool {
		return in_array( $id, self::$moving, true );
	}

	/**
	 * Execute a checkpoint, backup start or explicit move under the media lock.
	 *
	 * @param string $token Owned merge job.
	 * @param string $action prepare, backup or move.
	 * @param bool   $confirmed Explicit public-page and quarantine approval.
	 * @return array Safe workflow state, without source snapshots.
	 * @throws \RuntimeException Any failed precondition; all journals retained.
	 */
	public static function run( string $token, string $action, bool $confirmed = false ): array {
		global $wpdb;
		$key = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( self::$operating || Quarantine::is_operating() ) {
			throw new \RuntimeException( 'retirement_busy' ); }
		if ( ! in_array( $action, array( 'prepare', 'backup', 'move' ), true ) ) {
			throw new \RuntimeException( 'retirement_action_invalid' ); }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Serialize with scan-sensitive media operations on the current connection.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $key ) ) ) {
			throw new \RuntimeException( 'retirement_busy' ); }
		self::$operating = true;
		try {
			Merge::retirement_job( $token );
			Scan\Incremental::flush_pending();
			$job = Merge::retirement_job( $token );
			Merge_Retirement_Policy::check( $job, 'prepare' !== $action );
			if ( 'prepare' === $action ) {
				$job['retirement'] = array(
					'version'    => 1,
					'status'     => 'awaiting_scan',
					'after'      => time(),
					'generation' => Index::generation(),
				);
				self::save( $job );
				return self::present( $job );
			}
			if ( 'backup' === $action ) {
				if ( ! empty( $job['retirement']['backup'] ) ) {
					return array_merge( self::present( $job ), array( 'export' => Recovery_Export::live_status( $job['retirement']['backup'] ) ) );
				}
				$export                      = Recovery_Export::start( $job['plan']['retired'], true );
				$job['retirement']['backup'] = $export['token'];
				$job['retirement']['status'] = 'backup_started';
				self::save( $job );
				return array_merge( self::present( $job ), array( 'export' => $export ) );
			}
			if ( ! $confirmed || empty( $job['retirement']['backup'] ) ) {
				throw new \RuntimeException( 'retirement_confirmation_and_backup_required' ); }
			$fingerprint                             = Recovery_Export::live_proof( $job['retirement']['backup'], $job['plan']['retired'] );
			$metadata                                = Recovery_Export::live_metadata( $job['retirement']['backup'], $job['plan']['retired'] );
			$job['retirement']['status']             = 'moving';
			$job['retirement']['backup_fingerprint'] = $fingerprint;
			$job['retirement']['batch']              = bin2hex( random_bytes( 6 ) );
			self::save( $job );
			$generation   = Index::generation();
			self::$batch  = $job['retirement']['batch'];
			self::$moving = $job['plan']['retired'];
			try {
				$result = Quarantine::move( self::$moving );
			} finally {
				self::$moving = array();
				self::$batch  = '';
			}
			$job['retirement']['result'] = $result;
			$job['retirement']['status'] = 'review_required';
			try {
				if ( $result['failed'] || count( $result['moved'] ) !== count( $job['plan']['retired'] ) ) {
					throw new \RuntimeException( 'retirement_partial_recovery_required' ); }
				Scan\Incremental::flush_pending();
				$scan_fence         = Merge_Retirement_Policy::scan();
				$current_generation = $scan_fence['generation'];
				if ( Storage::mutation_error() || $generation !== $current_generation || 'done' !== $scan_fence['status'] ) {
					throw new \RuntimeException( 'retirement_index_changed' ); }
				Merge::retirement_job( $token, false );
				foreach ( $metadata as $id => $expected ) {
					wp_cache_delete( $id, 'post_meta' );
					if ( Recovery_Format::meta( (int) $id, Keep::META ) || Recovery_Import::is_protected( (int) $id ) ) {
						throw new \RuntimeException( 'retirement_attachment_unavailable' ); }
					$current = hash( 'sha256', wp_json_encode( Live_Recovery_Snapshot::identity( (int) $id ) ) );
					if ( ! hash_equals( $expected, $current ) ) {
						throw new \RuntimeException( 'retirement_metadata_changed' ); }
					Merge_Retirement_Policy::ownership( (int) $id );
				}
				Merge_Retirement_Policy::guards( $job );
				Merge_Retirement_Policy::unused( $job['plan']['retired'] );
				self::observe( $job );
				$job['retirement']['status'] = 'quarantined';
			} catch ( \Throwable $error ) {
				$job['retirement']['reason'] = 'retirement_recovery_review_required';
				// Restore payloads if evidence/source checks changed during the move.
				$job['retirement']['recovery'] = Quarantine::restore( self::recovery_ids( $job ) );
			}
			self::save( $job );
			return self::present( $job );
		} finally {
			self::$batch     = '';
			self::$operating = false;
			self::$moving    = array();
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release this operation's lock acquisition only.
		}
	}

	/**
	 * Verify moved originals/derivatives are actually recoverable, with no replacements.
	 *
	 * @param array $job Applied source job.
	 * @throws \RuntimeException Incomplete move or conflicting payload.
	 */
	private static function observe( array $job ): void {
		$canonical = $job['plan']['identities'][ $job['plan']['canonical'] ];
		$current   = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $canonical['path'] );
		if ( empty( $current['sha256'] ) || ! hash_equals( $canonical['sha256'], $current['sha256'] ) ) {
			throw new \RuntimeException( 'retirement_canonical_changed' ); }
		foreach ( $job['plan']['retired'] as $id ) {
			$row   = Quarantine::records_for( array( $id ) )[ $id ] ?? null;
			$files = $row ? json_decode( $row['files'], true ) : null;
			if ( ! is_array( $files ) || ! $files || $row['batch'] !== $job['retirement']['batch'] ) {
				throw new \RuntimeException( 'retirement_recovery_missing' ); }
			foreach ( $files as $file ) {
				$actual = Duplicate_Scanner::fingerprint( Quarantine::dir() . '/' . $id, $file['to'], Recovery_Export::MAX_FILE );
				if ( file_exists( wp_get_upload_dir()['basedir'] . '/' . $file['from'] ) || empty( $actual['sha256'] ) || ! hash_equals( $file['sha256'], $actual['sha256'] ) ) {
					throw new \RuntimeException( 'retirement_recovery_incomplete' ); }
			}
		}
	}

	/**
	 * Save intent and acknowledge only after a verified write.
	 *
	 * @param array $job Job state.
	 * @throws \RuntimeException Unpersisted intent or completion.
	 */
	private static function save( array $job ): void {
		update_option( Merge::PREFIX . $job['token'], $job, false );
		if ( get_option( Merge::PREFIX . $job['token'] ) !== $job ) {
			throw new \RuntimeException( 'retirement_state_not_saved' ); }
	}

	/**
	 * Public state never authorizes purge or exposes source snapshots.
	 *
	 * @param array $job Job state.
	 */
	private static function present( array $job ): array {
		return array(
			'token'                      => $job['token'],
			'status'                     => $job['retirement']['status'],
			'retired'                    => $job['plan']['retired'],
			'permanent_deletion_allowed' => false,
		);
	}
}
