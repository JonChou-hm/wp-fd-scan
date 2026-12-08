<?php
/**
 * Private cursor jobs for read-only library and upload discovery.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bounded jobs persist result rows, never the whole library in one option. */
final class Discovery_Jobs {
	const PREFIX = 'safe_media_cleaner_discovery_';

	/** Register expiration independently of public requests. */
	public static function init(): void {
		add_action( 'safe_media_cleaner_discovery_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Remove only expired discovery data, never media files.
	 *
	 * @param string $token Job token.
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
		$lock = substr( 'safe_media_cleaner_discovery_' . hash( 'sha256', $wpdb->prefix . $token ), 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Expiry must serialize with the same live job writer.
			wp_schedule_single_event( time() + 60, 'safe_media_cleaner_discovery_cleanup', array( $token ) );
			return;
		}
		$retry = false;
		try {
			$job = get_option( self::PREFIX . $token );
			if ( ! is_array( $job ) || $job['expires'] > time() ) {
				return;
			}
			$deleted = $wpdb->delete( Installer::table( 'discovery' ), array( 'job' => $token ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Expired private rows only; retain job on write failure.
			if ( false === $deleted ) {
				$retry = true;
				return;
			}
			delete_option( self::PREFIX . $token );
			$retry = false !== get_option( self::PREFIX . $token, false );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live connection lock.
			if ( $retry ) {
				wp_schedule_single_event( time() + 60, 'safe_media_cleaner_discovery_cleanup', array( $token ) );
			}
		}
	}

	/**
	 * Create an authorized discovery job.
	 *
	 * @param string $kind duplicates, uploads or similarity.
	 * @throws \RuntimeException Invalid kind or storage.
	 */
	public static function start( string $kind ): array {
		self::authorize();
		if ( ! in_array( $kind, array( 'duplicates', 'uploads', 'similarity' ), true ) ) {
			throw new \RuntimeException( __( 'Unsupported discovery task.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		self::install();
		$token = bin2hex( random_bytes( 24 ) );
		$job   = array(
			'token'      => $token,
			'kind'       => $kind,
			'owner'      => get_current_user_id(),
			'status'     => 'running',
			'cursor'     => 'similarity' === $kind ? Visual_Discovery::start() : array(),
			'processed'  => 0,
			'skipped'    => 0,
			'created'    => time(),
			'generation' => Index::generation(),
			'root'       => in_array( $kind, array( 'uploads', 'similarity' ), true ) ? Upload_Review::root() : '',
			'expires'    => time() + DAY_IN_SECONDS,
		);
		if ( ! add_option( self::PREFIX . $token, $job, '', false ) ) {
			throw new \RuntimeException( __( 'Could not save discovery task.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		wp_schedule_single_event( $job['expires'], 'safe_media_cleaner_discovery_cleanup', array( $token ) );
		return self::present( $job );
	}

	/** Create private result storage on explicit job start, not public page views. */
	private static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = Installer::table( 'discovery' );
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job varchar(48) NOT NULL,
			row_key varchar(64) NOT NULL,
			fingerprint varchar(64) NOT NULL DEFAULT '',
			path_hash varchar(64) NOT NULL DEFAULT '',
			payload longtext NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY job_row (job,row_key),
			KEY job_fingerprint (job,fingerprint),
			KEY job_id (job,id)
		) {$charset};"
		);
	}

	/**
	 * Process one server-owned cursor. Client cursors never select filesystem paths.
	 *
	 * @param string $token Job token.
	 * @throws \RuntimeException Database or lock error.
	 */
	public static function step( string $token ): array {
		global $wpdb;
		self::authorize();
		$lock = substr( 'safe_media_cleaner_discovery_' . hash( 'sha256', $wpdb->prefix . $token ), 0, 64 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live connection lock.
			throw new \RuntimeException( __( 'This discovery task is busy.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		try {
			$job = self::job( $token );
			if ( 'running' !== $job['status'] ) {
				return self::present( $job );
			}
			if ( in_array( $job['kind'], array( 'uploads', 'similarity' ), true ) && ( empty( $job['root'] ) || ! hash_equals( $job['root'], Upload_Review::root() ) ) ) {
				throw new \RuntimeException( 'inventory_root_changed' ); }
			$result = 'similarity' === $job['kind'] ? Visual_Discovery::step( $token, $job['cursor'] ) : ( 'duplicates' === $job['kind'] ? Duplicate_Scanner::step( $job['cursor'], 5 ) : Upload_Audit::step( wp_get_upload_dir()['basedir'], $job['cursor'], 100 ) );
			if ( 'uploads' === $job['kind'] ) {
				$result['rows'] = Upload_Review::annotate( $result['rows'], (int) ( $job['generation'] ?? 0 ) ); }
			$table = Installer::table( 'discovery' );
			foreach ( $result['rows'] as $row ) {
				$key  = $row['_key'] ?? hash( 'sha256', (string) ( $row['attachment_id'] ?? $row['path'] ?? wp_json_encode( $row ) ) );
				$hash = $row['_fingerprint'] ?? $row['sha256'] ?? '';
				unset( $row['_key'], $row['_fingerprint'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Durable output must be written and checked before advancing a cursor.
				$written = $wpdb->replace(
					$table,
					array(
						'job'         => $token,
						'row_key'     => $key,
						'fingerprint' => $hash,
						'path_hash'   => hash( 'sha256', (string) ( $row['path'] ?? '' ) ),
						'payload'     => wp_json_encode( $row ),
					),
					array( '%s', '%s', '%s', '%s', '%s' )
				); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Durable job output, checked before advancing cursor.
				if ( false === $written ) {
					throw new \RuntimeException( __( 'Could not save discovery results. Retry this step.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
				}
			}
			$job['cursor']     = $result['state'];
			$job['processed'] += (int) ( $result['processed'] ?? count( $result['rows'] ) );
			$job['skipped']   += (int) ( $result['skipped'] ?? 0 );
			$job['status']     = $result['done'] ? 'done' : 'running';
			if ( ! update_option( self::PREFIX . $token, $job, false ) ) {
				throw new \RuntimeException( __( 'Could not advance discovery cursor.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
			}
			return self::present( $job );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live connection lock.
		}
	}

	/**
	 * Page durable results, optionally limiting to genuinely distinct duplicate paths.
	 *
	 * @param string $token Job token.
	 * @param int    $after Last result row ID.
	 * @param array  $filters Ownership category, extension and minimum bytes.
	 * @throws \RuntimeException Invalid state or query.
	 */
	public static function results( string $token, int $after = 0, array $filters = array() ): array {
		global $wpdb;
		self::authorize();
		$job          = self::job( $token );
		$table        = Installer::table( 'discovery' );
		$filter       = 'similarity' === $job['kind'] ? Visual_Results::filters( $filters ) : Upload_Review::filters( $filters );
		$visual_where = 'similarity' === $job['kind'] ? Visual_Results::where( $filter ) : '';
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT id,IF(OCTET_LENGTH(payload)<=65536,payload,NULL) AS payload FROM {$table} WHERE job=%s{$visual_where} AND id>%d ORDER BY id LIMIT 100", $token, max( 0, $after ) ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table; values prepared; live paginated result.
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( __( 'Could not read discovery results.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$out = array();
		foreach ( $rows as $row ) {
			$item = is_string( $row['payload'] ) ? json_decode( $row['payload'], true, 32 ) : null;
			if ( ! is_array( $item ) || ( 'uploads' === $job['kind'] && ( ! is_string( $item['path'] ?? null ) || ! Recovery_Export::relative( $item['path'] ) || ! is_int( $item['bytes'] ?? null ) || 0 > $item['bytes'] || ! is_string( $item['status'] ?? null ) ) ) ) {
				throw new \RuntimeException( 'inventory_result_unreadable' ); }
			if ( 'uploads' === $job['kind'] && ( ! is_array( $item['owners'] ?? array() ) || count( $item['owners'] ?? array() ) > 1000 || array_filter(
				$item['owners'] ?? array(),
				static function ( $id ) {
					return ! is_int( $id ) || 0 >= $id;
				}
			) ) ) {
				throw new \RuntimeException( 'inventory_result_unreadable' ); }
			if ( 'similarity' !== $job['kind'] && ! Upload_Review::matches( $item, $filter ) ) {
				continue; }
			$out[] = array(
				'result_id' => (int) $row['id'],
				'item'      => $item,
			);
		}
		if ( 'similarity' === $job['kind'] ) {
			$out = Visual_Results::page( $out ); }
		$groups = array();
		if ( 'duplicates' === $job['kind'] ) {
			$groups = $wpdb->get_results( $wpdb->prepare( "SELECT fingerprint AS sha256,COUNT(DISTINCT path_hash) AS files,COUNT(*) AS attachments FROM {$table} WHERE job=%s AND fingerprint<>'' GROUP BY fingerprint HAVING COUNT(DISTINCT path_hash)>1 ORDER BY fingerprint LIMIT 100", $token ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table identifier; bounded read-only duplicate grouping.
		}
		return array(
			'job'              => self::present( $job ),
			'rows'             => $out,
			'duplicate_groups' => $groups,
			'groups_capped'    => 100 === count( $groups ),
			'next'             => $rows ? (int) end( $rows )['id'] : $after,
			'has_more'         => 100 === count( $rows ),
			'examined'         => count( $rows ),
			'filters'          => $filter,
			'review_only'      => true,
			'snapshot_current' => ! empty( $job['generation'] ) && Index::generation() === (int) $job['generation'],
			'csv_url'          => 'uploads' === $job['kind'] ? Discovery_Csv::url( $token, $filter ) : '',
		);
	}

	/**
	 * Cancel an owner job under its normal writer lock. Keep its saved results.
	 *
	 * @param string $token Job token.
	 * @return array Safe progress.
	 * @throws \RuntimeException Unauthorized, busy or failed persistence.
	 */
	public static function cancel( string $token ): array {
		self::authorize();
		global $wpdb;
		self::job( $token );
		$lock = substr( 'safe_media_cleaner_discovery_' . hash( 'sha256', $wpdb->prefix . $token ), 0, 64 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Same live writer lock as step and expiry.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			throw new \RuntimeException( 'inventory_job_busy' ); }
		try {
			$job = self::job( $token );
			if ( 'running' === $job['status'] ) {
				$job['status'] = 'cancelled';
				update_option( self::PREFIX . $token, $job, false );
				if ( get_option( self::PREFIX . $token ) !== $job ) {
					throw new \RuntimeException( 'inventory_cancel_not_saved' ); }
			}
			return self::present( $job );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release only this acquisition.
		}
	}

	/**
	 * Find at most twenty recent owned jobs from a bounded option window.
	 *
	 * @return array Jobs and a truthful window cap.
	 * @throws \RuntimeException Failed database read.
	 */
	public static function recent(): array {
		self::authorize();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded private job listing, fixed prefix, not a media lookup.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 101", $wpdb->esc_like( self::PREFIX ) . '%' ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'inventory_jobs_unavailable' ); }
		$jobs = array();
		foreach ( array_slice( $rows, 0, 100 ) as $name ) {
			try {
				$job = self::job( substr( $name, strlen( self::PREFIX ) ) );
			} catch ( \RuntimeException $error ) {
				continue; }
			$jobs[] = self::present( $job );
			if ( count( $jobs ) >= 20 ) {
				break; }
		}
		return array(
			'jobs'    => $jobs,
			'limited' => count( $rows ) > 100 || count( $jobs ) >= 20,
		);
	}


	/**
	 * Resolve exact owned audit row IDs for a fresh, read-only live assessment.
	 *
	 * No caller-supplied path or indexed category grants mutation permission.
	 *
	 * @param string $token Completed uploads audit.
	 * @param int    $id Exact persisted result ID.
	 * @return array Valid saved row.
	 * @throws \RuntimeException Stale, foreign, malformed or missing selection.
	 */
	public static function selected_upload( string $token, int $id ): array {
		self::authorize();
		$job = self::job( $token );
		if ( 0 >= $id || 'uploads' !== $job['kind'] || 'done' !== $job['status'] || empty( $job['root'] ) || ! hash_equals( $job['root'], Upload_Review::root() ) || empty( $job['generation'] ) || Index::generation() !== $job['generation'] ) {
			throw new \RuntimeException( 'file_review_selection_stale' ); }
		global $wpdb;
		$table = Installer::table( 'discovery' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Exact owned job/row lookup; SQL bounds payload before JSON decoding.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT IF(OCTET_LENGTH(payload)<=65536,payload,NULL) FROM {$table} WHERE job=%s AND id=%d", $token, $id ) );
		$row = is_string( $raw ) ? json_decode( $raw, true, 8 ) : null;
		if ( $wpdb->last_error || ! is_array( $row ) || ! File_Recovery_Manifest::path( $row['path'] ?? null ) || ! is_int( $row['bytes'] ?? null ) || ! is_int( $row['modified'] ?? null ) ) {
			throw new \RuntimeException( 'file_review_selection_invalid' ); }
		return array(
			'row'        => $row,
			'root'       => $job['root'],
			'generation' => $job['generation'],
		);
	}

	/**
	 * Retrieve one user-bound state.
	 *
	 * @param string $token Job token.
	 * @throws \RuntimeException Invalid job.
	 */
	private static function job( string $token ): array {
		if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			throw new \RuntimeException( __( 'Invalid discovery task.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		wp_cache_delete( self::PREFIX . $token, 'options' );
		$job = get_option( self::PREFIX . $token );
		if ( ! is_array( $job ) || get_current_user_id() !== $job['owner'] || $job['expires'] < time() ) {
			throw new \RuntimeException( __( 'Discovery task expired or belongs to another user.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		return $job;
	}

	/**
	 * Expose progress without internal cursor paths.
	 *
	 * @param array $job Internal state.
	 */
	private static function present( array $job ): array {
		$out = array_intersect_key( $job, array_flip( array( 'token', 'kind', 'status', 'processed', 'skipped', 'expires', 'created', 'generation' ) ) );
		if ( 'similarity' === $job['kind'] ) {
			$out['visual']                = array_intersect_key( $job['cursor'], array_flip( array( 'phase', 'indexed', 'compared', 'pairs', 'limited_buckets', 'limited_images', 'pair_cap', 'library_cap' ) ) );
			$out['visual']['review_only'] = true;
			$out['visual']['complete']    = 'done' === $job['status'] && 'done' === $out['visual']['phase'] && ! $job['skipped'] && ! $out['visual']['limited_buckets'] && ! $out['visual']['limited_images'] && ! $out['visual']['pair_cap'] && ! $out['visual']['library_cap'];
		}
		return $out;
	}

	/**
	 * Shared administrator authorization.
	 *
	 * @throws \RuntimeException Unauthorized access.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			throw new \RuntimeException( __( 'You cannot run media discovery tasks.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
	}
}
