<?php
defined( 'ABSPATH' ) || exit;

/**
 * Thin query layer over wp_pivofim_files (baseline) and
 * wp_pivofim_events (change log). No hooks of its own — everything here
 * is called directly by Pivofim_Scanner, Pivofim_Notifier and Pivofim_Admin.
 */
class Pivofim_Database {

	public static function files_table() {
		global $wpdb;
		return $wpdb->prefix . PIVOFIM_TABLE_FILES;
	}

	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . PIVOFIM_TABLE_EVENTS;
	}

	public static function get_file( $relative_path ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE file_path = %s', self::files_table(), $relative_path )
		);
	}

	/**
	 * Insert or update a baseline row. $data['last_scan_cycle'] should be the
	 * cycle currently being scanned, so Pivofim_Scanner can later find rows that
	 * were never touched this cycle (i.e. files deleted from disk).
	 */
	public static function upsert_file( array $data ) {
		global $wpdb;

		if ( empty( $data['file_path'] ) ) {
			return false;
		}

		$table       = self::files_table();
		$existing_id = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE file_path = %s', $table, $data['file_path'] )
		);

		$fields = array(
			'file_path'       => $data['file_path'],
			'file_hash'       => isset( $data['file_hash'] ) ? $data['file_hash'] : '',
			'file_size'       => isset( $data['file_size'] ) ? (int) $data['file_size'] : 0,
			'file_mtime'      => isset( $data['file_mtime'] ) ? (int) $data['file_mtime'] : 0,
			'source_type'     => isset( $data['source_type'] ) ? $data['source_type'] : '',
			'source_slug'     => isset( $data['source_slug'] ) ? $data['source_slug'] : '',
			'last_scan_cycle' => isset( $data['last_scan_cycle'] ) ? (int) $data['last_scan_cycle'] : 0,
			'last_verified'   => current_time( 'mysql' ),
		);

		$formats = array( '%s', '%s', '%d', '%d', '%s', '%s', '%d', '%s' );

		if ( $existing_id ) {
			return false !== $wpdb->update( $table, $fields, array( 'id' => (int) $existing_id ), $formats, array( '%d' ) );
		}

		return false !== $wpdb->insert( $table, $fields, $formats );
	}

	public static function delete_file( $relative_path ) {
		global $wpdb;

		return false !== $wpdb->delete( self::files_table(), array( 'file_path' => $relative_path ), array( '%s' ) );
	}

	/**
	 * Updates only last_scan_cycle, leaving file_hash untouched. Used when a
	 * scan finds a file still present but different from the trusted
	 * baseline: it must not be marked "deleted" next cycle, but the mismatch
	 * must not be silently accepted as the new baseline either.
	 */
	public static function touch_scan_cycle( $relative_path, $cycle ) {
		global $wpdb;

		return false !== $wpdb->update(
			self::files_table(),
			array( 'last_scan_cycle' => (int) $cycle ),
			array( 'file_path' => $relative_path ),
			array( '%d' ),
			array( '%s' )
		);
	}

	/**
	 * Baseline rows not touched during $current_cycle — these are the files
	 * that existed last pass but weren't found on disk this pass, i.e.
	 * deletions. Only meaningful once a full scan pass has completed.
	 */
	public static function get_stale_files( $current_cycle ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE last_scan_cycle < %d', self::files_table(), (int) $current_cycle )
		);
	}

	public static function get_files_by_source( $source_type, $source_slug = '' ) {
		global $wpdb;

		$table = self::files_table();

		if ( '' !== $source_slug ) {
			return $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE source_type = %s AND source_slug = %s', $table, $source_type, $source_slug )
			);
		}

		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source_type = %s', $table, $source_type ) );
	}

	public static function count_files() {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::files_table() ) );
	}

	public static function insert_event( array $data ) {
		global $wpdb;

		$fields = array(
			'file_path'        => isset( $data['file_path'] ) ? $data['file_path'] : '',
			'change_type'      => isset( $data['change_type'] ) ? $data['change_type'] : '',
			'detection_source' => isset( $data['detection_source'] ) ? $data['detection_source'] : 'baseline',
			'old_hash'         => isset( $data['old_hash'] ) ? $data['old_hash'] : '',
			'new_hash'         => isset( $data['new_hash'] ) ? $data['new_hash'] : '',
			'detected_at'      => current_time( 'mysql' ),
			'status'           => 'new',
		);

		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' );

		$inserted = $wpdb->insert( self::events_table(), $fields, $formats );

		return $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Most recent event for a path, REGARDLESS of status — lets callers skip
	 * re-inserting an event when nothing has actually changed since the last
	 * one recorded, so one already-flagged discrepancy doesn't spam a fresh
	 * event (and email) on every scan cycle.
	 *
	 * Deliberately not scoped to open (new/notified) events: an event that
	 * was "Marked as reviewed" is resolved from the admin's point of view,
	 * but the underlying file is, by design, NOT trusted into the baseline
	 * by that action alone (only "Accept as correct" does that) — so the
	 * very next scan would still see the same on-disk state as "no baseline
	 * row" and, if dedupe only looked at open events, would treat the
	 * already-acknowledged discrepancy as brand new and insert a duplicate,
	 * forever, every cycle. Comparing against the latest event of ANY status
	 * fixes that: same hash as last time (whatever its status) means nothing
	 * new happened, so no new event; a genuinely different hash still
	 * correctly produces a new one, since that IS a new, unreviewed change.
	 *
	 * Scoped by $detection_source so that detection streams that can each
	 * have their own event for the same path at once dedupe only against
	 * their own stream. id DESC as a tiebreaker: detected_at only has
	 * second precision, so a same-second insert pair needs a deterministic
	 * "latest" without which this comparison could pick the wrong row.
	 */
	public static function get_latest_event( $file_path, $detection_source = '' ) {
		global $wpdb;

		$table = self::events_table();

		if ( '' !== $detection_source ) {
			return $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE file_path = %s AND detection_source = %s ORDER BY detected_at DESC, id DESC LIMIT 1',
					$table,
					$file_path,
					$detection_source
				)
			);
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE file_path = %s ORDER BY detected_at DESC, id DESC LIMIT 1',
				$table,
				$file_path
			)
		);
	}

	public static function get_event( $id ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::events_table(), (int) $id )
		);
	}

	/**
	 * Rows to actually show in the notification email. $limit is required
	 * (no unbounded fallback) -- a site with a large unresolved backlog
	 * (e.g. every file of a newly installed plugin landing as one batch of
	 * 'added' events) can have thousands of 'new' rows at once, and
	 * SELECT * with no LIMIT over that many rows is exactly what exhausted
	 * PHP's memory_limit before this existed. See get_unnotified_summary()
	 * for the true total count, which this deliberately does not compute.
	 */
	public static function get_unnotified_events( $limit ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status = 'new' ORDER BY detected_at ASC, id ASC LIMIT %d",
				self::events_table(),
				(int) $limit
			)
		);
	}

	/**
	 * Cheap COUNT(*)/MAX(id) pair, never a full row fetch -- lets a caller
	 * know the true unresolved total (for the email subject/"X more"
	 * summary) and get a stable cutoff for mark_events_notified_up_to()
	 * without ever loading the full result set into PHP.
	 */
	public static function get_unnotified_summary() {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total, MAX(id) AS max_id FROM %i WHERE status = 'new'",
				self::events_table()
			)
		);
	}

	/**
	 * Count and highest id of the events still awaiting review (New or
	 * Notified), in one cheap query. The highest id is what an admin's
	 * dismissal of the admin notice is remembered against.
	 */
	public static function get_open_summary() {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total, MAX(id) AS max_id FROM %i WHERE status IN ('new', 'notified')",
				self::events_table()
			)
		);
	}

	/**
	 * Highest event id of any status, 0 when there are no events.
	 */
	public static function get_max_event_id() {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT MAX(id) FROM %i', self::events_table() )
		);
	}

	/**
	 * Marks every 'new' event up to (and including) $max_id as notified in
	 * one bulk UPDATE, regardless of how many rows that is -- deliberately
	 * NOT keyed off the limited row set get_unnotified_events() returns for
	 * display, or every event past MAX_ROWS_IN_EMAIL would be silently
	 * skipped and left 'new' forever. $max_id is a snapshot taken (via
	 * get_unnotified_summary()) before the email was built, so this can
	 * never mark an event that arrived after that snapshot -- one that
	 * genuinely wasn't reported in the email that's about to be marked sent.
	 */
	public static function mark_events_notified_up_to( $max_id ) {
		global $wpdb;

		return false !== $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'notified', notified_at = %s WHERE status = 'new' AND id <= %d",
				self::events_table(),
				current_time( 'mysql' ),
				(int) $max_id
			)
		);
	}

	/**
	 * "Seen but unresolved" — the discrepancy against baseline still stands.
	 * Distinct from accept_event(): this never touches the baseline, so the
	 * routine scan can (correctly) keep re-flagging the file if it's still
	 * different next cycle.
	 */
	public static function acknowledge_event( $id ) {
		global $wpdb;

		return false !== $wpdb->update(
			self::events_table(),
			array( 'status' => 'acknowledged' ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * "Resolved, baseline now matches" — only ever called after
	 * Pivofim_Scanner::accept_current_state() has actually updated the baseline
	 * for this file, never on its own.
	 */
	public static function accept_event( $id ) {
		global $wpdb;

		return false !== $wpdb->update(
			self::events_table(),
			array( 'status' => 'accepted' ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	public static function get_events( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status' => '',
				'search' => '',
				'ids'    => array(),
				'limit'  => 20,
				'offset' => 0,
			)
		);

		// $where only ever receives literal fragments made of column names and
		// %s/%d placeholders; every value (and the table identifier, as %i)
		// travels in $params and is bound by the single prepare() below.
		$where  = '1=1';
		$params = array( self::events_table() );

		if ( ! empty( $args['status'] ) ) {
			$where   .= ' AND status = %s';
			$params[] = $args['status'];
		}

		if ( '' !== $args['search'] ) {
			$where   .= ' AND file_path LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		if ( ! empty( $args['ids'] ) ) {
			$ids = array_filter( array_map( 'intval', (array) $args['ids'] ) );

			if ( $ids ) {
				$where   .= ' AND id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
				$params   = array_merge( $params, $ids );
			}
		}

		// id DESC is the tiebreaker: detected_at only has second precision, and a
		// scan batch records many events within one second -- without it, rows
		// sharing a timestamp come back in arbitrary order that can differ
		// between the LIMIT/OFFSET queries for page 1 and page 2.
		$sql      = 'SELECT * FROM %i WHERE ' . $where . ' ORDER BY detected_at DESC, id DESC LIMIT %d OFFSET %d';
		$params[] = (int) $args['limit'];
		$params[] = (int) $args['offset'];

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is assembled only from literal placeholder-only fragments; all values are bound via $params.
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	}

	public static function count_events( array $args = array() ) {
		global $wpdb;

		// Same construction as get_events(): placeholder-only fragments in
		// $where, all values (and the %i table identifier) in $params.
		$where  = '1=1';
		$params = array( self::events_table() );

		if ( ! empty( $args['status'] ) ) {
			$where   .= ' AND status = %s';
			$params[] = $args['status'];
		}

		if ( ! empty( $args['search'] ) ) {
			$where   .= ' AND file_path LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		if ( ! empty( $args['ids'] ) ) {
			$ids = array_filter( array_map( 'intval', (array) $args['ids'] ) );

			if ( $ids ) {
				$where   .= ' AND id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
				$params   = array_merge( $params, $ids );
			}
		}

		$sql = 'SELECT COUNT(*) FROM %i WHERE ' . $where;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is assembled only from literal placeholder-only fragments; all values are bound via $params.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Permanently removes events by id — used only for the "Delete accepted
	 * events" bulk action, which is itself hard-restricted to status =
	 * 'accepted' at the query layer (Pivofim_Admin::ajax_bulk_matching()), never
	 * trusting the ids alone to imply that. Unlike acknowledge/accept, there
	 * is no non-destructive path back from this one.
	 */
	public static function delete_events( array $ids ) {
		global $wpdb;

		$ids = array_filter( array_map( 'intval', $ids ) );

		if ( empty( $ids ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = 'DELETE FROM %i WHERE id IN (' . $placeholders . ')';
		$params       = array_merge( array( self::events_table() ), array_values( $ids ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql holds only the %i identifier and one %d placeholder per id; the ids are bound via $params.
		return (int) $wpdb->query( $wpdb->prepare( $sql, $params ) );
	}
}
