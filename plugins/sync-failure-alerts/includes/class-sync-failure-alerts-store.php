<?php
/**
 * The plugin's own table. Stores only IDs, states and short error text: never
 * form field values. Forminator's tables are only ever read.
 *
 * @package SyncFailureAlerts
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Direct queries are required: Forminator's entry tables and this plugin's own
// table have no WordPress API, and monitoring must read fresh data, so results
// are deliberately not cached. Every query uses $wpdb->prepare() placeholders.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

class Sync_Failure_Alerts_Store {

	const DB_VERSION = '1';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sync_failure_alerts_entries';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  first_seen datetime NOT NULL,
  checked_at datetime NOT NULL,
  state varchar(20) NOT NULL,
  detail varchar(255) NOT NULL DEFAULT '',
  alerted_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (entry_id),
  KEY state (state),
  KEY first_seen (first_seen)
) {$charset};"
		);
		update_option( 'sync_failure_alerts_db_version', self::DB_VERSION, false );
	}

	public static function get( $entry_id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d', $table, $entry_id ), ARRAY_A );
	}

	public static function add( $entry_id, $form_id, $now ) {
		global $wpdb;
		if ( self::get( $entry_id ) ) {
			return;
		}
		$time = gmdate( 'Y-m-d H:i:s', $now );
		$wpdb->insert(
			self::table(),
			array(
				'entry_id'   => (int) $entry_id,
				'form_id'    => (int) $form_id,
				'first_seen' => $time,
				'checked_at' => $time,
				'state'      => 'pending',
				'detail'     => '',
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	public static function update_state( $entry_id, $state, $detail, $now ) {
		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'state'      => $state,
				'detail'     => self::fit_detail( $detail ),
				'checked_at' => gmdate( 'Y-m-d H:i:s', $now ),
			),
			array( 'entry_id' => (int) $entry_id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Fit text into the varchar(255) column without splitting a multibyte character,
	 * which would make the value invalid UTF-8 and could be rejected by MySQL.
	 *
	 * @param mixed $detail Detail text.
	 * @return string
	 */
	public static function fit_detail( $detail ) {
		$detail = (string) $detail;
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $detail, 0, 255, 'UTF-8' );
		}
		return wp_check_invalid_utf8( substr( $detail, 0, 255 ), true );
	}

	public static function mark_alerted( array $entry_ids, $now ) {
		global $wpdb;
		foreach ( $entry_ids as $entry_id ) {
			$wpdb->update(
				self::table(),
				array( 'alerted_at' => gmdate( 'Y-m-d H:i:s', $now ) ),
				array( 'entry_id' => (int) $entry_id ),
				array( '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Entries worth re-checking. Pending entries come first so a backlog of other
	 * states can never crowd out new enquiries. Then the newest unsettled entries
	 * from the last 7 days (problems from the last 2 days, to notice a later re-send).
	 */
	public static function open_entries( $now ) {
		global $wpdb;
		$table   = self::table();
		$pending = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE state = 'pending' ORDER BY entry_id ASC LIMIT 500", $table ), ARRAY_A );
		$others  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( ( state IN ('not_monitored','skipped') AND first_seen >= %s ) OR ( state IN ('failed','no_record','unreadable') AND first_seen >= %s ) ) ORDER BY entry_id DESC LIMIT 500",
				$table,
				gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS )
			),
			ARRAY_A
		);
		return array_merge( (array) $pending, (array) $others );
	}

	public static function unalerted_problems() {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM %i WHERE state IN ('failed','no_record','unreadable') AND alerted_at IS NULL ORDER BY entry_id ASC LIMIT 200", $table ),
			ARRAY_A
		);
	}

	public static function counts_since( $since_ts ) {
		global $wpdb;
		$table  = self::table();
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT state, COUNT(*) AS n FROM %i WHERE first_seen >= %s GROUP BY state', $table, gmdate( 'Y-m-d H:i:s', $since_ts ) ),
			ARRAY_A
		);
		$counts = array(
			'sent'          => 0,
			'failed'        => 0,
			'no_record'     => 0,
			'unreadable'    => 0,
			'pending'       => 0,
			'not_monitored' => 0,
			'skipped'       => 0,
			'deleted'       => 0,
		);
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['state'] ] ) ) {
				$counts[ $row['state'] ] = (int) $row['n'];
			}
		}
		return $counts;
	}

	public static function recent_problems( $limit = 50 ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM %i WHERE state IN ('failed','no_record','unreadable') ORDER BY entry_id DESC LIMIT %d", $table, $limit ),
			ARRAY_A
		);
	}

	public static function prune( $now ) {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE first_seen < %s', $table, gmdate( 'Y-m-d H:i:s', $now - 90 * DAY_IN_SECONDS ) ) );
	}

	public static function uninstall() {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
}
