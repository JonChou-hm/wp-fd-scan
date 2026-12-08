<?php
/**
 * Schema and persistence.
 *
 * Design note: Equalize Digital's most common support complaint is
 * "very long loading because of sql queries". Site-wide aggregate reads are
 * the hot path here, not per-post reads, so every column the dashboard groups
 * or filters on is indexed from day one.
 *
 * @package Auditwright
 */

namespace Auditwright;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and queries the scan tables.
 */
class Database {

	/**
	 * Bump when the schema changes.
	 */
	const SCHEMA_VERSION = 4;

	/**
	 * A finding somebody has judged to be wrong. It leaves the results.
	 */
	const IGNORE_FALSE_POSITIVE = 'false_positive';

	/**
	 * A finding somebody has judged to be real, and decided not to fix yet.
	 *
	 * Deliberately not the same thing as a false positive. It stays out of the
	 * working list but stays in the record as a known barrier, because that is
	 * what an accessibility statement has to declare and because quietly
	 * deleting a real failure from a document handed to a client is the one
	 * thing this plugin must never do.
	 */
	const IGNORE_ACCEPTED = 'accepted';

	/**
	 * The reasons an issue may be set aside.
	 *
	 * @return array<string,string>
	 */
	public static function ignore_reasons() {
		return array(
			self::IGNORE_FALSE_POSITIVE => __( 'Not a real problem', 'auditwright-wcag-accessibility-scanner' ),
			self::IGNORE_ACCEPTED       => __( 'Real, accepted for now', 'auditwright-wcag-accessibility-scanner' ),
		);
	}

	/**
	 * Option holding the installed schema version.
	 */
	const SCHEMA_OPTION = 'auditwright_schema_version';

	/**
	 * Table holding one row per completed scan run.
	 *
	 * @return string
	 */
	public static function runs_table() {
		global $wpdb;
		return $wpdb->prefix . 'auditwright_runs';
	}

	/**
	 * Table holding one row per scanned URL per run.
	 *
	 * @return string
	 */
	public static function scans_table() {
		global $wpdb;
		return $wpdb->prefix . 'auditwright_scans';
	}

	/**
	 * Table holding one row per violation instance.
	 *
	 * @return string
	 */
	public static function issues_table() {
		global $wpdb;
		return $wpdb->prefix . 'auditwright_issues';
	}

	/**
	 * Table holding decisions to set a finding aside.
	 *
	 * Separate from the issues table on purpose. Issue rows are replaced every
	 * run; these decisions are a person's judgement and must outlive the scan
	 * that produced them. Keyed on the fingerprint, which is rule plus page plus
	 * selector and deliberately not the HTML, so an ignore survives the markup
	 * churning underneath it.
	 *
	 * @return string
	 */
	public static function ignores_table() {
		global $wpdb;
		return $wpdb->prefix . 'auditwright_ignores';
	}

	/**
	 * Create or update tables.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$scans           = self::scans_table();
		$issues          = self::issues_table();
		$ignores         = self::ignores_table();

		$runs = self::runs_table();

		$sql = "CREATE TABLE {$runs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			started_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			finished_at datetime DEFAULT NULL,
			pages smallint(5) unsigned NOT NULL DEFAULT 0,
			violations mediumint(8) unsigned NOT NULL DEFAULT 0,
			needs_review mediumint(8) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'running',
			PRIMARY KEY  (id),
			KEY started_at (started_at),
			KEY status (status)
		) {$charset_collate};

		CREATE TABLE {$scans} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url varchar(255) NOT NULL DEFAULT '',
			violations smallint(5) unsigned NOT NULL DEFAULT 0,
			passes smallint(5) unsigned NOT NULL DEFAULT 0,
			incomplete smallint(5) unsigned NOT NULL DEFAULT 0,
			critical smallint(5) unsigned NOT NULL DEFAULT 0,
			serious smallint(5) unsigned NOT NULL DEFAULT 0,
			moderate smallint(5) unsigned NOT NULL DEFAULT 0,
			minor smallint(5) unsigned NOT NULL DEFAULT 0,
			needs_review smallint(5) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'complete',
			scanned_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY run_id (run_id),
			KEY post_id (post_id),
			KEY scanned_at (scanned_at),
			KEY run_post (run_id,post_id)
		) {$charset_collate};

		CREATE TABLE {$issues} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL DEFAULT 0,
			scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			rule_id varchar(64) NOT NULL DEFAULT '',
			impact varchar(16) NOT NULL DEFAULT '',
			wcag_tags varchar(255) NOT NULL DEFAULT '',
			help text NOT NULL,
			help_url varchar(255) NOT NULL DEFAULT '',
			target text NOT NULL,
			html text NOT NULL,
			needs_review tinyint(1) NOT NULL DEFAULT 0,
			fingerprint char(32) NOT NULL DEFAULT '',
			ignore_reason varchar(20) NOT NULL DEFAULT '',
			scanned_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY run_id (run_id),
			KEY scan_id (scan_id),
			KEY post_id (post_id),
			KEY rule_id (rule_id),
			KEY impact (impact),
			KEY fingerprint (fingerprint),
			KEY run_fingerprint (run_id,fingerprint),
			KEY run_ignored (run_id,ignore_reason)
		) {$charset_collate};

		CREATE TABLE {$ignores} (
			fingerprint char(32) NOT NULL,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			rule_id varchar(64) NOT NULL DEFAULT '',
			target text NOT NULL,
			reason varchar(20) NOT NULL DEFAULT '',
			note text NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (fingerprint),
			KEY post_id (post_id),
			KEY reason (reason)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Run install when the schema version is behind.
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( self::SCHEMA_OPTION, 0 ) < self::SCHEMA_VERSION ) {
			self::install();
		}
	}

	/**
	 * Replace the stored results for one URL.
	 *
	 * Keeps one row per post so the dashboard reflects current state. Trend
	 * history lands in a later pass once the free tier is proven.
	 *
	 * @param int   $post_id Post ID.
	 * @param string $url    Scanned URL.
	 * @param array  $result Normalised axe result.
	 * @return int Scan row ID.
	 */
	/**
	 * Open a scan run.
	 *
	 * @return int Run ID.
	 */
	public static function start_run() {
		global $wpdb;

		$wpdb->insert(
			self::runs_table(),
			array(
				'started_at' => current_time( 'mysql' ),
				'status'     => 'running',
			),
			array( '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Close a run and roll up its totals.
	 *
	 * Old runs are pruned here rather than on a schedule: a site that scans
	 * weekly for three years should not carry three years of rows for a
	 * feature nobody looks that far back through.
	 *
	 * @param int $run_id Run ID.
	 */
	public static function finish_run( $run_id ) {
		global $wpdb;

		$runs   = self::runs_table();
		$scans  = self::scans_table();
		$run_id = (int) $run_id;

		$totals = $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT COUNT(*) AS pages, COALESCE(SUM(violations),0) AS violations, COALESCE(SUM(needs_review),0) AS needs_review
				FROM {$scans} WHERE run_id = %d",
				$run_id
			),
			ARRAY_A
		);

		$wpdb->update(
			$runs,
			array(
				'finished_at'  => current_time( 'mysql' ),
				'pages'        => (int) ( $totals['pages'] ?? 0 ),
				'violations'   => (int) ( $totals['violations'] ?? 0 ),
				'needs_review' => (int) ( $totals['needs_review'] ?? 0 ),
				'status'       => 'complete',
			),
			array( 'id' => $run_id ),
			array( '%s', '%d', '%d', '%d', '%s' ),
			array( '%d' )
		);

		self::prune_runs();
	}

	/**
	 * Keep the most recent runs, drop the rest.
	 */
	public static function prune_runs() {
		global $wpdb;

		$runs = self::runs_table();

		$keep = (int) apply_filters( 'auditwright_runs_to_keep', 12 );

		$old = $wpdb->get_col( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT id FROM {$runs} WHERE status = 'complete' ORDER BY started_at DESC LIMIT 18446744073709551615 OFFSET %d",
				$keep
			)
		);

		if ( ! $old ) {
			return;
		}

		$placeholders = implode( ',', array_fill( 0, count( $old ), '%d' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::issues_table() . " WHERE run_id IN ({$placeholders})", $old ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::scans_table() . " WHERE run_id IN ({$placeholders})", $old ) ); // phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$runs} WHERE id IN ({$placeholders})", $old ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The newest completed run, which is what "current results" means.
	 *
	 * @return int
	 */
	public static function latest_run_id() {
		global $wpdb;

		$runs = self::runs_table();

		// A table name cannot be bound as a placeholder, and this one is built
		// from $wpdb->prefix rather than from any request, so interpolation is
		// the only option and is safe.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT id FROM {$runs} WHERE status = 'complete' ORDER BY started_at DESC LIMIT 1" );
	}

	/**
	 * The run before the newest one, for comparison.
	 *
	 * @return int
	 */
	public static function previous_run_id() {
		global $wpdb;

		$runs = self::runs_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT id FROM {$runs} WHERE status = 'complete' ORDER BY started_at DESC LIMIT 1 OFFSET 1" );
	}

	/**
	 * Completed runs, newest first.
	 *
	 * @param int $limit How many.
	 * @return array
	 */
	public static function get_runs( $limit = 12 ) {
		global $wpdb;

		$runs = self::runs_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, started_at, finished_at, pages, violations, needs_review FROM {$runs} WHERE status = 'complete' ORDER BY started_at DESC LIMIT %d", (int) $limit ), ARRAY_A );
	}

	/**
	 * Stable identity for one finding, so the same problem can be recognised
	 * across runs.
	 *
	 * Rule plus page plus selector. Not the HTML: markup changes for a dozen
	 * innocent reasons and we would report a fix that never happened.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $rule_id Rule.
	 * @param string $target  CSS selector.
	 * @return string
	 */
	public static function fingerprint( $post_id, $rule_id, $target ) {
		return md5( (int) $post_id . '|' . $rule_id . '|' . $target );
	}

	/**
	 * Store one page's results against a run.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $url     Scanned URL.
	 * @param array  $result  Normalised axe result.
	 * @param int    $run_id  Run this belongs to.
	 * @return int Scan row ID.
	 */
	public static function save_result( $post_id, $url, $result, $run_id = 0 ) {
		global $wpdb;

		$scans  = self::scans_table();
		$issues = self::issues_table();
		$now    = current_time( 'mysql' );
		$run_id = (int) $run_id;

		// Re-scanning the same page inside one run replaces that page only.
		$previous = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$scans} WHERE post_id = %d AND run_id = %d", $post_id, $run_id ) ); // phpcs:ignore WordPress.DB
		if ( $previous ) {
			$placeholders = implode( ',', array_fill( 0, count( $previous ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$issues} WHERE scan_id IN ({$placeholders})", $previous ) ); // phpcs:ignore WordPress.DB
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$scans} WHERE post_id = %d AND run_id = %d", $post_id, $run_id ) ); // phpcs:ignore WordPress.DB
		}

		$counts = array(
			'critical' => 0,
			'serious'  => 0,
			'moderate' => 0,
			'minor'    => 0,
		);

		$review = 0;

		foreach ( $result['issues'] as $issue ) {
			if ( ! empty( $issue['needs_review'] ) ) {
				$review++;
				continue; // Not counted as a failure. It is a question, not a verdict.
			}
			if ( isset( $counts[ $issue['impact'] ] ) ) {
				$counts[ $issue['impact'] ]++;
			}
		}

		$violations = count( $result['issues'] ) - $review;

		$wpdb->insert(
			$scans,
			array(
				'run_id'       => $run_id,
				'post_id'      => $post_id,
				'url'          => $url,
				'violations'   => $violations,
				'passes'       => (int) $result['passes'],
				'incomplete'   => (int) $result['incomplete'],
				'critical'     => $counts['critical'],
				'serious'      => $counts['serious'],
				'moderate'     => $counts['moderate'],
				'minor'        => $counts['minor'],
				'needs_review' => $review,
				'status'       => $result['status'],
				'scanned_at'   => $now,
			),
			array( '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
		);

		$scan_id = (int) $wpdb->insert_id;

		foreach ( $result['issues'] as $issue ) {
			$wpdb->insert(
				$issues,
				array(
					'run_id'       => $run_id,
					'scan_id'      => $scan_id,
					'post_id'      => $post_id,
					'rule_id'      => $issue['rule_id'],
					'impact'       => $issue['impact'],
					'wcag_tags'    => $issue['wcag_tags'],
					'help'         => $issue['help'],
					'help_url'     => $issue['help_url'],
					'target'       => $issue['target'],
					'html'         => $issue['html'],
					'needs_review' => ! empty( $issue['needs_review'] ) ? 1 : 0,
					'fingerprint'  => self::fingerprint( $post_id, $issue['rule_id'], $issue['target'] ),
					'scanned_at'   => $now,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}

		// Decisions already made about these findings, re-applied, and the
		// stored counts brought back in line with them.
		self::apply_ignores( $scan_id );
		self::recount_post( $post_id, false );

		return $scan_id;
	}

	/**
	 * Set a finding aside.
	 *
	 * Applied to every run, not just the current one, so history and the
	 * fixed/new comparison stay consistent with what the user decided. An
	 * ignore is a statement about the finding, not about one scan of it.
	 *
	 * @param string $fingerprint Issue fingerprint.
	 * @param string $reason      One of the IGNORE_* constants.
	 * @param string $note        Why. Shown in the report for accepted items.
	 * @return bool
	 */
	public static function add_ignore( $fingerprint, $reason, $note = '' ) {
		global $wpdb;

		$fingerprint = (string) $fingerprint;

		if ( ! isset( self::ignore_reasons()[ $reason ] ) ) {
			return false;
		}

		$issues = self::issues_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$issue = $wpdb->get_row( $wpdb->prepare( "SELECT post_id, rule_id, target FROM {$issues} WHERE fingerprint = %s LIMIT 1", $fingerprint ), ARRAY_A );

		if ( ! $issue ) {
			return false;
		}

		$wpdb->replace(
			self::ignores_table(),
			array(
				'fingerprint' => $fingerprint,
				'post_id'     => (int) $issue['post_id'],
				'rule_id'     => $issue['rule_id'],
				'target'      => $issue['target'],
				'reason'      => $reason,
				'note'        => $note,
				'user_id'     => get_current_user_id(),
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE {$issues} SET ignore_reason = %s WHERE fingerprint = %s", $reason, $fingerprint ) );

		self::recount_post( (int) $issue['post_id'] );

		return true;
	}

	/**
	 * Bring a finding back into the results.
	 *
	 * @param string $fingerprint Issue fingerprint.
	 * @return bool
	 */
	public static function remove_ignore( $fingerprint ) {
		global $wpdb;

		$fingerprint = (string) $fingerprint;
		$issues      = self::issues_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM " . self::ignores_table() . " WHERE fingerprint = %s", $fingerprint ) );

		$wpdb->delete( self::ignores_table(), array( 'fingerprint' => $fingerprint ), array( '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE {$issues} SET ignore_reason = '' WHERE fingerprint = %s", $fingerprint ) );

		if ( $post_id ) {
			self::recount_post( $post_id );
		}

		return true;
	}

	/**
	 * Stamp stored decisions onto a freshly inserted scan.
	 *
	 * This is the whole point of the feature: without it, every re-scan brings
	 * back everything the user already dismissed. One statement rather than a
	 * lookup per issue, because a large page can produce hundreds of rows.
	 *
	 * @param int $scan_id Scan row.
	 */
	private static function apply_ignores( $scan_id ) {
		global $wpdb;

		$issues  = self::issues_table();
		$ignores = self::ignores_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "UPDATE {$issues} i INNER JOIN {$ignores} g ON g.fingerprint = i.fingerprint SET i.ignore_reason = g.reason WHERE i.scan_id = %d", (int) $scan_id ) );
	}

	/**
	 * Recompute the stored counts for one page across every run.
	 *
	 * The per-page and per-run totals are denormalised for speed, so ignoring
	 * something has to be reflected in them or the dashboard keeps quoting a
	 * number the issue list no longer supports.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $rollup  Also refresh run totals. Skipped mid-scan, where
	 *                      finish_run does the rollup once at the end rather
	 *                      than once per page.
	 */
	public static function recount_post( $post_id, $rollup = true ) {
		global $wpdb;

		$post_id = (int) $post_id;
		$scans   = self::scans_table();
		$issues  = self::issues_table();
		$runs    = self::runs_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$scans} s SET
					s.violations   = (SELECT COUNT(*) FROM {$issues} i WHERE i.scan_id = s.id AND i.needs_review = 0 AND i.ignore_reason = ''),
					s.critical     = (SELECT COUNT(*) FROM {$issues} i WHERE i.scan_id = s.id AND i.needs_review = 0 AND i.ignore_reason = '' AND i.impact = 'critical'),
					s.serious      = (SELECT COUNT(*) FROM {$issues} i WHERE i.scan_id = s.id AND i.needs_review = 0 AND i.ignore_reason = '' AND i.impact = 'serious'),
					s.moderate     = (SELECT COUNT(*) FROM {$issues} i WHERE i.scan_id = s.id AND i.needs_review = 0 AND i.ignore_reason = '' AND i.impact = 'moderate'),
					s.minor        = (SELECT COUNT(*) FROM {$issues} i WHERE i.scan_id = s.id AND i.needs_review = 0 AND i.ignore_reason = '' AND i.impact = 'minor'),
					s.needs_review = (SELECT COUNT(*) FROM {$issues} i WHERE i.scan_id = s.id AND i.needs_review = 1 AND i.ignore_reason = '')
				WHERE s.post_id = %d",
				$post_id
			)
		);

		if ( ! $rollup ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"UPDATE {$runs} r SET
				r.violations   = (SELECT COALESCE(SUM(violations),0) FROM {$scans} s WHERE s.run_id = r.id),
				r.needs_review = (SELECT COALESCE(SUM(needs_review),0) FROM {$scans} s WHERE s.run_id = r.id)"
		);
	}

	/**
	 * Everything currently set aside, newest first.
	 *
	 * @param string $reason Optional filter.
	 * @return array
	 */
	public static function get_ignores( $reason = '' ) {
		global $wpdb;

		$ignores = self::ignores_table();
		$issues  = self::issues_table();

		$sql = "SELECT g.fingerprint, g.post_id, g.rule_id, g.target, g.reason, g.note, g.created_at,
				(SELECT MAX(i.help) FROM {$issues} i WHERE i.fingerprint = g.fingerprint) AS help,
				(SELECT MAX(i.impact) FROM {$issues} i WHERE i.fingerprint = g.fingerprint) AS impact,
				(SELECT MAX(i.wcag_tags) FROM {$issues} i WHERE i.fingerprint = g.fingerprint) AS wcag_tags
			FROM {$ignores} g";

		if ( isset( self::ignore_reasons()[ $reason ] ) ) {
			$sql .= $wpdb->prepare( ' WHERE g.reason = %s', $reason ); // phpcs:ignore WordPress.DB
		}

		$sql .= ' ORDER BY g.created_at DESC';

		return $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Every WCAG failure still standing in the latest run.
	 *
	 * A plain instance count, deliberately not assembled from the scoped
	 * summary: that one reports content issues as instances and site-wide
	 * issues as rules, which is right for a dashboard telling somebody what to
	 * work on and wrong for anything that has to answer "is there anything
	 * outstanding at all".
	 *
	 * @return int
	 */
	public static function outstanding_failures() {
		global $wpdb;

		$issues = self::issues_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$issues} WHERE run_id = %d AND needs_review = 0 AND ignore_reason = '' AND wcag_tags != ''", self::latest_run_id() ) );
	}

	/**
	 * Failures somebody has accepted rather than dismissed.
	 *
	 * These are real, they are still there, and the site owner knows. Every
	 * accessibility statement has to declare exactly this, so it is kept
	 * separate from the false positives rather than lumped in with them.
	 *
	 * @return array
	 */
	public static function get_known_barriers() {
		return self::get_ignores( self::IGNORE_ACCEPTED );
	}

	/**
	 * Site-wide totals for the dashboard.
	 *
	 * @return array
	 */
	public static function get_summary() {
		global $wpdb;

		$scans = self::scans_table();

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT COUNT(*) AS pages,
					COALESCE(SUM(violations),0) AS violations,
					COALESCE(SUM(critical),0) AS critical,
					COALESCE(SUM(serious),0) AS serious,
					COALESCE(SUM(moderate),0) AS moderate,
					COALESCE(SUM(minor),0) AS minor,
					COALESCE(SUM(needs_review),0) AS needs_review,
					MAX(scanned_at) AS last_scan
				FROM {$scans} WHERE run_id = %d",
				self::latest_run_id()
			),
			ARRAY_A
		);

		return $row ? array_map( 'strval', $row ) : array();
	}

	/**
	 * Per-page rows for the dashboard table.
	 *
	 * @return array
	 */
	public static function get_pages() {
		global $wpdb;

		$scans = self::scans_table();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT post_id, url, violations, critical, serious, moderate, minor, needs_review, scanned_at
				FROM {$scans} WHERE run_id = %d
				ORDER BY violations DESC, post_id ASC",
				self::latest_run_id()
			),
			ARRAY_A
		);
	}

	/**
	 * Violations grouped by rule, worst first.
	 *
	 * @return array
	 */
	public static function get_top_rules() {
		global $wpdb;

		$issues = self::issues_table();

		// Group on rule_id alone. help/help_url are functionally dependent on
		// the rule, and grouping on TEXT columns is both slow and, with a
		// prefix length, invalid syntax outside an index definition.
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT rule_id,
					MAX(impact) AS impact,
					MAX(help) AS help,
					MAX(help_url) AS help_url,
					COUNT(*) AS total,
					COUNT(DISTINCT post_id) AS pages
				FROM {$issues}
				WHERE run_id = %d AND needs_review = 0 AND ignore_reason = '' AND wcag_tags != ''
				GROUP BY rule_id
				ORDER BY total DESC",
				self::latest_run_id()
			),
			ARRAY_A
		);
	}

	/**
	 * Every stored issue for one page, worst impact first.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function get_issues_by_post( $post_id ) {
		global $wpdb;

		$issues = self::issues_table();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT rule_id, impact, wcag_tags, help, help_url, target, html, needs_review, fingerprint, ignore_reason
				FROM {$issues}
				WHERE post_id = %d AND run_id = %d
				ORDER BY needs_review ASC, FIELD(impact,'critical','serious','moderate','minor'), rule_id ASC",
				$post_id,
				self::latest_run_id()
			),
			ARRAY_A
		);
	}

	/**
	 * A rule counts as theme-level once it fails on this share of pages.
	 *
	 * A rule that fires on nearly every page is almost always one CSS or
	 * template decision, not many separate mistakes. Astra styling in-content
	 * links by colour alone produced 477 findings across 206 pages in testing:
	 * one theme bug, reported as 63% of the site's total issues.
	 */
	const SITE_WIDE_RATIO = 0.8;

	/**
	 * Below this many scanned pages the ratio is meaningless, so everything
	 * stays a content issue.
	 */
	const SITE_WIDE_MIN_PAGES = 5;

	/**
	 * How many pages currently hold results.
	 *
	 * @return int
	 */
	public static function get_page_count() {
		global $wpdb;
		$scans = self::scans_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$scans} WHERE run_id = %d", self::latest_run_id() ) );
	}

	/**
	 * Rules split into theme-level and content-level.
	 *
	 * Telling somebody they have 762 problems when they have roughly 285 plus
	 * one theme bug is not a rounding error, it is the wrong answer. It also
	 * hides the single fix that would clear most of the report.
	 *
	 * @return array{site: array, content: array, total_pages: int}
	 */
	public static function get_rules_by_scope() {
		$rules = self::get_top_rules();
		$pages = self::get_page_count();

		$site    = array();
		$content = array();

		foreach ( $rules as $rule ) {
			$affected = (int) $rule['pages'];

			$is_site_wide = $pages >= self::SITE_WIDE_MIN_PAGES
				&& $affected >= (int) ceil( $pages * self::SITE_WIDE_RATIO );

			$rule['coverage'] = $pages > 0 ? round( ( $affected / $pages ) * 100 ) : 0;

			if ( $is_site_wide ) {
				$site[] = $rule;
			} else {
				$content[] = $rule;
			}
		}

		return array(
			'site'        => $site,
			'content'     => $content,
			'total_pages' => $pages,
		);
	}

	/**
	 * Headline counts with theme-level rules held separately.
	 *
	 * The severity totals deliberately exclude site-wide rules. Counting one
	 * theme bug 477 times makes the site look far worse than it is and buries
	 * the content problems the owner can actually act on today.
	 *
	 * @return array
	 */
	public static function get_scoped_summary() {
		global $wpdb;

		$scoped   = self::get_rules_by_scope();
		$issues   = self::issues_table();
		$site_ids = wp_list_pluck( $scoped['site'], 'rule_id' );

		$run   = self::latest_run_id();
		$where = $wpdb->prepare( 'WHERE run_id = %d AND needs_review = 0 AND ignore_reason = \'\' AND wcag_tags != \'\'', $run ); // phpcs:ignore WordPress.DB

		if ( $site_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $site_ids ), '%s' ) );
			$where       .= $wpdb->prepare( " AND rule_id NOT IN ({$placeholders})", $site_ids ); // phpcs:ignore WordPress.DB
		}

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB
			"SELECT COUNT(*) AS total,
				SUM(impact = 'critical') AS critical,
				SUM(impact = 'serious') AS serious,
				SUM(impact = 'moderate') AS moderate,
				SUM(impact = 'minor') AS minor
			FROM {$issues} {$where}",
			ARRAY_A
		);

		$review = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare( "SELECT COUNT(*) FROM {$issues} WHERE run_id = %d AND needs_review = 1 AND ignore_reason = ''", $run )
		);

		return array(
			'content_issues'   => (int) ( $row['total'] ?? 0 ),
			'critical'         => (int) ( $row['critical'] ?? 0 ),
			'serious'          => (int) ( $row['serious'] ?? 0 ),
			'moderate'         => (int) ( $row['moderate'] ?? 0 ),
			'minor'            => (int) ( $row['minor'] ?? 0 ),
			'site_wide_issues' => count( $scoped['site'] ),
			'needs_review'     => $review,
			'pages'            => $scoped['total_pages'],
		);
	}

	/**
	 * Compare the latest run with the one before it.
	 *
	 * This is what turns a scanner into evidence. "285 issues" says nothing an
	 * agency can bill for. "31 fixed, 4 new, 250 still failing since 12 March"
	 * is a progress report.
	 *
	 * @return array{fixed: array, new: array, unchanged: int, previous_run: array|null, has_previous: bool}
	 */
	public static function compare_latest_runs() {
		global $wpdb;

		$issues  = self::issues_table();
		$current = self::latest_run_id();
		$prior   = self::previous_run_id();

		$empty = array(
			'fixed'        => array(),
			'new'          => array(),
			'unchanged'    => 0,
			'previous_run' => null,
			'has_previous' => false,
		);

		if ( ! $current || ! $prior ) {
			return $empty;
		}

		// Present before, gone now.
		$fixed = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT p.post_id, p.rule_id, p.impact, p.help, p.target
				FROM {$issues} p
				LEFT JOIN {$issues} c
					ON c.fingerprint = p.fingerprint AND c.run_id = %d
				WHERE p.run_id = %d AND p.needs_review = 0 AND p.ignore_reason = '' AND c.id IS NULL
				ORDER BY FIELD(p.impact,'critical','serious','moderate','minor')",
				$current,
				$prior
			),
			ARRAY_A
		);

		// Absent before, present now.
		$new = $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT c.post_id, c.rule_id, c.impact, c.help, c.target
				FROM {$issues} c
				LEFT JOIN {$issues} p
					ON p.fingerprint = c.fingerprint AND p.run_id = %d
				WHERE c.run_id = %d AND c.needs_review = 0 AND c.ignore_reason = '' AND p.id IS NULL
				ORDER BY FIELD(c.impact,'critical','serious','moderate','minor')",
				$prior,
				$current
			),
			ARRAY_A
		);

		$unchanged = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$issues} c
				INNER JOIN {$issues} p ON p.fingerprint = c.fingerprint AND p.run_id = %d
				WHERE c.run_id = %d AND c.needs_review = 0 AND c.ignore_reason = ''",
				$prior,
				$current
			)
		);

		$runs = self::runs_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$previous = $wpdb->get_row( $wpdb->prepare( "SELECT id, started_at, pages, violations FROM {$runs} WHERE id = %d", $prior ), ARRAY_A );

		return array(
			'fixed'        => $fixed,
			'new'          => $new,
			'unchanged'    => $unchanged,
			'previous_run' => $previous,
			'has_previous' => true,
		);
	}

	/**
	 * Best-practice findings, which are not WCAG failures.
	 *
	 * Recognised by having no wcag* tag. These never enter the audit report:
	 * the report may only claim what the standard actually says, and padding
	 * it with good-practice advice would inflate a document somebody hands to
	 * a client as evidence.
	 *
	 * @return array
	 */
	public static function get_recommendations() {
		global $wpdb;

		$issues = self::issues_table();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT rule_id, MAX(impact) AS impact, MAX(help) AS help, MAX(help_url) AS help_url,
					COUNT(*) AS total, COUNT(DISTINCT post_id) AS pages
				FROM {$issues}
				WHERE run_id = %d AND needs_review = 0 AND ignore_reason = '' AND wcag_tags = ''
				GROUP BY rule_id
				ORDER BY total DESC",
				self::latest_run_id()
			),
			ARRAY_A
		);
	}

	/**
	 * Findings axe could not decide on, which a human must check.
	 *
	 * @return array
	 */
	public static function get_review_items() {
		global $wpdb;

		$issues = self::issues_table();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT rule_id, MAX(help) AS help, MAX(help_url) AS help_url,
					COUNT(*) AS total, COUNT(DISTINCT post_id) AS pages
				FROM {$issues}
				WHERE run_id = %d AND needs_review = 1 AND ignore_reason = ''
				GROUP BY rule_id
				ORDER BY total DESC",
				self::latest_run_id()
			),
			ARRAY_A
		);
	}

	/**
	 * Every stored issue across the site, for report assembly.
	 *
	 * @return array
	 */
	public static function get_all_issues() {
		global $wpdb;

		$issues = self::issues_table();

		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT post_id, rule_id, impact, wcag_tags, help FROM {$issues} WHERE run_id = %d AND needs_review = 0 AND ignore_reason = '' AND wcag_tags != ''",
				self::latest_run_id()
			),
			ARRAY_A
		);
	}

	/**
	 * Remove all stored results.
	 *
	 * The ignores table is deliberately left alone. Results are derived data
	 * and one click rebuilds them; the decisions somebody made about individual
	 * findings are not, and wiping an afternoon of triage because a scan was
	 * cleared would be the worst kind of surprise.
	 */
	public static function reset() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::issues_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'TRUNCATE TABLE ' . self::scans_table() ); // phpcs:ignore WordPress.DB
		$wpdb->query( 'TRUNCATE TABLE ' . self::runs_table() ); // phpcs:ignore WordPress.DB
	}
}
