<?php
/**
 * Database schema and migrations.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles custom tables and schema upgrades.
 */
class Sobiforms_DB {

	const DB_VERSION     = '1.0.29';
	const TABLE          = 'sobiforms_submissions';
	const FORMS_TABLE    = 'sobiforms_forms';
	const TIMELINE_TABLE = 'sobiforms_submission_timeline';
	const TAGS_TABLE     = 'sobiforms_submission_tags';
	const TAG_ASSIGNMENTS_TABLE = 'sobiforms_submission_tag_assignments';
	const STATUSES_TABLE = 'sobiforms_submission_statuses';
	const MAIL_LOGS_TABLE = 'sobiforms_mail_logs';
	const WEBHOOK_LOGS_TABLE = 'sobiforms_webhook_logs';
	const EXPORT_JOBS_TABLE = 'sobiforms_export_jobs';
	const REPLY_TEMPLATES_TABLE = 'sobiforms_reply_templates';
	const PORTAL_VIEWERS_TABLE = 'sobiforms_portal_viewers';
	const PORTAL_TOKENS_TABLE = 'sobiforms_portal_tokens';
	const PORTAL_SESSIONS_TABLE = 'sobiforms_portal_sessions';
	const VERSION_OPTION = 'sobiforms_db_version';
	const SUBMISSIONS_RETENTION_INDEX = 'form_created';
	const ACTIVATION_REDIRECT_TRANSIENT = 'sobiforms_activation_redirect';

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		self::register_capabilities();
		Sobiforms_File_Upload::maybe_harden_upload_directory();
		Sobiforms_Export_Jobs::ensure_exports_directory();
		update_option( self::VERSION_OPTION, self::DB_VERSION );
		set_transient( self::ACTIVATION_REDIRECT_TRANSIENT, '1', 30 * MINUTE_IN_SECONDS );
	}

	/**
	 * Grant plugin capabilities to default roles.
	 */
	public static function register_capabilities() {
		if ( class_exists( 'Sobiforms_Capabilities' ) ) {
			Sobiforms_Capabilities::register_default_caps();
			return;
		}

		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( 'sobiforms_manage_submissions' ) ) {
			$admin->add_cap( 'sobiforms_manage_submissions' );
		}
	}

	/**
	 * Check for schema upgrades on load.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( self::VERSION_OPTION, '0' );
		if ( version_compare( $installed, self::DB_VERSION, '>=' ) ) {
			return;
		}

		self::create_tables();
		self::register_capabilities();

		if ( version_compare( $installed, '1.0.2', '<' ) ) {
			self::migrate_to_v102();
		}

		if ( version_compare( $installed, '1.0.6', '<' ) ) {
			self::migrate_to_v106();
		}

		if ( version_compare( $installed, '1.0.11', '<' ) ) {
			self::migrate_to_v1011();
		}

		if ( version_compare( $installed, '1.0.12', '<' ) ) {
			self::migrate_to_v1012();
		}

		if ( version_compare( $installed, '1.0.16', '<' ) ) {
			self::migrate_to_v1016();
		}

		if ( version_compare( $installed, '1.0.17', '<' ) ) {
			self::migrate_to_v1017();
		}

		if ( version_compare( $installed, '1.0.18', '<' ) ) {
			self::migrate_to_v1018();
		}

		if ( version_compare( $installed, '1.0.19', '<' ) ) {
			self::migrate_to_v1019();
		}

		if ( version_compare( $installed, '1.0.20', '<' ) ) {
			self::migrate_to_v1020();
		}

		if ( version_compare( $installed, '1.0.21', '<' ) ) {
			self::migrate_to_v1021();
		}

		if ( version_compare( $installed, '1.0.22', '<' ) ) {
			self::migrate_to_v1022();
		}

		if ( version_compare( $installed, '1.0.23', '<' ) ) {
			self::migrate_to_v1023();
		}

		if ( version_compare( $installed, '1.0.24', '<' ) ) {
			self::migrate_to_v1024();
		}

		if ( version_compare( $installed, '1.0.25', '<' ) ) {
			self::migrate_to_v1025();
		}

		if ( version_compare( $installed, '1.0.26', '<' ) ) {
			self::migrate_to_v1026();
		}

		if ( version_compare( $installed, '1.0.27', '<' ) ) {
			self::migrate_to_v1027();
		}

		if ( version_compare( $installed, '1.0.28', '<' ) ) {
			self::migrate_to_v1028();
		}

		if ( version_compare( $installed, '1.0.29', '<' ) ) {
			self::migrate_to_v1029();
		}

		update_option( self::VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Submissions table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Forms table name.
	 *
	 * @return string
	 */
	public static function forms_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::FORMS_TABLE;
	}

	/**
	 * Mail delivery log table name.
	 *
	 * @return string
	 */
	public static function mail_logs_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::MAIL_LOGS_TABLE;
	}

	/**
	 * Webhook delivery log table name.
	 *
	 * @return string
	 */
	public static function webhook_logs_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::WEBHOOK_LOGS_TABLE;
	}

	/**
	 * CSV export jobs table name.
	 *
	 * @return string
	 */
	public static function export_jobs_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::EXPORT_JOBS_TABLE;
	}

	/**
	 * Submission timeline table name.
	 *
	 * @return string
	 */
	public static function timeline_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TIMELINE_TABLE;
	}

	/**
	 * Submission tags registry table name.
	 *
	 * @return string
	 */
	public static function tags_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TAGS_TABLE;
	}

	/**
	 * Submission tag assignments table name.
	 *
	 * @return string
	 */
	public static function tag_assignments_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TAG_ASSIGNMENTS_TABLE;
	}

	/**
	 * Submission status catalog table name.
	 *
	 * @return string
	 */
	public static function statuses_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::STATUSES_TABLE;
	}

	/**
	 * Reply templates table name.
	 *
	 * @return string
	 */
	public static function reply_templates_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::REPLY_TEMPLATES_TABLE;
	}

	/**
	 * Portal viewers table name.
	 *
	 * @return string
	 */
	public static function portal_viewers_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::PORTAL_VIEWERS_TABLE;
	}

	/**
	 * Portal tokens table name.
	 *
	 * @return string
	 */
	public static function portal_tokens_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::PORTAL_TOKENS_TABLE;
	}

	/**
	 * Portal sessions table name.
	 *
	 * @return string
	 */
	public static function portal_sessions_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::PORTAL_SESSIONS_TABLE;
	}

	/**
	 * Create or update all tables via dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();

		$forms = self::forms_table_name();
		$sql1  = "CREATE TABLE {$forms} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			slug varchar(255) NOT NULL DEFAULT '',
			recipient_email varchar(255) NOT NULL DEFAULT '',
			success_message varchar(500) NOT NULL DEFAULT '',
			error_message varchar(500) NOT NULL DEFAULT '',
			success_action varchar(20) NOT NULL DEFAULT 'message',
			redirect_page_id bigint(20) unsigned NOT NULL DEFAULT 0,
			fields longtext NOT NULL,
			submit_button_text varchar(100) NOT NULL DEFAULT '',
			save_submissions tinyint(1) NOT NULL DEFAULT 0,
			retention_days int unsigned NOT NULL DEFAULT 90,
			paused tinyint(1) NOT NULL DEFAULT 0,
			close_enabled tinyint(1) NOT NULL DEFAULT 0,
			close_at datetime DEFAULT NULL,
			close_limit_enabled tinyint(1) NOT NULL DEFAULT 0,
			close_limit int unsigned DEFAULT NULL,
			submission_count int unsigned NOT NULL DEFAULT 0,
			unavailable_message varchar(500) NOT NULL DEFAULT '',
			require_login tinyint(1) NOT NULL DEFAULT 0,
			login_required_message varchar(500) NOT NULL DEFAULT '',
			send_confirmation_email tinyint(1) NOT NULL DEFAULT 0,
			confirmation_email_field_id varchar(64) NOT NULL DEFAULT '',
			webhook_enabled tinyint(1) NOT NULL DEFAULT 0,
			webhook_url varchar(2048) NOT NULL DEFAULT '',
			submission_actions longtext NOT NULL,
			automations longtext NOT NULL,
			inbox_status_config longtext NOT NULL,
			is_default tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY is_default (is_default)
		) {$charset};";

		$subs = self::table_name();
		$sql2 = "CREATE TABLE {$subs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(255) NOT NULL DEFAULT '',
			email varchar(255) NOT NULL DEFAULT '',
			message text NOT NULL,
			data longtext NOT NULL,
			mail_status varchar(20) NOT NULL DEFAULT 'sent',
			is_read tinyint(1) NOT NULL DEFAULT 0,
			is_starred tinyint(1) NOT NULL DEFAULT 0,
			admin_note text NOT NULL,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			spam_status varchar(10) NOT NULL DEFAULT 'ham',
			source_title varchar(255) NOT NULL DEFAULT '',
			source_path varchar(2048) NOT NULL DEFAULT '',
			source_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			webhook_dispatched_at datetime DEFAULT NULL,
			automation_dispatches longtext DEFAULT NULL,
			trashed_at datetime DEFAULT NULL,
			status_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY mail_status (mail_status),
			KEY is_read (is_read),
			KEY is_starred (is_starred),
			KEY spam_status (spam_status),
			KEY created_at (created_at),
			KEY trashed_at (trashed_at),
			KEY inbox_list (spam_status, created_at),
			KEY inbox_form (form_id, spam_status, created_at),
			KEY inbox_unread (spam_status, is_read, form_id),
			KEY form_created (form_id, created_at),
			KEY status_id (status_id)
		) {$charset};";

		$mail_logs = self::mail_logs_table_name();
		$sql3      = "CREATE TABLE {$mail_logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			submission_id bigint(20) unsigned DEFAULT NULL,
			mail_type varchar(20) NOT NULL DEFAULT 'notification',
			recipient varchar(500) NOT NULL DEFAULT '',
			subject longtext NOT NULL,
			body longtext NOT NULL,
			headers longtext NOT NULL,
			error_code varchar(32) NOT NULL DEFAULT 'unknown',
			error_message text NOT NULL,
			transport varchar(20) NOT NULL DEFAULT 'wp_mail',
			status varchar(20) NOT NULL DEFAULT 'failed',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			resolved_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};";

		$webhook_logs = self::webhook_logs_table_name();
		$sql4         = "CREATE TABLE {$webhook_logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			submission_id bigint(20) unsigned DEFAULT NULL,
			destination_url varchar(2048) NOT NULL DEFAULT '',
			payload longtext NOT NULL,
			http_status smallint unsigned DEFAULT NULL,
			error_code varchar(32) NOT NULL DEFAULT 'unknown',
			error_message text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'failed',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			resolved_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset};";

		$timeline = self::timeline_table_name();
		$sql5     = "CREATE TABLE {$timeline} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			submission_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event_type varchar(20) NOT NULL DEFAULT '',
			payload longtext NOT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY submission_created (submission_id, created_at),
			KEY event_type (event_type),
			KEY note_search (event_type, submission_id)
		) {$charset};";

		$tags = self::tags_table_name();
		$sql7 = "CREATE TABLE {$tags} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(64) NOT NULL DEFAULT '',
			name varchar(100) NOT NULL DEFAULT '',
			color char(7) NOT NULL DEFAULT '#e63232',
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) {$charset};";

		$tag_assignments = self::tag_assignments_table_name();
		$sql8            = "CREATE TABLE {$tag_assignments} (
			submission_id bigint(20) unsigned NOT NULL,
			tag_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (submission_id, tag_id),
			KEY tag_id (tag_id)
		) {$charset};";

		$statuses = self::statuses_table_name();
		$sql9     = "CREATE TABLE {$statuses} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(64) NOT NULL DEFAULT '',
			name varchar(100) NOT NULL DEFAULT '',
			color char(7) NOT NULL DEFAULT '#e63232',
			sort_order smallint unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY sort_order (sort_order)
		) {$charset};";

		$export_jobs = self::export_jobs_table_name();
		$sql6          = "CREATE TABLE {$export_jobs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			initiator_email varchar(255) NOT NULL DEFAULT '',
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			filters_json longtext NOT NULL,
			columns_json longtext DEFAULT NULL,
			file_format varchar(10) NOT NULL DEFAULT 'csv',
			notify_on_complete tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			file_path varchar(500) NOT NULL DEFAULT '',
			row_count int unsigned NOT NULL DEFAULT 0,
			error text NOT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			finished_at datetime DEFAULT NULL,
			expires_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY expires_at (expires_at),
			KEY user_id (user_id),
			KEY initiator_email (initiator_email),
			KEY form_id (form_id)
		) {$charset};";

		$reply_templates = self::reply_templates_table_name();
		$sql10           = "CREATE TABLE {$reply_templates} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL DEFAULT '',
			subject varchar(500) NOT NULL DEFAULT '',
			body longtext NOT NULL,
			sort_order smallint unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY form_id (form_id),
			KEY sort_order (sort_order)
		) {$charset};";

		$portal_viewers = self::portal_viewers_table_name();
		$sql11          = "CREATE TABLE {$portal_viewers} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(255) NOT NULL DEFAULT '',
			scope varchar(20) NOT NULL DEFAULT 'all',
			form_ids longtext NOT NULL,
			enabled tinyint(1) NOT NULL DEFAULT 1,
			can_export tinyint(1) NOT NULL DEFAULT 1,
			token_version int unsigned NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY email (email)
		) {$charset};";

		$portal_tokens = self::portal_tokens_table_name();
		$sql12         = "CREATE TABLE {$portal_tokens} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL DEFAULT '',
			type varchar(20) NOT NULL DEFAULT 'entry',
			viewer_email varchar(255) NOT NULL DEFAULT '',
			submission_id bigint(20) unsigned DEFAULT NULL,
			code_hash char(64) DEFAULT NULL,
			expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			used_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY token_hash (token_hash),
			KEY expires_at (expires_at),
			KEY viewer_email (viewer_email)
		) {$charset};";

		$portal_sessions = self::portal_sessions_table_name();
		$sql13           = "CREATE TABLE {$portal_sessions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_hash char(64) NOT NULL DEFAULT '',
			viewer_email varchar(255) NOT NULL DEFAULT '',
			token_version int unsigned NOT NULL DEFAULT 1,
			expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			last_seen_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY session_hash (session_hash),
			KEY viewer_email (viewer_email),
			KEY expires_at (expires_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql1 );
		dbDelta( $sql2 );
		dbDelta( $sql3 );
		dbDelta( $sql4 );
		dbDelta( $sql5 );
		dbDelta( $sql6 );
		dbDelta( $sql7 );
		dbDelta( $sql8 );
		dbDelta( $sql9 );
		dbDelta( $sql10 );
		dbDelta( $sql11 );
		dbDelta( $sql12 );
		dbDelta( $sql13 );

		if ( class_exists( 'Sobiforms_Submission_Statuses' ) ) {
			Sobiforms_Submission_Statuses::seed_defaults();
			Sobiforms_Submission_Statuses::backfill_submission_status_ids();
		}
	}

	/**
	 * Tag registry + assignments tables (1.0.19).
	 */
	private static function migrate_to_v1019() {
		// Tables created via create_tables() / dbDelta before this runs.
	}

	/**
	 * Status catalog, submission status_id, per-form pipeline config (1.0.20).
	 */
	private static function migrate_to_v1020() {
		if ( class_exists( 'Sobiforms_Submission_Statuses' ) ) {
			Sobiforms_Submission_Statuses::seed_defaults();
			Sobiforms_Submission_Statuses::backfill_submission_status_ids();
		}
	}

	/**
	 * Dedupe tag/status slugs and ensure UNIQUE KEY slug (1.0.21).
	 */
	private static function migrate_to_v1021() {
		if ( class_exists( 'Sobiforms_Submission_Tags' ) ) {
			Sobiforms_Submission_Tags::dedupe_slugs();
		}
		if ( class_exists( 'Sobiforms_Submission_Statuses' ) ) {
			Sobiforms_Submission_Statuses::dedupe_slugs();
		}

		self::ensure_unique_slug_index( self::tags_table_name() );
		self::ensure_unique_slug_index( self::statuses_table_name() );
	}

	/**
	 * Drop unused is_terminal column from status catalog (1.0.22).
	 */
	private static function migrate_to_v1022() {
		global $wpdb;

		$table = self::statuses_table_name();
		if ( ! self::table_exists( $table ) || ! self::column_exists( $table, 'is_terminal' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration; table name from Sobiforms_DB only.
		$wpdb->query( "ALTER TABLE {$table} DROP COLUMN is_terminal" );
	}

	/**
	 * Reply templates table (1.0.23).
	 */
	private static function migrate_to_v1023() {
		// Table created via create_tables() / dbDelta before this runs.
	}

	/**
	 * Portal tables: viewers, tokens, sessions (1.0.24).
	 */
	private static function migrate_to_v1024() {
		// Tables created via create_tables() / dbDelta before this runs.
	}

	/**
	 * Semantic colors for seeded submission statuses (1.0.25).
	 */
	private static function migrate_to_v1025() {
		if ( class_exists( 'Sobiforms_Submission_Statuses' ) ) {
			Sobiforms_Submission_Statuses::refresh_provisioned_status_colors();
		}
	}

	/**
	 * Trusted source post ID on submissions (1.0.26 / #086).
	 */
	private static function migrate_to_v1026() {
		global $wpdb;

		$table = self::table_name();
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( ! self::column_exists( $table, 'source_post_id' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN source_post_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER source_path" );
		}
	}

	/**
	 * Require-login gate on forms (1.0.27 / #085).
	 */
	private static function migrate_to_v1027() {
		global $wpdb;

		$table = self::forms_table_name();
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( ! self::column_exists( $table, 'require_login' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN require_login tinyint(1) NOT NULL DEFAULT 0 AFTER unavailable_message" );
		}

		if ( ! self::column_exists( $table, 'login_required_message' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN login_required_message varchar(500) NOT NULL DEFAULT '' AFTER require_login" );
		}
	}

	/**
	 * Export job column selection (1.0.28 / #089).
	 */
	private static function migrate_to_v1028() {
		global $wpdb;

		$table = self::export_jobs_table_name();
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( ! self::column_exists( $table, 'columns_json' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN columns_json longtext DEFAULT NULL AFTER filters_json" );
		}
	}

	/**
	 * Portal export ownership + viewer can_export (1.0.29 / #091).
	 */
	private static function migrate_to_v1029() {
		global $wpdb;

		$jobs = self::export_jobs_table_name();
		if ( self::table_exists( $jobs ) && ! self::column_exists( $jobs, 'initiator_email' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$jobs} ADD COLUMN initiator_email varchar(255) NOT NULL DEFAULT '' AFTER user_id" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$jobs} ADD KEY initiator_email (initiator_email)" );
		}

		$viewers = self::portal_viewers_table_name();
		if ( self::table_exists( $viewers ) && ! self::column_exists( $viewers, 'can_export' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$viewers} ADD COLUMN can_export tinyint(1) NOT NULL DEFAULT 1 AFTER enabled" );
		}
	}

	/**
	 * Ensure a UNIQUE KEY on `slug` exists for the given table.
	 *
	 * @param string $table Fully qualified table name.
	 */
	private static function ensure_unique_slug_index( $table ) {
		global $wpdb;

		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( self::index_exists( $table, 'slug' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration; table name from Sobiforms_DB only.
		$wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY slug (slug)" );
	}

	/**
	 * Move global save/retention options to per-form columns (1.0.2).
	 */
	private static function migrate_to_v102() {
		global $wpdb;

		$forms_table      = self::forms_table_name();
		$global_save      = (bool) get_option( 'sobiforms_save_submissions', 0 );
		$global_retention = (int) get_option( 'sobiforms_retention_days', 90 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
		if ( $global_save ) {
			$wpdb->query( "UPDATE {$forms_table} SET save_submissions = 1" );
		}

		if ( $global_retention > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$forms_table} SET retention_days = %d",
					$global_retention
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		delete_option( 'sobiforms_save_submissions' );
		delete_option( 'sobiforms_retention_days' );
	}

	/**
	 * Backfill submission_count for forms that save to the database (1.0.6).
	 */
	private static function migrate_to_v106() {
		global $wpdb;

		$forms_table = self::forms_table_name();
		$subs_table  = self::table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table names from Sobiforms_DB only.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$forms_table} f
				SET submission_count = COALESCE(
					( SELECT COUNT(*) FROM {$subs_table} s WHERE s.form_id = f.id AND s.spam_status != %s ),
					0
				)
				WHERE f.save_submissions = 1",
				'spam'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Backfill submission_actions JSON and remove deprecated webhook globals (1.0.11).
	 */
	private static function migrate_to_v1011() {
		global $wpdb;

		$table = self::forms_table_name();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
		$rows = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A );
		foreach ( $rows as $row ) {
			$fields = json_decode( $row['fields'] ?? '', true );
			$row['fields'] = is_array( $fields ) ? $fields : array();

			$actions = Sobiforms_Submission_Actions::default_actions_from_legacy( $row );
			$json    = Sobiforms_Submission_Actions::encode_storage( $actions );

			$wpdb->update(
				$table,
				array( 'submission_actions' => $json ),
				array( 'id' => (int) $row['id'] ),
				array( '%s' ),
				array( '%d' )
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		delete_option( 'sobiforms_webhooks_globally_enabled' );
	}

	/**
	 * Rename submissions retention index — `purge` is a MySQL/MariaDB reserved word (1.0.12).
	 */
	private static function migrate_to_v1012() {
		global $wpdb;

		$table = self::table_name();
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( self::index_exists( $table, 'purge' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only; backticks required for reserved index name.
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX `purge`" );
		}

		if ( ! self::index_exists( $table, self::SUBMISSIONS_RETENTION_INDEX ) ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query(
				"ALTER TABLE {$table} ADD INDEX " . self::SUBMISSIONS_RETENTION_INDEX . ' (form_id, created_at)'
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
	}

	/**
	 * Soft-trash column for recoverable deletes (1.0.16).
	 */
	private static function migrate_to_v1016() {
		global $wpdb;

		$table = self::table_name();
		if ( ! self::table_exists( $table ) ) {
			return;
		}

		if ( ! self::column_exists( $table, 'trashed_at' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$table} ADD COLUMN trashed_at datetime DEFAULT NULL AFTER webhook_dispatched_at" );
		}

		if ( ! self::index_exists( $table, 'trashed_at' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$table} ADD INDEX trashed_at (trashed_at)" );
		}
	}

	/**
	 * Automations column on forms + per-automation dispatch map on submissions (1.0.17).
	 */
	private static function migrate_to_v1017() {
		global $wpdb;

		$forms_table = self::forms_table_name();
		if ( self::table_exists( $forms_table ) && ! self::column_exists( $forms_table, 'automations' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$forms_table} ADD COLUMN automations longtext NOT NULL AFTER submission_actions" );
		}

		$subs_table = self::table_name();
		if ( self::table_exists( $subs_table ) && ! self::column_exists( $subs_table, 'automation_dispatches' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$wpdb->query( "ALTER TABLE {$subs_table} ADD COLUMN automation_dispatches longtext DEFAULT NULL AFTER webhook_dispatched_at" );
		}

		if ( ! self::table_exists( $forms_table ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time data backfill; table name from Sobiforms_DB only.
		$rows = $wpdb->get_results( "SELECT id, webhook_enabled, webhook_url, submission_actions, automations FROM {$forms_table}", ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$existing = isset( $row['automations'] ) ? trim( (string) $row['automations'] ) : '';
			if ( '' !== $existing && null !== Sobiforms_Automations::decode_storage( $existing ) ) {
				continue;
			}

			$hydrated = array(
				'webhook_enabled'        => (int) ( $row['webhook_enabled'] ?? 0 ),
				'webhook_url'            => (string) ( $row['webhook_url'] ?? '' ),
				'submission_actions_raw' => (string) ( $row['submission_actions'] ?? '' ),
			);

			$automations = Sobiforms_Automations::migrate_from_submission_actions(
				Sobiforms_Submission_Actions::resolve_actions_for_form( $hydrated )
			);

			if ( empty( $automations ) ) {
				$automations = Sobiforms_Automations::migrate_from_legacy_columns( $hydrated );
			}

			if ( empty( $automations ) ) {
				continue;
			}

			$json = Sobiforms_Automations::encode_storage( $automations );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time schema migration per form row.
			$wpdb->update(
				$forms_table,
				array( 'automations' => $json ),
				array( 'id' => (int) $row['id'] ),
				array( '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Timeline table + legacy admin_note backfill (1.0.18).
	 */
	private static function migrate_to_v1018() {
		if ( ! class_exists( 'Sobiforms_Submission_Timeline' ) ) {
			return;
		}

		global $wpdb;

		$timeline_table = self::timeline_table_name();
		$subs_table     = self::table_name();

		if ( ! self::table_exists( $timeline_table ) || ! self::table_exists( $subs_table ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time data backfill; table names from Sobiforms_DB only.
		$rows = $wpdb->get_results(
			"SELECT id, admin_note FROM {$subs_table} WHERE admin_note IS NOT NULL AND admin_note != ''",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			$submission_id = absint( $row['id'] ?? 0 );
			if ( ! $submission_id ) {
				continue;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time migration; table name from Sobiforms_DB only.
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$timeline_table} WHERE submission_id = %d AND event_type = %s LIMIT 1",
					$submission_id,
					Sobiforms_Submission_Timeline::EVENT_NOTE
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			if ( $existing ) {
				continue;
			}

			Sobiforms_Submission_Timeline::insert_migrated_note(
				$submission_id,
				(string) ( $row['admin_note'] ?? '' ),
				0
			);
		}
	}

	/**
	 * Whether a column exists on a custom table.
	 *
	 * @param string $table       Fully qualified table name.
	 * @param string $column_name Column name.
	 * @return bool
	 */
	private static function column_exists( $table, $column_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration helper; table name from Sobiforms_DB only.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SHOW COLUMNS FROM {$table} LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$column_name
			)
		);

		return ! empty( $found );
	}

	/**
	 * Whether a custom table exists in the current database.
	 *
	 * @param string $table Fully qualified table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration helper; table name from Sobiforms_DB only.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$table
			)
		);

		return $found === $table;
	}

	/**
	 * Whether an index exists on a custom table.
	 *
	 * @param string $table      Fully qualified table name.
	 * @param string $index_name Index name.
	 * @return bool
	 */
	private static function index_exists( $table, $index_name ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration helper; table name from Sobiforms_DB only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SHOW INDEX FROM {$table} WHERE Key_name = %s",
				$index_name
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return ! empty( $rows );
	}

	/**
	 * Drop all plugin tables on uninstall.
	 */
	public static function drop_tables() {
		global $wpdb;
		$forms_table   = self::forms_table_name();
		$table         = self::table_name();
		$mail_logs_table = self::mail_logs_table_name();
		$webhook_logs_table = self::webhook_logs_table_name();
		$timeline_table    = self::timeline_table_name();
		$tag_assignments_table = self::tag_assignments_table_name();
		$tags_table            = self::tags_table_name();
		$statuses_table        = self::statuses_table_name();
		$export_jobs_table = self::export_jobs_table_name();
		$reply_templates_table = self::reply_templates_table_name();
		$portal_viewers_table = self::portal_viewers_table_name();
		$portal_tokens_table = self::portal_tokens_table_name();
		$portal_sessions_table = self::portal_sessions_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $portal_sessions_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $portal_tokens_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $portal_viewers_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $reply_templates_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $tag_assignments_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $statuses_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $tags_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $timeline_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $forms_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $mail_logs_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $webhook_logs_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall; table names are internal constants.
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $export_jobs_table );
	}
}
