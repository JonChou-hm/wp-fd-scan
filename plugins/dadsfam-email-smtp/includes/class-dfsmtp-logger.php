<?php
/**
 * DFSMTP_Logger — email delivery log.
 *
 * Logging is unlimited and complete. Retention is controlled purely by the
 * user's own "Keep logs for N days" setting, never by any paid state.
 *
 * Direct $wpdb calls are unavoidable here: this plugin owns a custom table
 * ({prefix}dfsmtp_log) that has no WP_Query or options-API equivalent. Results
 * are intentionally uncached because an email log must reflect the current
 * request, and every value is passed through $wpdb->prepare().
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
 *
 * The table name is derived from $wpdb->prefix and a fixed suffix, never from
 * user input, so interpolating it is safe. Every value is still prepared.
 * phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DFSMTP_Logger {

	const TABLE_VERSION = '7';
	const OPT_TABLE_VER = 'dfsmtp_table_version';

	/**
	 * A retry_count this high marks a failure no retry can fix, such as an
	 * email with no valid recipient. get_retryable() never returns such a row,
	 * because the retry limit an admin can choose tops out far below it.
	 */
	const RETRY_NEVER = 255;

	/**
	 * Emails that were held back on purpose, never sent and never failed:
	 * the label they are logged with, and the status they get.
	 */
	const HELD_BACK = array(
		'blocked'      => 'blocked',
		'suppressed'   => 'suppressed',
		'rate-limited' => 'deferred',
		'held'         => 'held', // 2.3.0: DadsFam AI holding a flood.
	);

	private static ?DFSMTP_Logger $instance = null;
	private string $table;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {
		global $wpdb;
		$this->table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );

		// Only touch the schema when the stored version differs. Running
		// SHOW COLUMNS on every page load is wasteful on busy sites.
		if ( get_option( self::OPT_TABLE_VER ) !== self::TABLE_VERSION ) {
			self::create_table();
			$this->maybe_upgrade_columns();
			$this->upgrade_statuses();
			update_option( self::OPT_TABLE_VER, self::TABLE_VERSION );
		}

		add_action( 'dfsmtp_purge_logs', array( $this, 'purge_old_logs' ) );
	}

	public function table_name(): string {
		return $this->table;
	}

	/**
	 * The share of emails that got through, rounded down to one decimal so
	 * it never reads 100 while one failed (543 of 544 is 99.8, not 100).
	 *
	 * @since 2.2.0
	 *
	 * @param int $sent   Sent.
	 * @param int $failed Failed.
	 * @return float
	 */
	public static function rate( int $sent, int $failed ): float {
		$sent = max( 0, $sent );
		if ( $failed <= 0 ) {
			return 100.0;
		}
		return floor( 1000 * $sent / ( $sent + $failed ) ) / 10;
	}

	/**
	 * The same, as people read it: "100%", "99.8%", "50%".
	 *
	 * @since 2.2.0
	 *
	 * @param int $sent   Sent.
	 * @param int $failed Failed.
	 * @return string
	 */
	public static function rate_text( int $sent, int $failed ): string {
		$rate = self::rate( $sent, $failed );
		return number_format_i18n( $rate, floor( $rate ) === $rate ? 0 : 1 ) . '%';
	}

	/**
	 * The log table's columns, read once per request.
	 *
	 * @return string[]
	 */
	public function columns(): array {
		static $cols = null;
		if ( null === $cols ) {
			global $wpdb;
			$got  = $wpdb->get_col( "SHOW COLUMNS FROM {$this->table}", 0 );
			$cols = is_array( $got ) ? $got : array();
		}
		return $cols;
	}

	// ── Schema ───────────────────────────────────────────────────────────────
	public static function create_table(): void {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$cc    = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
			sent_at     DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
			status      VARCHAR(20)      NOT NULL DEFAULT 'sent',
			subject     VARCHAR(500)     NOT NULL DEFAULT '',
			to_email    VARCHAR(500)     NOT NULL DEFAULT '',
			from_email  VARCHAR(255)     NOT NULL DEFAULT '',
			reply_to    VARCHAR(255)     NOT NULL DEFAULT '',
			provider    VARCHAR(60)      NOT NULL DEFAULT '',
			message_id  VARCHAR(255)     NOT NULL DEFAULT '',
			error_msg   TEXT,
			headers     TEXT,
			body        LONGTEXT,
			retry_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
			open_count  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			click_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			source      VARCHAR(80)      NOT NULL DEFAULT '',
			kind        VARCHAR(80)      NOT NULL DEFAULT '',
			duration_ms INT UNSIGNED     NOT NULL DEFAULT 0,
			mailer_host VARCHAR(190)     NOT NULL DEFAULT '',
			diagnosis   VARCHAR(60)      NOT NULL DEFAULT '',
			PRIMARY KEY (id),
			KEY idx_sent_at (sent_at),
			KEY idx_status (status)
		) {$cc};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * dbDelta does not reliably add columns to an existing table, so add any
	 * missing ones explicitly. Safe to run repeatedly.
	 */
	private function maybe_upgrade_columns(): void {
		global $wpdb;
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$this->table}", 0 );
		if ( empty( $cols ) ) {
			return;
		}

		$add = array(
			'reply_to'    => "ADD COLUMN reply_to VARCHAR(255) NOT NULL DEFAULT '' AFTER from_email",
			'retry_count' => 'ADD COLUMN retry_count TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER body',
			'open_count'  => 'ADD COLUMN open_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER retry_count',
			'click_count' => 'ADD COLUMN click_count SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER open_count',
			// 2.2.0, for DadsFam AI. Added at the end, which MySQL 8 and
			// MariaDB 10.3+ do instantly, however big the log is.
			'source'      => "ADD COLUMN source VARCHAR(80) NOT NULL DEFAULT ''",
			'kind'        => "ADD COLUMN kind VARCHAR(80) NOT NULL DEFAULT ''",
			'duration_ms' => 'ADD COLUMN duration_ms INT UNSIGNED NOT NULL DEFAULT 0',
			'mailer_host' => "ADD COLUMN mailer_host VARCHAR(190) NOT NULL DEFAULT ''",
			'diagnosis'   => "ADD COLUMN diagnosis VARCHAR(60) NOT NULL DEFAULT ''",
		);
		foreach ( $add as $col => $clause ) {
			if ( ! in_array( $col, $cols, true ) ) {
				$wpdb->query( "ALTER TABLE {$this->table} {$clause}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}
		}
	}

	/**
	 * Give emails that were held back their own status (2.1.7).
	 *
	 * Blocked, suppressed and rate-limited emails used to be logged as
	 * "failed". PRO's automatic retry then picked them up and sent them:
	 * an email held back by staging mode went out after all, and a deferred
	 * email went out twice. Their own status keeps them out of the retry
	 * queue and out of the failure figures. Safe to run repeatedly.
	 */
	private function upgrade_statuses(): void {
		global $wpdb;
		foreach ( self::HELD_BACK as $provider => $status ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET status = %s WHERE status = 'failed' AND provider = %s", $status, $provider ) );
		}
		// Before 2.3.0 the reason a blocked or suppressed email was held back
		// was written where the email's Message-ID belongs. Move it to where
		// the log shows reasons.
		$wpdb->query( "UPDATE {$this->table} SET error_msg = message_id, message_id = '' WHERE status IN ('blocked','suppressed') AND ( error_msg IS NULL OR error_msg = '' ) AND message_id <> '' AND message_id NOT LIKE '<%'" );
	}

	private function table_exists(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
				DB_NAME,
				$this->table
			)
		);
	}

	// ── Write ────────────────────────────────────────────────────────────────
	public function log(
		bool $success,
		string $subject,
		string $to,
		string $from,
		string $provider,
		string $message_id = '',
		string $error = '',
		string $headers = '',
		string $body = '',
		string $reply_to = '',
		int $retry = 0,
		array $extra = array()
	): int {
		$settings = get_option( 'dfsmtp_settings', array() );
		if ( empty( $settings['log_enabled'] ) ) {
			return 0;
		}

		$status = $success ? 'sent' : 'failed';
		if ( ! $success && isset( self::HELD_BACK[ $provider ] ) ) {
			$status = self::HELD_BACK[ $provider ];
		}

		global $wpdb;
		$row    = array(
			'status'      => $status,
			'subject'     => mb_substr( $subject, 0, 500 ),
			'to_email'    => mb_substr( $to, 0, 500 ),
			'from_email'  => mb_substr( $from, 0, 255 ),
			'reply_to'    => mb_substr( $reply_to, 0, 255 ),
			'provider'    => mb_substr( $provider, 0, 60 ),
			'message_id'  => mb_substr( $message_id, 0, 255 ),
			'error_msg'   => $error,
			'headers'     => $headers,
			'body'        => $body,
			'retry_count' => $retry,
		);
		$format = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' );

		// What the Brain records about each email (2.2.0). Only columns that
		// exist are written, so a table that could not be upgraded still logs.
		$limits = array(
			'source'      => 80,
			'kind'        => 80,
			'mailer_host' => 190,
			'diagnosis'   => 60,
		);
		$cols   = $this->columns();
		foreach ( $extra as $key => $value ) {
			if ( ! in_array( $key, $cols, true ) ) {
				continue;
			}
			if ( 'duration_ms' === $key ) {
				$row[ $key ] = max( 0, min( 4294967295, (int) $value ) );
				$format[]    = '%d';
			} elseif ( isset( $limits[ $key ] ) ) {
				$row[ $key ] = mb_substr( (string) $value, 0, $limits[ $key ] );
				$format[]    = '%s';
			}
		}

		$wpdb->insert( $this->table, $row, $format );

		return (int) $wpdb->insert_id;
	}

	// ── Retention purge (daily cron) ─────────────────────────────────────────
	public function purge_old_logs(): void {
		$s    = get_option( 'dfsmtp_settings', array() );
		$days = (int) ( $s['log_retention_days'] ?? 0 );
		if ( 0 >= $days ) {
			return; // 0 = keep forever.
		}
		global $wpdb;
		// An email held back from a flood lives only here and is waiting for a
		// person: it goes when it is sent or deleted, never with the old log (2.3.0).
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table} WHERE sent_at < DATE_SUB( NOW(), INTERVAL %d DAY ) AND status <> 'held'",
				$days
			)
		);
	}

	// ── Read: list view (never selects the body column) ──────────────────────
	public function get_logs( int $per_page = 25, int $page = 1, string $search = '', string $status = '' ): array {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			self::create_table();
			return array(
				'rows'  => array(),
				'total' => 0,
			);
		}

		$offset = max( 0, ( $page - 1 ) * $per_page );

		$existing  = $wpdb->get_col( "SHOW COLUMNS FROM {$this->table}", 0 );
		$existing  = is_array( $existing ) ? $existing : array();
		$want      = array( 'id', 'sent_at', 'status', 'subject', 'to_email', 'from_email', 'reply_to', 'provider', 'error_msg', 'retry_count', 'open_count', 'click_count', 'source', 'kind', 'duration_ms', 'mailer_host', 'diagnosis' );
		$safe_cols = array_values( array_unique( array_intersect( $want, $existing ) ) );
		$cols      = esc_sql( empty( $safe_cols ) ? 'id, sent_at, status, subject, to_email' : implode( ', ', $safe_cols ) );

		// The column list is built by intersecting against a hard-coded
		// allow-list, so it can never contain user input. Each branch below
		// spells its placeholders out literally so the query is verifiable.
		$table = $this->table;
		$like  = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';

		if ( '' !== $search && '' !== $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ( subject LIKE %s OR to_email LIKE %s ) AND status = %s", $like, $like, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE ( subject LIKE %s OR to_email LIKE %s ) AND status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $like, $like, $status, $per_page, $offset ) );
		} elseif ( '' !== $search ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE subject LIKE %s OR to_email LIKE %s", $like, $like ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE subject LIKE %s OR to_email LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d", $like, $like, $per_page, $offset ) );
		} elseif ( '' !== $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d", $status, $per_page, $offset ) );
		} else {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ) );
		}

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	public function get_log( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ) );
	}

	// ── Analytics ────────────────────────────────────────────────────────────
	public function get_7day_stats(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT DATE(sent_at) AS day,
			        SUM(status='sent')   AS sent,
			        SUM(status='failed') AS failed
			 FROM {$this->table}
			 WHERE sent_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
			 GROUP BY DATE(sent_at)
			 ORDER BY day ASC"
		);

		$map = array();
		foreach ( (array) $rows as $r ) {
			$map[ $r->day ] = $r;
		}

		$out = array();
		for ( $i = 6; $i >= 0; $i-- ) {
			$day   = gmdate( 'Y-m-d', strtotime( "-{$i} days", (int) current_datetime()->getTimestamp() ) );
			$out[] = array(
				'day'    => gmdate( 'D j', strtotime( $day ) ),
				'sent'   => isset( $map[ $day ] ) ? (int) $map[ $day ]->sent : 0,
				'failed' => isset( $map[ $day ] ) ? (int) $map[ $day ]->failed : 0,
			);
		}
		return $out;
	}

	public function get_provider_stats(): array {
		global $wpdb;
		$results = $wpdb->get_results(
			"SELECT provider, COUNT(*) AS total,
			        SUM(status='sent')   AS sent,
			        SUM(status='failed') AS failed
			 FROM {$this->table}
			 GROUP BY provider
			 ORDER BY total DESC"
		);
		return is_array( $results ) ? $results : array();
	}

	public function get_totals(): array {
		global $wpdb;
		$today = current_time( 'Y-m-d' );
		return array(
			'total'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table}" ),
			'sent_today'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table} WHERE status='sent'   AND DATE(sent_at)=%s", $today ) ),
			'failed_today' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table} WHERE status='failed' AND DATE(sent_at)=%s", $today ) ),
			'sent_7day'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE status='sent'   AND sent_at >= DATE_SUB(NOW(),INTERVAL 7 DAY)" ),
			'failed_7day'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE status='failed' AND sent_at >= DATE_SUB(NOW(),INTERVAL 7 DAY)" ),
			'open_total'   => (int) $wpdb->get_var( "SELECT COALESCE(SUM(open_count),0) FROM {$this->table}" ),
			'click_total'  => (int) $wpdb->get_var( "SELECT COALESCE(SUM(click_count),0) FROM {$this->table}" ),
		);
	}

	/**
	 * Lifetime sent / failed counts. Used by the deliverability score in the
	 * operations layer so it does not have to run its own raw queries.
	 *
	 * @return array{sent:int,failed:int}
	 */
	public function get_status_counts(): array {
		global $wpdb;
		return array(
			'sent'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE status='sent'" ),
			'failed' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE status='failed'" ),
		);
	}

	// ── Retry support (used by the optional PRO add-on) ──────────────────────
	public function get_retryable( int $limit = 10, int $max_age_minutes = 0, int $max_retries = 3 ): array {
		global $wpdb;

		if ( $max_age_minutes > 0 ) {
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table}
					 WHERE status='failed' AND retry_count < %d AND body != '' AND to_email != ''
					   AND provider NOT IN ('blocked','suppressed','rate-limited','held')
					   AND sent_at >= DATE_SUB( NOW(), INTERVAL %d MINUTE )
					 ORDER BY id ASC LIMIT %d",
					$max_retries,
					$max_age_minutes,
					$limit
				)
			);
			return is_array( $results ) ? $results : array();
		}

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table}
				 WHERE status='failed' AND retry_count < %d AND body != '' AND to_email != ''
				   AND provider NOT IN ('blocked','suppressed','rate-limited','held')
				 ORDER BY id ASC LIMIT %d",
				$max_retries,
				$limit
			)
		);
		return is_array( $results ) ? $results : array();
	}

	public function increment_retry( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET retry_count = retry_count + 1 WHERE id = %d", $id ) );
	}

	/**
	 * Take a failed email out of the retry queue for good.
	 *
	 * @param int $id Log row id.
	 */
	public function mark_permanent( int $id ): void {
		global $wpdb;
		$wpdb->update(
			$this->table,
			array( 'retry_count' => self::RETRY_NEVER ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Record a failed resend on the original row.
	 *
	 * A resend used to be logged as a brand-new email. Each failed copy was
	 * then retryable in its own right, which is how one undeliverable email
	 * multiplied into dozens of log entries and failure alerts.
	 *
	 * @param int    $id    Log row id that was resent.
	 * @param string $error Error from this attempt.
	 */
	public function record_failed_attempt( int $id, string $error ): void {
		global $wpdb;
		$row    = array(
			'status'    => 'failed',
			'error_msg' => $error,
		);
		$format = array( '%s', '%s' );
		// What went wrong this time, which may not be what went wrong before.
		if ( in_array( 'diagnosis', $this->columns(), true ) && class_exists( 'DFSMTP_Brain_Errors' ) ) {
			$row['diagnosis'] = mb_substr( DFSMTP_Brain_Errors::read( $error )['id'], 0, 60 );
			$format[]         = '%s';
		}
		$wpdb->update( $this->table, $row, array( 'id' => $id ), $format, array( '%d' ) );
	}

	/**
	 * An email held back (staging mode, the suppression list, a flood) that
	 * was sent later: its entry says it was released, so it is never
	 * offered again.
	 *
	 * @since 2.3.0
	 *
	 * @param int $id Log row id.
	 */
	public function mark_released( int $id ): void {
		global $wpdb;
		$subject = (string) $wpdb->get_var( $wpdb->prepare( "SELECT subject FROM {$this->table} WHERE id = %d", $id ) );
		$wpdb->update(
			$this->table,
			array(
				'status'  => 'released',
				// The marker said why it was held back; Released says the rest.
				'subject' => (string) preg_replace( '/^\[(?:BLOCKED|SUPPRESSED|HELD)\] /', '', $subject ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Change an entry's status (an email held back whose send failed is
	 * held back again).
	 *
	 * @since 2.3.0
	 *
	 * @param int    $id     Log row id.
	 * @param string $status Status.
	 */
	public function set_status( int $id, string $status ): void {
		global $wpdb;
		$wpdb->update( $this->table, array( 'status' => sanitize_key( $status ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Change an entry's subject (an email held back loses its marker once
	 * it is sent).
	 *
	 * @since 2.3.0
	 *
	 * @param int    $id      Log row id.
	 * @param string $subject Subject.
	 */
	public function set_subject( int $id, string $subject ): void {
		global $wpdb;
		$wpdb->update( $this->table, array( 'subject' => mb_substr( $subject, 0, 500 ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * A resend that worked: the entry says sent, with the Message-ID it
	 * went out with (2.3.0), so a bounce for it can still be matched.
	 *
	 * @param int    $id         Log row id.
	 * @param string $message_id Message-ID of the send that worked.
	 */
	public function mark_sent( int $id, string $message_id = '' ): void {
		global $wpdb;
		$row    = array(
			'status'    => 'sent',
			'error_msg' => '',
		);
		$format = array( '%s', '%s' );
		if ( in_array( 'diagnosis', $this->columns(), true ) ) {
			$row['diagnosis'] = '';
			$format[]         = '%s';
		}
		if ( '' !== $message_id ) {
			$row['message_id'] = mb_substr( $message_id, 0, 255 );
			$format[]          = '%s';
		}
		$wpdb->update( $this->table, $row, array( 'id' => $id ), $format, array( '%d' ) );
	}

	public function record_open( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET open_count = open_count + 1 WHERE id = %d", $id ) );
	}

	public function record_click( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$this->table} SET click_count = click_count + 1 WHERE id = %d", $id ) );
	}

	// ── Delete ───────────────────────────────────────────────────────────────
	public function delete_log( int $id ): void {
		global $wpdb;
		$wpdb->delete( $this->table, array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Empty the log.
	 *
	 * @param bool $keep_held Keep the emails held back from a flood (they are
	 *                        waiting to be sent or deleted, and live only here).
	 */
	public function clear_all( bool $keep_held = false ): void {
		global $wpdb;
		if ( $keep_held && (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE status = 'held'" ) > 0 ) {
			$wpdb->query( "DELETE FROM {$this->table} WHERE status <> 'held'" );
			return;
		}
		$wpdb->query( "TRUNCATE TABLE {$this->table}" );
	}

	// ── CSV export ───────────────────────────────────────────────────────────
	public static function export_csv(): void {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'dfsmtp_log' );
		$rows  = $wpdb->get_results( "SELECT id, sent_at, status, subject, to_email, from_email, provider, error_msg, open_count, click_count, retry_count FROM {$table} ORDER BY id DESC" );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="dadsfam-email-smtp-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// php://output is a stream, not a file; WP_Filesystem cannot write to it.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out = fopen( 'php://output', 'w' );
		// The $escape argument is passed explicitly: PHP 8.4 deprecates relying
		// on the default, and an empty string gives RFC 4180 output, which
		// spreadsheet software reads correctly.
		fputcsv( $out, array( 'ID', 'Sent At', 'Status', 'Subject', 'To', 'From', 'Provider', 'Error', 'Opens', 'Clicks', 'Retries' ), ',', '"', '' );
		foreach ( (array) $rows as $r ) {
			fputcsv(
				$out,
				array( $r->id, $r->sent_at, $r->status, $r->subject, $r->to_email, $r->from_email, $r->provider, $r->error_msg, $r->open_count, $r->click_count, $r->retry_count ),
				',',
				'"',
				''
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
		exit;
	}
}
