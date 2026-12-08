<?php
/**
 * Local tables.
 *
 * The backend is the source of truth for everything analytical — crawls,
 * scores, issues, drafts, AEO results. This plugin keeps only the three things
 * that MUST be local:
 *
 *   applied   the ledger. It holds WordPress post and revision ids, and a
 *             rollback has to work when the backend is unreachable. That is
 *             the whole safety story of "apply with one click".
 *   queue     WP-Cron work items, with their own retry state.
 *   gate_cache  score cache keyed on a content hash, so typing in the editor
 *             does not make an AI call per keystroke.
 *
 * Everything else lives in wp_options — about fifteen settings. This is the
 * deliberate departure from the voice plugin, which keeps ~60 flat options and
 * stores its leads as a serialised array inside a single one. That works until
 * it does not, and then it fails as a truncated option with no error.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_DB {

	/** Bump when a CREATE TABLE below changes. */
	const SCHEMA_VERSION = 4;

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'smseo_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$applied = self::table( 'applied' );
		$cache   = self::table( 'gate_cache' );

		/*
		 * dbDelta is picky in ways that produce silent no-ops rather than
		 * errors: two spaces after PRIMARY KEY, the word KEY not INDEX, one
		 * field per line, and no backticks around the table name.
		 */
		$sql = array();

		$sql[] = "CREATE TABLE {$applied} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			remote_id varchar(64) DEFAULT NULL,
			draft_id varchar(64) DEFAULT NULL,
			post_id bigint(20) unsigned NOT NULL,
			term_id bigint(20) unsigned DEFAULT NULL,
			taxonomy varchar(64) DEFAULT NULL,
			revision_id bigint(20) unsigned DEFAULT NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			field varchar(32) NOT NULL,
			before_value longtext,
			after_value longtext,
			before_hash char(64) DEFAULT NULL,
			target text,
			patch longtext,
			applied_by varchar(24) NOT NULL DEFAULT 'user',
			outcome varchar(16) DEFAULT NULL,
			rolled_back_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY created_at (created_at),
			KEY remote_id (remote_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$cache} (
			post_id bigint(20) unsigned NOT NULL,
			content_hash char(64) NOT NULL,
			score smallint(5) unsigned DEFAULT NULL,
			verdict varchar(16) DEFAULT NULL,
			payload longtext,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (post_id)
		) {$charset};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( 'smseo_schema_version', self::SCHEMA_VERSION );
	}

	/**
	 * Run the installer again when the stored version is behind.
	 *
	 * dbDelta is additive and idempotent, so re-running it is how a column
	 * added in a later release reaches sites that upgraded rather than
	 * installed fresh. Activation hooks do not fire on update.
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( 'smseo_schema_version', 0 ) >= self::SCHEMA_VERSION ) {
			return;
		}
		self::install();
	}

	public static function drop_tables() {
		global $wpdb;
		foreach ( array( 'applied', 'queue', 'gate_cache' ) as $name ) {
			$table = self::table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- creating/dropping the plugin's own tables; state that must be read fresh; the plugin's own table
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
	}

	// ── Applied ledger ───────────────────────────────────────────────────

	public static function record_applied( array $row ) {
		global $wpdb;
		// An update reaches REST and cron requests before any admin page is opened.
		self::maybe_upgrade();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table
		$wpdb->insert(
			self::table( 'applied' ),
			array(
				'remote_id'    => isset( $row['remote_id'] ) ? $row['remote_id'] : null,
				'draft_id'     => isset( $row['draft_id'] ) ? $row['draft_id'] : null,
				'post_id'      => (int) $row['post_id'],
				'revision_id'  => isset( $row['revision_id'] ) ? (int) $row['revision_id'] : null,
				'user_id'      => get_current_user_id(),
				'field'        => $row['field'],
				'before_value' => isset( $row['before_value'] ) ? $row['before_value'] : null,
				'after_value'  => isset( $row['after_value'] ) ? $row['after_value'] : null,
				'before_hash'  => isset( $row['before_hash'] ) ? $row['before_hash'] : null,
				'applied_by'   => isset( $row['applied_by'] ) ? $row['applied_by'] : 'user',
				// Set instead of post_id (which is 0) for a category/tag archive.
				'term_id'      => ! empty( $row['term_id'] ) ? (int) $row['term_id'] : null,
				'taxonomy'     => ! empty( $row['taxonomy'] ) ? $row['taxonomy'] : null,
				// Which image an alt_text change was for, and where it was written.
				'target'       => ! empty( $row['target'] ) ? $row['target'] : null,
				// What Undo swaps back (SMSEO_Undo).
				'patch'        => isset( $row['patch'] ) ? wp_json_encode( $row['patch'] ) : null,
			),
			array( '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	public static function get_applied( $id ) {
		global $wpdb;
		$table = self::table( 'applied' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
	}

	public static function mark_rolled_back( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		$wpdb->update(
			self::table( 'applied' ),
			array( 'rolled_back_at' => current_time( 'mysql' ) ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	public static function recent_applied( $limit = 50 ) {
		global $wpdb;
		$table = self::table( 'applied' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d', $table, $limit ),
			ARRAY_A
		);
	}

	// ── Gate cache ───────────────────────────────────────────────────────

	public static function get_gate_cache( $post_id, $hash ) {
		global $wpdb;
		$table = self::table( 'gate_cache' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d AND content_hash = %s', $table, $post_id, $hash ),
			ARRAY_A
		);
		return $row ? json_decode( $row['payload'], true ) : null;
	}

	public static function set_gate_cache( $post_id, $hash, array $payload ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- state that must be read fresh; the plugin's own table
		$wpdb->replace(
			self::table( 'gate_cache' ),
			array(
				'post_id'      => (int) $post_id,
				'content_hash' => $hash,
				'score'        => isset( $payload['score'] ) ? (int) $payload['score'] : null,
				'verdict'      => isset( $payload['verdict'] ) ? $payload['verdict'] : null,
				'payload'      => wp_json_encode( $payload ),
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s' )
		);
	}
}
