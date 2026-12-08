<?php
/**
 * CSV export background jobs — queue, cron, download, retention.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; table names from Sobiforms_DB only.

/**
 * CRUD and lifecycle for wp_sobiforms_export_jobs.
 */
class Sobiforms_Export_Jobs {

	const STATUS_PENDING    = 'pending';
	const STATUS_PROCESSING = 'processing';
	const STATUS_READY      = 'ready';
	const STATUS_FAILED     = 'failed';
	const STATUS_EXPIRED    = 'expired';

	const CRON_RUN_HOOK   = 'sobiforms_run_export';
	const CRON_PURGE_HOOK = 'sobiforms_purge_export_jobs';

	const RETENTION_DAYS = 7;
	const EXPORTS_SUBDIR = 'exports';
	const STALE_PROCESSING_SECONDS = 600;

	const FORMAT_CSV  = 'csv';
	const FORMAT_JSON = 'json';

	/**
	 * Register cron handlers and daily purge schedule.
	 */
	public static function init() {
		add_action( self::CRON_RUN_HOOK, array( __CLASS__, 'run_scheduled_export' ), 10, 1 );
		add_action( self::CRON_PURGE_HOOK, array( __CLASS__, 'run_purge_expired' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_download' ) );

		if ( ! wp_next_scheduled( self::CRON_PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_PURGE_HOOK );
		}
	}

	/**
	 * Absolute path to hardened exports directory (creates if missing).
	 *
	 * @return string|false
	 */
	public static function ensure_exports_directory() {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return false;
		}

		$base = trailingslashit( $upload['basedir'] ) . Sobiforms_File_Upload::UPLOAD_SUBDIR . '/' . self::EXPORTS_SUBDIR;
		if ( ! wp_mkdir_p( $base ) ) {
			return false;
		}

		$htaccess = $base . '/.htaccess';
		$rules    = Sobiforms_File_Upload::get_htaccess_rules();
		$current  = file_exists( $htaccess )
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			? (string) file_get_contents( $htaccess )
			: '';

		if ( false === strpos( $current, Sobiforms_File_Upload::HTACCESS_MARKER ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $htaccess, $rules );
		}

		$index = $base . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		return $base;
	}

	/**
	 * Create a new export job and schedule processing.
	 *
	 * @param int                       $user_id            Initiating WP user (0 for portal viewer).
	 * @param int                       $form_id            Form to export.
	 * @param array<string, mixed>      $filter_args        Inbox-style filter query args.
	 * @param bool                      $notify_on_complete Send email when ready/failed.
	 * @param string                    $file_format        Export format: csv or json.
	 * @param string[]|null             $column_keys        null = all columns (legacy); non-empty = selection; empty array rejected.
	 * @param string                    $initiator_email    Portal viewer email when $user_id is 0.
	 * @return int|WP_Error|false Job ID, WP_Error for invalid columns, false for other failures.
	 */
	public static function create( $user_id, $form_id, $filter_args, $notify_on_complete, $file_format = self::FORMAT_CSV, $column_keys = null, $initiator_email = '' ) {
		global $wpdb;

		$user_id         = absint( $user_id );
		$form_id         = absint( $form_id );
		$initiator_email = sanitize_email( (string) $initiator_email );

		if ( ! $form_id ) {
			return false;
		}
		// Admin jobs need a WP user; portal jobs need initiator_email with user_id 0.
		if ( $user_id < 1 && ! is_email( $initiator_email ) ) {
			return false;
		}
		if ( $user_id > 0 ) {
			$initiator_email = '';
		}

		$form = Sobiforms_Form_Repository::get_by_id( $form_id );
		if ( ! $form || ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			return false;
		}

		$columns_json = null;
		if ( null !== $column_keys ) {
			if ( ! is_array( $column_keys ) ) {
				return new WP_Error(
					'sobiforms_export_columns_invalid',
					__( 'Select at least one column to export.', 'sobi-forms' )
				);
			}
			// Empty array must never coerce to “all” — reject explicitly.
			if ( array() === $column_keys ) {
				return new WP_Error(
					'sobiforms_export_columns_empty',
					__( 'Select at least one column to export.', 'sobi-forms' )
				);
			}
			$sanitized = self::sanitize_column_keys( $column_keys );
			if ( empty( $sanitized ) ) {
				return new WP_Error(
					'sobiforms_export_columns_empty',
					__( 'Select at least one column to export.', 'sobi-forms' )
				);
			}
			$encoded = wp_json_encode( $sanitized );
			if ( ! is_string( $encoded ) ) {
				return false;
			}
			$columns_json = $encoded;
		}

		$state = Sobiforms_Admin::get_inbox_filter_state( $filter_args );
		$count = Sobiforms_Submission_Store::count_filtered(
			$form_id,
			$state['search'],
			$state['unread_only'],
			$state['starred_only'],
			$state['spam_only'],
			$state['read_only'],
			$state['not_starred_only'],
			$state['trashed_only'],
			$state['tag_id']
		);

		if ( $count < 1 ) {
			return false;
		}

		$now = current_time( 'mysql', true );

		$inserted = $wpdb->insert(
			Sobiforms_DB::export_jobs_table_name(),
			array(
				'user_id'            => $user_id,
				'initiator_email'    => $initiator_email,
				'form_id'            => $form_id,
				'filters_json'       => wp_json_encode( $filter_args ),
				'columns_json'       => $columns_json,
				'file_format'        => self::sanitize_format( $file_format ),
				'notify_on_complete' => $notify_on_complete ? 1 : 0,
				'status'             => self::STATUS_PENDING,
				'file_path'          => '',
				'row_count'          => 0,
				'error'              => '',
				'created_at'         => $now,
				'finished_at'        => null,
				'expires_at'         => null,
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return false;
		}

		$job_id = (int) $wpdb->insert_id;
		self::schedule_run( $job_id );

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}

		return $job_id;
	}

	/**
	 * Sanitize an ordered list of export column keys.
	 *
	 * @param mixed $keys Raw keys.
	 * @return string[]
	 */
	public static function sanitize_column_keys( $keys ) {
		if ( ! is_array( $keys ) ) {
			return array();
		}

		$out = array();
		foreach ( $keys as $key ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || isset( $out[ $key ] ) ) {
				continue;
			}
			$out[ $key ] = $key;
		}

		return array_values( $out );
	}

	/**
	 * Selected column keys for a job, or null for legacy “all columns”.
	 *
	 * @param array<string, mixed> $job Hydrated job.
	 * @return string[]|null Non-empty list, or null when columns_json is absent/empty.
	 */
	public static function get_column_keys( $job ) {
		$raw = isset( $job['columns_json'] ) ? trim( (string) $job['columns_json'] ) : '';
		if ( '' === $raw || 'null' === strtolower( $raw ) ) {
			return null;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}

		$keys = self::sanitize_column_keys( $decoded );
		// Stored `[]` must not become “all” — return empty so callers can fail closed.
		if ( empty( $keys ) ) {
			return array();
		}

		return $keys;
	}

	/**
	 * Schedule a single export run.
	 *
	 * @param int $job_id Job ID.
	 */
	public static function schedule_run( $job_id ) {
		$job_id = absint( $job_id );
		if ( ! $job_id ) {
			return;
		}

		if ( wp_next_scheduled( self::CRON_RUN_HOOK, array( $job_id ) ) ) {
			return;
		}

		wp_schedule_single_event( time() + 5, self::CRON_RUN_HOOK, array( $job_id ) );
	}

	/**
	 * Cron handler — generate export file for a job.
	 *
	 * @param int $job_id Job ID.
	 */
	public static function run_scheduled_export( $job_id ) {
		$job_id = absint( $job_id );
		$job    = self::get( $job_id );
		if ( ! $job ) {
			return;
		}

		if ( self::STATUS_PROCESSING === $job['status'] ) {
			if ( ! self::is_stale_processing( $job_id ) ) {
				return;
			}
			self::unlink_file( $job['file_path'] ?? '' );
		} elseif ( self::STATUS_PENDING !== $job['status'] ) {
			return;
		}

		self::mark_processing( $job_id );

		$dir = self::ensure_exports_directory();
		if ( ! $dir ) {
			self::mark_failed( $job_id, __( 'Could not create the exports directory.', 'sobi-forms' ) );
			return;
		}

		$format   = self::sanitize_format( $job['file_format'] ?? self::FORMAT_CSV );
		$ext      = self::FORMAT_JSON === $format ? 'json' : 'csv';
		$filename = 'export-' . $job_id . '-' . wp_generate_uuid4() . '.' . $ext;
		$path     = trailingslashit( $dir ) . $filename;

		$result = self::FORMAT_JSON === $format
			? Sobiforms_Export_Json::generate( $job, $path )
			: Sobiforms_Export_Csv::generate( $job, $path );
		if ( is_wp_error( $result ) ) {
			self::mark_failed( $job_id, $result->get_error_message() );
			return;
		}

		self::mark_ready( $job_id, $path, (int) $result['row_count'] );
	}

	/**
	 * @param int $id Job ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}

		$table = Sobiforms_DB::export_jobs_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		);

		return $row ? self::hydrate_row( $row ) : null;
	}

	/**
	 * List recent admin jobs (excludes portal-initiated jobs).
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_recent( $limit = 50 ) {
		global $wpdb;

		$limit = max( 1, min( 100, absint( $limit ) ) );
		$table = Sobiforms_DB::export_jobs_table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id > 0 ORDER BY created_at DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		return array_map( array( __CLASS__, 'hydrate_row' ), $rows );
	}

	/**
	 * Whether a portal viewer owns a job (email match + form ACL).
	 *
	 * @param array<string, mixed>   $job   Hydrated job.
	 * @param Sobiforms_Portal_Actor $actor Portal actor.
	 * @return bool
	 */
	public static function portal_actor_owns_job( $job, $actor ) {
		if ( ! $actor || ! $actor->is_portal_viewer() || ! is_array( $job ) ) {
			return false;
		}
		$email = sanitize_email( (string) $actor->get_email() );
		$job_email = sanitize_email( (string) ( $job['initiator_email'] ?? '' ) );
		if ( ! is_email( $email ) || $email !== $job_email ) {
			return false;
		}
		return $actor->can_access_form( (int) ( $job['form_id'] ?? 0 ) );
	}

	/**
	 * Portal-safe job status payload for the current overlay job.
	 *
	 * @param array<string, mixed> $job Hydrated job.
	 * @return array<string, mixed>
	 */
	public static function serialize_for_portal( $job ) {
		$ready = self::STATUS_READY === $job['status'] && ! self::is_expired( $job );

		return array(
			'id'         => (int) $job['id'],
			'formId'     => (int) $job['form_id'],
			'fileFormat' => (string) ( $job['file_format'] ?? self::FORMAT_CSV ),
			'status'     => (string) $job['status'],
			'rowCount'   => (int) $job['row_count'],
			'error'      => (string) $job['error'],
			'downloadUrl'=> $ready ? self::get_portal_download_url( (int) $job['id'] ) : '',
		);
	}

	/**
	 * Signed download URL for portal (admin-ajax).
	 *
	 * @param int $job_id Job ID.
	 * @return string
	 */
	public static function get_portal_download_url( $job_id ) {
		$job_id = absint( $job_id );
		if ( ! $job_id ) {
			return '';
		}

		return add_query_arg(
			array(
				'action'                    => 'sobiforms_portal_export_download',
				'job_id'                    => $job_id,
				'_wpnonce'                  => wp_create_nonce( 'sobiforms_portal_export_download_' . $job_id ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/**
	 * Stream a job file after caller has authorized (admin or portal).
	 *
	 * @param int $job_id Job ID.
	 */
	public static function stream_authorized_job_file( $job_id ) {
		self::stream_job_file( absint( $job_id ) );
	}

	/**
	 * @param int $id Job ID.
	 */
	public static function mark_processing( $id ) {
		global $wpdb;

		$id = absint( $id );
		$wpdb->update(
			Sobiforms_DB::export_jobs_table_name(),
			array( 'status' => self::STATUS_PROCESSING ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		set_transient( self::processing_transient_key( $id ), time(), DAY_IN_SECONDS );
	}

	/**
	 * @param int    $id        Job ID.
	 * @param string $file_path Absolute path to CSV.
	 * @param int    $row_count Rows written.
	 */
	public static function mark_ready( $id, $file_path, $row_count ) {
		global $wpdb;

		$finished = current_time( 'mysql', true );
		$expires  = gmdate( 'Y-m-d H:i:s', strtotime( $finished ) + ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );

		$wpdb->update(
			Sobiforms_DB::export_jobs_table_name(),
			array(
				'status'      => self::STATUS_READY,
				'file_path'   => $file_path,
				'row_count'   => max( 0, absint( $row_count ) ),
				'error'       => '',
				'finished_at' => $finished,
				'expires_at'  => $expires,
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);

		$job = self::get( $id );
		if ( $job && ! empty( $job['notify_on_complete'] ) ) {
			self::send_completion_email( $job, true );
		}

		delete_transient( self::processing_transient_key( $id ) );
	}

	/**
	 * @param int    $id      Job ID.
	 * @param string $message Error message.
	 */
	public static function mark_failed( $id, $message ) {
		global $wpdb;

		$finished = current_time( 'mysql', true );

		$wpdb->update(
			Sobiforms_DB::export_jobs_table_name(),
			array(
				'status'      => self::STATUS_FAILED,
				'error'       => sanitize_text_field( $message ),
				'finished_at' => $finished,
			),
			array( 'id' => absint( $id ) ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		$job = self::get( $id );
		if ( $job && ! empty( $job['notify_on_complete'] ) ) {
			self::send_completion_email( $job, false );
		}

		delete_transient( self::processing_transient_key( $id ) );
	}

	/**
	 * Delete job row and remove file from disk.
	 *
	 * @param int $id Job ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;

		$job = self::get( $id );
		if ( ! $job ) {
			return false;
		}

		if ( in_array( $job['status'], array( self::STATUS_PENDING, self::STATUS_PROCESSING ), true ) ) {
			return false;
		}

		delete_transient( self::processing_transient_key( $id ) );
		self::unlink_file( $job['file_path'] ?? '' );

		$deleted = $wpdb->delete(
			Sobiforms_DB::export_jobs_table_name(),
			array( 'id' => absint( $id ) ),
			array( '%d' )
		);

		return false !== $deleted;
	}

	/**
	 * Daily cron — remove expired jobs and files.
	 */
	public static function run_purge_expired() {
		global $wpdb;

		$table = Sobiforms_DB::export_jobs_table_name();
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, file_path FROM {$table} WHERE expires_at IS NOT NULL AND expires_at <= %s",
				$now
			),
			ARRAY_A
		);

		foreach ( $rows as $row ) {
			self::unlink_file( $row['file_path'] ?? '' );
			$wpdb->delete(
				$table,
				array( 'id' => (int) $row['id'] ),
				array( '%d' )
			);
		}
	}

	/**
	 * Stream export file on Settings screen (admin.php), same pattern as inbox file downloads.
	 */
	public static function maybe_handle_download() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified via check_admin_referer below.
		if ( ! isset( $_GET['sobiforms_export_download'] ) ) {
			return;
		}

		$page = filter_input( INPUT_GET, 'page' );
		if ( Sobiforms_Apps_Admin::PAGE_SLUG !== $page ) {
			return;
		}

		$job_id = isset( $_GET['job_id'] ) ? absint( wp_unslash( $_GET['job_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $job_id ) {
			wp_die( esc_html__( 'Invalid download request.', 'sobi-forms' ), 400 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to download exports.', 'sobi-forms' ), 403 );
		}

		check_admin_referer( 'sobiforms_export_download_' . $job_id );

		self::stream_job_file( $job_id );
	}

	/**
	 * @param int $job_id Job ID.
	 */
	private static function stream_job_file( $job_id ) {
		$job = self::get( $job_id );
		if ( ! $job || self::STATUS_READY !== $job['status'] ) {
			wp_die( esc_html__( 'Export file is not available.', 'sobi-forms' ), 404 );
		}

		if ( self::is_expired( $job ) ) {
			wp_die( esc_html__( 'This export has expired.', 'sobi-forms' ), 410 );
		}

		$path = (string) ( $job['file_path'] ?? '' );
		if ( ! self::path_is_allowed( $path ) || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Export file not found.', 'sobi-forms' ), 404 );
		}

		$format   = self::sanitize_format( $job['file_format'] ?? self::FORMAT_CSV );
		$filename = 'sobiforms-export-' . $job_id . '.' . $format;
		$mime     = self::FORMAT_JSON === $format
			? 'application/json; charset=utf-8'
			: 'text/csv; charset=utf-8';

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header(
			'Content-Disposition: attachment; filename="' . str_replace( array( '"', "\r", "\n" ), '', $filename ) . '"'
		);
		header( 'Content-Length: ' . (string) filesize( $path ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}

	/**
	 * Settings → Exports deep link (completion emails).
	 *
	 * @return string
	 */
	public static function get_exports_page_url( $tab = 'jobs' ) {
		$tab = sanitize_key( (string) $tab );
		if ( '' === $tab ) {
			$tab = 'jobs';
		}

		return Sobiforms_Apps_Admin::page_url(
			array(
				'app' => 'exports',
				'tab' => $tab,
			)
		);
	}

	/**
	 * Signed download URL on the Settings screen (in-app Download button).
	 *
	 * @param int $job_id Job ID.
	 * @return string
	 */
	public static function get_download_url( $job_id ) {
		$job_id = absint( $job_id );
		if ( ! $job_id ) {
			return self::get_exports_page_url();
		}

		// Raw & (not wp_nonce_url): URL is used in JS/JSON and PHP href via esc_url().
		// wp_nonce_url() applies esc_html() and breaks non-HTML consumers.
		return add_query_arg(
			array(
				'page'                      => Sobiforms_Apps_Admin::PAGE_SLUG,
				'app'                       => 'exports',
				'tab'                       => 'jobs',
				'sobiforms_export_download' => '1',
				'job_id'                    => $job_id,
				'_wpnonce'                  => wp_create_nonce( 'sobiforms_export_download_' . $job_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether a job is past its retention window.
	 *
	 * @param array<string, mixed> $job Hydrated job row.
	 * @return bool
	 */
	public static function is_expired( $job ) {
		$expires = $job['expires_at'] ?? '';
		if ( ! is_string( $expires ) || '' === $expires ) {
			return false;
		}

		return strtotime( $expires ) <= time();
	}

	/**
	 * @param array<string, mixed> $job     Hydrated job.
	 * @param bool                 $success Whether export succeeded.
	 */
	private static function send_completion_email( $job, $success ) {
		$user = get_userdata( (int) ( $job['user_id'] ?? 0 ) );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$form = Sobiforms_Form_Repository::get_by_id( (int) ( $job['form_id'] ?? 0 ) );
		$title = $form ? (string) $form['title'] : '#' . absint( $job['form_id'] ?? 0 );

		if ( $success ) {
			$subject = sprintf(
				/* translators: %s: form title */
				__( '[%s] Export is ready', 'sobi-forms' ),
				$title
			);
			$body = sprintf(
				/* translators: 1: form title, 2: settings exports URL, 3: format label (CSV or JSON), 4: retention days, 5: plugin display name */
				__( 'Your %3$s export for "%1$s" is ready. Open %5$s → Settings → Exports to download (available for %4$d days): %2$s', 'sobi-forms' ),
				$title,
				self::get_exports_page_url(),
				self::format_label( $job['file_format'] ?? self::FORMAT_CSV ),
				self::RETENTION_DAYS,
				Sobiforms_Branding::get_display_name()
			);
		} else {
			$subject = sprintf(
				/* translators: %s: form title */
				__( '[%s] Export failed', 'sobi-forms' ),
				$title
			);
			$body  = sprintf(
				/* translators: 1: form title, 2: settings exports URL, 3: format label (CSV or JSON), 4: plugin display name */
				__( 'Your %3$s export for "%1$s" failed. Open %4$s → Settings → Exports for details: %2$s', 'sobi-forms' ),
				$title,
				self::get_exports_page_url(),
				self::format_label( $job['file_format'] ?? self::FORMAT_CSV ),
				Sobiforms_Branding::get_display_name()
			);
		}

		wp_mail( $user->user_email, $subject, $body );
	}

	/**
	 * Whether a processing job has been idle long enough to retry (cron timeout).
	 *
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	private static function is_stale_processing( $job_id ) {
		$started = get_transient( self::processing_transient_key( $job_id ) );
		if ( false === $started ) {
			return true;
		}

		return ( time() - (int) $started ) >= self::STALE_PROCESSING_SECONDS;
	}

	/**
	 * @param int $job_id Job ID.
	 * @return string
	 */
	private static function processing_transient_key( $job_id ) {
		return 'sobiforms_export_proc_' . absint( $job_id );
	}

	/**
	 * @param string $path Absolute file path.
	 */
	private static function unlink_file( $path ) {
		$path = (string) $path;
		if ( '' === $path || ! self::path_is_allowed( $path ) ) {
			return;
		}

		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Ensure a path stays inside the hardened exports directory.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	public static function path_is_allowed( $path ) {
		$dir = self::ensure_exports_directory();
		if ( ! $dir || '' === $path ) {
			return false;
		}

		$real_dir  = realpath( $dir );
		$real_path = realpath( $path );

		if ( false === $real_dir || false === $real_path ) {
			return false;
		}

		return 0 === strpos( $real_path, trailingslashit( $real_dir ) );
	}

	/**
	 * Decode filters_json from a job row.
	 *
	 * @param array<string, mixed> $job Hydrated job.
	 * @return array<string, mixed>
	 */
	public static function get_filter_args( $job ) {
		$decoded = json_decode( $job['filters_json'] ?? '', true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @param array<string, mixed> $row Raw DB row.
	 * @return array<string, mixed>
	 */
	private static function hydrate_row( $row ) {
		$row['id']                 = (int) $row['id'];
		$row['user_id']            = (int) $row['user_id'];
		$row['initiator_email']    = sanitize_email( (string) ( $row['initiator_email'] ?? '' ) );
		$row['form_id']            = (int) $row['form_id'];
		$row['notify_on_complete'] = (int) ( $row['notify_on_complete'] ?? 0 );
		$row['row_count']          = (int) ( $row['row_count'] ?? 0 );
		$row['filters_json']       = (string) ( $row['filters_json'] ?? '' );
		$row['columns_json']       = array_key_exists( 'columns_json', $row ) && null !== $row['columns_json']
			? (string) $row['columns_json']
			: '';
		$row['file_path']          = (string) ( $row['file_path'] ?? '' );
		$row['error']              = (string) ( $row['error'] ?? '' );
		$row['status']             = sanitize_key( (string) ( $row['status'] ?? '' ) );
		$row['file_format']        = self::sanitize_format( $row['file_format'] ?? self::FORMAT_CSV );
		return $row;
	}

	/**
	 * @param string $format Raw format slug.
	 * @return string csv|json
	 */
	public static function sanitize_format( $format ) {
		$format = sanitize_key( (string) $format );
		return in_array( $format, array( self::FORMAT_CSV, self::FORMAT_JSON ), true )
			? $format
			: self::FORMAT_CSV;
	}

	/**
	 * Human-readable format label.
	 *
	 * @param string $format Format slug.
	 * @return string
	 */
	public static function format_label( $format ) {
		return self::FORMAT_JSON === self::sanitize_format( $format )
			? __( 'JSON', 'sobi-forms' )
			: __( 'CSV', 'sobi-forms' );
	}

	/**
	 * Serialize a job for admin JSON responses.
	 *
	 * @param array<string, mixed> $job Hydrated job.
	 * @return array<string, mixed>
	 */
	public static function serialize_for_admin( $job ) {
		$form       = Sobiforms_Form_Repository::get_by_id( (int) $job['form_id'] );
		$form_title = $form ? (string) $form['title'] : '#' . (int) $job['form_id'];
		$user       = get_userdata( (int) $job['user_id'] );
		$can_delete = ! in_array( $job['status'], array( self::STATUS_PENDING, self::STATUS_PROCESSING ), true );

		return array(
			'id'          => (int) $job['id'],
			'formId'      => (int) $job['form_id'],
			'formTitle'   => $form_title,
			'fileFormat'  => (string) ( $job['file_format'] ?? self::FORMAT_CSV ),
			'formatLabel' => self::format_label( $job['file_format'] ?? self::FORMAT_CSV ),
			'status'      => (string) $job['status'],
			'rowCount'    => (int) $job['row_count'],
			'error'       => (string) $job['error'],
			'createdAt'   => (string) ( $job['created_at'] ?? '' ),
			'finishedAt'  => (string) ( $job['finished_at'] ?? '' ),
			'expiresAt'   => (string) ( $job['expires_at'] ?? '' ),
			'userLabel'   => $user ? (string) $user->display_name : '',
			'downloadUrl' => self::STATUS_READY === $job['status'] && ! self::is_expired( $job )
				? self::get_download_url( (int) $job['id'] )
				: '',
			'canDelete'   => $can_delete,
		);
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
