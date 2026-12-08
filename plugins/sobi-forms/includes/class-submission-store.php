<?php
/**
 * Submission persistence layer (insert gated per form; inbox always available).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin tables; dynamic WHERE clauses use prepare() for values; table names from Sobiforms_DB only.

/**
 * CRUD for the sobiforms_submissions custom table.
 */
class Sobiforms_Submission_Store {

	const MAX_NOTE_LENGTH = 2000;
	const SPAM_HAM        = 'ham';
	const SPAM_SPAM       = 'spam';
	const UNREAD_COUNT_TRANSIENT = 'sobiforms_unread_count';
	const UNREAD_COUNT_TTL       = 45;
	const MAX_SOURCE_TITLE       = 255;
	const MAX_SOURCE_PATH        = 2048;

	/**
	 * Register cron hook for async retention purge.
	 */
	public static function init() {
		add_action( 'sobiforms_purge_old', array( __CLASS__, 'run_purge_old' ) );
	}

	/**
	 * Bust cached unread count used for the admin menu badge.
	 */
	public static function bust_unread_count_cache() {
		delete_transient( self::UNREAD_COUNT_TRANSIENT );
	}

	/**
	 * Cached unread count for admin menu badge (short TTL).
	 *
	 * @return int
	 */
	public static function get_cached_unread_count() {
		$cached = get_transient( self::UNREAD_COUNT_TRANSIENT );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$count = self::count_unread();
		set_transient( self::UNREAD_COUNT_TRANSIENT, $count, self::UNREAD_COUNT_TTL );

		return $count;
	}

	/**
	 * Insert a new submission row.
	 *
	 * @param array      $data Submission data.
	 * @param array|null $form Optional hydrated form (avoids extra DB read).
	 * @return int|false
	 */
	public static function insert( $data, $form = null ) {
		$form_id = absint( $data['form_id'] ?? 0 );
		if ( ! $form_id ) {
			return false;
		}

		if ( null === $form ) {
			if ( ! Sobiforms_Form_Repository::form_saves_submissions( $form_id ) ) {
				return false;
			}
		} elseif ( ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			return false;
		}

		global $wpdb;

		$spam_status = self::sanitize_spam_status( $data['spam_status'] ?? self::SPAM_HAM );

		$inserted = $wpdb->insert(
			Sobiforms_DB::table_name(),
			array(
				'form_id'     => absint( $data['form_id'] ?? 0 ),
				'name'        => sanitize_text_field( $data['name'] ?? '' ),
				'email'       => sanitize_email( $data['email'] ?? '' ),
				'message'     => sanitize_textarea_field( $data['message'] ?? '' ),
				'data'        => wp_json_encode( $data['values'] ?? array() ),
				'mail_status' => 'pending',
				'is_read'     => 0,
				'ip_hash'     => $data['ip_hash'] ?? '',
				'spam_status'  => $spam_status,
				'source_title'   => self::sanitize_source_title( $data['source_title'] ?? '' ),
				'source_path'    => self::sanitize_source_path( $data['source_path'] ?? '' ),
				'source_post_id' => absint( $data['source_post_id'] ?? 0 ),
				'status_id'      => Sobiforms_Submission_Statuses::default_status_id(),
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);

		if ( ! $inserted ) {
			return false;
		}

		self::bust_unread_count_cache();
		self::schedule_purge_old( $form_id );

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param int    $id     Row ID.
	 * @param string $status sent|failed.
	 */
	public static function update_mail_status( $id, $status ) {
		if ( ! $id ) {
			return;
		}

		global $wpdb;
		$wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'mail_status' => $status ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Atomically mark a submission webhook as queued (idempotent).
	 *
	 * @param int $id Submission ID.
	 * @return bool True when this request claimed the dispatch slot.
	 */
	public static function mark_webhook_dispatched( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$now   = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET webhook_dispatched_at = %s WHERE id = %d AND webhook_dispatched_at IS NULL",
				$now,
				$id
			)
		);

		return (int) $updated > 0;
	}

	/**
	 * Clear webhook dispatched flag so a failed send can be re-queued.
	 *
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public static function clear_webhook_dispatched( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		global $wpdb;

		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'webhook_dispatched_at' => null ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Decode automation_dispatches JSON map from a submission row.
	 *
	 * @param array $row Hydrated submission row.
	 * @return array<string, string>
	 */
	public static function get_automation_dispatches( $row ) {
		$raw = isset( $row['automation_dispatches'] ) ? $row['automation_dispatches'] : '';
		if ( is_array( $raw ) ) {
			return $raw;
		}

		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Whether an automation was already dispatched for this submission.
	 *
	 * @param array  $row           Hydrated submission row.
	 * @param string $automation_id Automation ID.
	 * @return bool
	 */
	public static function is_automation_dispatched( $row, $automation_id ) {
		$automation_id = sanitize_key( (string) $automation_id );
		if ( '' === $automation_id ) {
			return false;
		}

		$map = self::get_automation_dispatches( $row );
		if ( isset( $map[ $automation_id ] ) && '' !== (string) $map[ $automation_id ] ) {
			return true;
		}

		// Legacy fallback before per-automation map existed (single webhook only).
		if ( empty( $map ) && ! empty( $row['webhook_dispatched_at'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Atomically mark an automation as dispatched for a submission.
	 *
	 * @param int    $id            Submission ID.
	 * @param string $automation_id Automation ID.
	 * @return bool True when this request claimed the dispatch slot.
	 */
	public static function mark_automation_dispatched( $id, $automation_id ) {
		$id            = absint( $id );
		$automation_id = sanitize_key( (string) $automation_id );
		if ( ! $id || '' === $automation_id ) {
			return false;
		}

		$row = self::get_by_id( $id );
		if ( ! $row ) {
			return false;
		}

		if ( self::is_automation_dispatched( $row, $automation_id ) ) {
			return false;
		}

		$map = self::get_automation_dispatches( $row );
		$map[ $automation_id ] = gmdate( 'c' );

		global $wpdb;

		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array(
				'automation_dispatches' => wp_json_encode( $map ),
				'webhook_dispatched_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return false !== $updated && (int) $updated > 0;
	}

	/**
	 * Clear automation dispatch claim(s) after a failed send.
	 *
	 * @param int         $id            Submission ID.
	 * @param string|null $automation_id Specific automation ID, or all when null.
	 * @return bool
	 */
	public static function clear_automation_dispatched( $id, $automation_id = null ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		$row = self::get_by_id( $id );
		if ( ! $row ) {
			return false;
		}

		$map = self::get_automation_dispatches( $row );

		if ( null === $automation_id ) {
			$map = array();
		} else {
			$automation_id = sanitize_key( (string) $automation_id );
			unset( $map[ $automation_id ] );
		}

		global $wpdb;

		$payload = empty( $map ) ? null : wp_json_encode( $map );

		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array(
				'automation_dispatches' => $payload,
				'webhook_dispatched_at' => empty( $map ) ? null : ( $row['webhook_dispatched_at'] ?? current_time( 'mysql' ) ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Replace stored field values JSON for a submission.
	 *
	 * @param int   $id     Submission ID.
	 * @param array $values Field values map.
	 * @return bool
	 */
	public static function update_values( $id, $values ) {
		if ( ! $id || ! is_array( $values ) ) {
			return false;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'data' => wp_json_encode( $values ) ),
			array( 'id' => absint( $id ) ),
			array( '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * @param int    $form_id      Filter by form (0 = all).
	 * @param int    $limit        Max rows.
	 * @param string $search       Optional search on submission content or form title.
	 * @param bool   $unread_only   Only unread rows.
	 * @param bool   $starred_only  Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @return array
	 */
	public static function get_all( $form_id = 0, $limit = 100, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $offset = 0, $read_only = false, $not_starred_only = false ) {
		return self::get_list( $form_id, $limit, $search, $unread_only, $starred_only, $spam_only, $offset, $read_only, $not_starred_only, false, 0, true );
	}

	/**
	 * List submissions for inbox (light rows without data longtext by default).
	 *
	 * @param int    $form_id          Filter by form (0 = all).
	 * @param int    $limit            Max rows.
	 * @param string $search           Optional search on submission content or form title.
	 * @param bool   $unread_only      Only unread rows.
	 * @param bool   $starred_only     Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param int    $offset           Pagination offset.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @param bool   $trashed_only     Only trashed rows.
	 * @param int    $tag_id           Filter by tag (0 = all).
	 * @param bool   $include_data     Include full data longtext (detail views).
	 * @return array
	 */
	public static function get_list( $form_id = 0, $limit = 100, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $offset = 0, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $include_data = false, $status_filter = '', $form_ids = null ) {
		global $wpdb;
		$table  = Sobiforms_DB::table_name();
		$limit  = absint( $limit );
		$offset = absint( $offset );
		$parts  = self::list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only, $read_only, $not_starred_only, $trashed_only, $tag_id, $status_filter, $form_ids );

		$columns = $include_data
			? 's.*'
			: 's.id, s.form_id, s.name, s.email, s.message, s.is_read, s.is_starred, s.spam_status, s.mail_status, s.created_at, s.trashed_at, s.status_id';

		$sql = "SELECT {$columns} FROM {$table} s{$parts['join']}";
		if ( ! empty( $parts['where'] ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $parts['where'] );
		}
		$sql     .= ' ORDER BY s.created_at DESC LIMIT %d OFFSET %d';
		$args     = array_merge( $parts['args'], array( $limit, $offset ) );

		$hydrate = $include_data ? 'hydrate_row' : 'hydrate_list_row';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_map( array( __CLASS__, $hydrate ), $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A ) );
	}

	/**
	 * Inbox tab counts + current filter total in one aggregate query.
	 *
	 * @param int    $form_id          Filter by form (0 = all).
	 * @param string $search           Optional search.
	 * @param bool   $unread_only      Current list: unread only.
	 * @param bool   $starred_only     Current list: starred only.
	 * @param bool   $spam_only        Current list: spam only.
	 * @param bool   $read_only        Current list: read only.
	 * @param bool   $not_starred_only Current list: not starred only.
	 * @param bool   $trashed_only     Current list: trashed only.
	 * @param int    $tag_id           Filter by tag (0 = all).
	 * @return array{items_total: int, count_all: int, count_unread: int, count_read: int, count_starred: int, count_spam: int, count_trashed: int, total_submissions: int}
	 */
	public static function get_inbox_counts( $form_id = 0, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '', $form_ids = null ) {
		global $wpdb;

		$table       = Sobiforms_DB::table_name();
		$forms_table = Sobiforms_DB::forms_table_name();
		$form_id     = absint( $form_id );
		$search      = sanitize_text_field( $search );
		$join        = '';
		$where       = array();
		$args        = array();

		if ( '' !== $search ) {
			$search_parts = self::inbox_search_where_parts( $forms_table, $search );
			$join         = $search_parts['join'];
			$where[]      = $search_parts['where'];
			$args         = array_merge( $args, $search_parts['args'] );
		}

		$tag_filter = self::tag_filter_where_parts( $tag_id );
		if ( ! empty( $tag_filter['where'] ) ) {
			$where[] = $tag_filter['where'];
			$args    = array_merge( $args, $tag_filter['args'] );
		}

		$status_parts = self::status_filter_where_parts( $status_filter );
		if ( ! empty( $status_parts['where'] ) ) {
			$where[] = $status_parts['where'];
			$args    = array_merge( $args, $status_parts['args'] );
		}

		$form_parts = self::form_filter_where_parts( $form_id, $form_ids );
		$where      = array_merge( $where, $form_parts['where'] );
		$args       = array_merge( $args, $form_parts['args'] );

		$where_sql = ! empty( $where ) ? ' WHERE ' . implode( ' AND ', $where ) : '';
		$spam      = self::SPAM_SPAM;

		$sql = "SELECT
			SUM( CASE WHEN s.trashed_at IS NULL AND s.spam_status != %s THEN 1 ELSE 0 END ) AS count_all,
			SUM( CASE WHEN s.trashed_at IS NULL AND s.spam_status != %s AND s.is_read = 0 THEN 1 ELSE 0 END ) AS count_unread,
			SUM( CASE WHEN s.trashed_at IS NULL AND s.spam_status != %s AND s.is_starred = 1 THEN 1 ELSE 0 END ) AS count_starred,
			SUM( CASE WHEN s.trashed_at IS NULL AND s.spam_status = %s THEN 1 ELSE 0 END ) AS count_spam,
			SUM( CASE WHEN s.trashed_at IS NULL AND s.spam_status != %s AND s.is_read = 1 THEN 1 ELSE 0 END ) AS count_read,
			SUM( CASE WHEN s.trashed_at IS NULL AND s.spam_status != %s AND s.is_starred = 0 THEN 1 ELSE 0 END ) AS count_not_starred,
			SUM( CASE WHEN s.trashed_at IS NOT NULL THEN 1 ELSE 0 END ) AS count_trashed
			FROM {$table} s{$join}{$where_sql}";

		$prepare_args = array_merge( array( $spam, $spam, $spam, $spam, $spam, $spam ), $args );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( $sql, ...$prepare_args ), ARRAY_A );

		$count_all         = (int) ( $row['count_all'] ?? 0 );
		$count_unread      = (int) ( $row['count_unread'] ?? 0 );
		$count_starred     = (int) ( $row['count_starred'] ?? 0 );
		$count_spam        = (int) ( $row['count_spam'] ?? 0 );
		$count_read        = (int) ( $row['count_read'] ?? 0 );
		$count_not_starred = (int) ( $row['count_not_starred'] ?? 0 );
		$count_trashed     = (int) ( $row['count_trashed'] ?? 0 );

		if ( $trashed_only ) {
			$items_total = $count_trashed;
		} elseif ( $spam_only ) {
			$items_total = $count_spam;
		} elseif ( $unread_only ) {
			$items_total = $count_unread;
		} elseif ( $starred_only ) {
			$items_total = $count_starred;
		} elseif ( $read_only ) {
			$items_total = $count_read;
		} elseif ( $not_starred_only ) {
			$items_total = $count_not_starred;
		} else {
			$items_total = $count_all;
		}

		$total_submissions = ( 0 === $form_id && '' === $search )
			? $count_all
			: self::count_filtered( 0, '', false, false, false );

		return array(
			'items_total'       => $items_total,
			'count_all'         => $count_all,
			'count_unread'      => $count_unread,
			'count_read'        => $count_read,
			'count_starred'     => $count_starred,
			'count_spam'        => $count_spam,
			'count_trashed'     => $count_trashed,
			'total_submissions' => $total_submissions,
		);
	}

	/**
	 * Count submissions matching list filters (no row limit).
	 *
	 * @param int    $form_id      Filter by form (0 = all).
	 * @param string $search       Optional search.
	 * @param bool   $unread_only  Only unread rows.
	 * @param bool   $starred_only Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @return int
	 */
	public static function count_filtered( $form_id = 0, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '' ) {
		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$parts = self::list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only, $read_only, $not_starred_only, $trashed_only, $tag_id, $status_filter );

		$sql = "SELECT COUNT(*) FROM {$table} s{$parts['join']}";
		if ( ! empty( $parts['where'] ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $parts['where'] );
		}

		if ( empty( $parts['args'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return (int) $wpdb->get_var( $sql );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$parts['args'] ) );
	}

	/**
	 * Cursor-based export chunk (ascending id) for large CSV generation.
	 *
	 * @param int                  $form_id      Required form ID.
	 * @param array<string, mixed> $filter_state Normalized inbox filter state.
	 * @param int                  $after_id     Last processed submission id (0 = start).
	 * @param int                  $limit        Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_export_chunk( $form_id, $filter_state, $after_id = 0, $limit = 100 ) {
		global $wpdb;

		$form_id  = absint( $form_id );
		$after_id = absint( $after_id );
		$limit    = max( 1, min( 500, absint( $limit ) ) );

		if ( ! $form_id || ! is_array( $filter_state ) ) {
			return array();
		}

		$table = Sobiforms_DB::table_name();
		$parts = self::list_query_parts(
			$form_id,
			$filter_state['search'] ?? '',
			! empty( $filter_state['unread_only'] ),
			! empty( $filter_state['starred_only'] ),
			! empty( $filter_state['spam_only'] ),
			! empty( $filter_state['read_only'] ),
			! empty( $filter_state['not_starred_only'] ),
			! empty( $filter_state['trashed_only'] ),
			absint( $filter_state['tag_id'] ?? 0 ),
			(string) ( $filter_state['status_filter'] ?? '' )
		);

		$where = $parts['where'];
		$args  = $parts['args'];

		if ( $after_id > 0 ) {
			$where[] = 's.id > %d';
			$args[]  = $after_id;
		}

		$sql = "SELECT s.* FROM {$table} s{$parts['join']}";
		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where );
		}
		$sql   .= ' ORDER BY s.id ASC LIMIT %d';
		$args[] = $limit;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );

		return array_map( array( __CLASS__, 'hydrate_row' ), $rows );
	}

	/**
	 * Shared JOIN/WHERE fragments for submission list queries.
	 *
	 * @param int    $form_id      Filter by form (0 = all).
	 * @param string $search       Optional search.
	 * @param bool   $unread_only  Only unread rows.
	 * @param bool   $starred_only Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @param bool   $trashed_only     Only trashed rows.
	 * @return array{join: string, where: string[], args: array}
	 */
	/**
	 * Shared inbox search SQL (column LIKE + timeline note EXISTS).
	 *
	 * @param string $forms_table Forms table name.
	 * @param string $search      Search term.
	 * @return array{join: string, where: string, args: array<int, mixed>}
	 */
	private static function inbox_search_where_parts( $forms_table, $search ) {
		global $wpdb;

		$like              = '%' . $wpdb->esc_like( sanitize_text_field( $search ) ) . '%';
		$timeline_table    = Sobiforms_DB::timeline_table_name();
		$assignments_table = Sobiforms_DB::tag_assignments_table_name();
		$tags_table        = Sobiforms_DB::tags_table_name();

		return array(
			'join'  => " LEFT JOIN {$forms_table} f ON f.id = s.form_id ",
			'where' => '(s.name LIKE %s OR s.email LIKE %s OR s.message LIKE %s OR s.data LIKE %s OR s.mail_status LIKE %s OR s.admin_note LIKE %s OR f.title LIKE %s OR EXISTS (SELECT 1 FROM ' . $timeline_table . ' tl WHERE tl.submission_id = s.id AND tl.event_type = %s AND tl.payload LIKE %s) OR EXISTS (SELECT 1 FROM ' . $assignments_table . ' sta INNER JOIN ' . $tags_table . ' st ON st.id = sta.tag_id WHERE sta.submission_id = s.id AND st.name LIKE %s))',
			'args'  => array(
				$like,
				$like,
				$like,
				$like,
				$like,
				$like,
				$like,
				Sobiforms_Submission_Timeline::EVENT_NOTE,
				$like,
				$like,
			),
		);
	}

	/**
	 * EXISTS filter for a single tag ID.
	 *
	 * @param int $tag_id Tag ID.
	 * @return array{where: string, args: array<int, mixed>}
	 */
	private static function tag_filter_where_parts( $tag_id ) {
		$tag_id = absint( $tag_id );
		if ( ! $tag_id ) {
			return array(
				'where' => '',
				'args'  => array(),
			);
		}

		$assignments_table = Sobiforms_DB::tag_assignments_table_name();

		return array(
			'where' => 'EXISTS (SELECT 1 FROM ' . $assignments_table . ' sta WHERE sta.submission_id = s.id AND sta.tag_id = %d)',
			'args'  => array( $tag_id ),
		);
	}

	/**
	 * @param string $status_filter Status ID.
	 * @return array{where: string, args: array<int, mixed>}
	 */
	private static function status_filter_where_parts( $status_filter ) {
		$status_filter = Sobiforms_Submission_Statuses::parse_filter( $status_filter );
		if ( '' === $status_filter ) {
			return array(
				'where' => '',
				'args'  => array(),
			);
		}

		return array(
			'where' => 's.status_id = %d',
			'args'  => array( absint( $status_filter ) ),
		);
	}

	private static function list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '', $form_ids = null ) {
		global $wpdb;

		$forms_table = Sobiforms_DB::forms_table_name();
		$form_id     = absint( $form_id );
		$search      = sanitize_text_field( $search );
		$join        = '';
		$where       = array();
		$args        = array();

		if ( '' !== $search ) {
			$search_parts = self::inbox_search_where_parts( $forms_table, $search );
			$join         = $search_parts['join'];
			$where[]      = $search_parts['where'];
			$args         = array_merge( $args, $search_parts['args'] );
		}

		if ( $unread_only ) {
			$where[] = 's.is_read = 0';
		}

		if ( $read_only ) {
			$where[] = 's.is_read = 1';
		}

		if ( $starred_only ) {
			$where[] = 's.is_starred = 1';
		}

		if ( $not_starred_only ) {
			$where[] = 's.is_starred = 0';
		}

		if ( $trashed_only ) {
			$where[] = 's.trashed_at IS NOT NULL';
		} else {
			$where[] = 's.trashed_at IS NULL';

			if ( $spam_only ) {
				$where[] = 's.spam_status = %s';
				$args[]  = self::SPAM_SPAM;
			} else {
				$where[] = 's.spam_status != %s';
				$args[]  = self::SPAM_SPAM;
			}
		}

		$form_parts = self::form_filter_where_parts( $form_id, $form_ids );
		$where      = array_merge( $where, $form_parts['where'] );
		$args       = array_merge( $args, $form_parts['args'] );

		$tag_filter = self::tag_filter_where_parts( $tag_id );
		if ( ! empty( $tag_filter['where'] ) ) {
			$where[] = $tag_filter['where'];
			$args    = array_merge( $args, $tag_filter['args'] );
		}

		$status_parts = self::status_filter_where_parts( $status_filter );
		if ( ! empty( $status_parts['where'] ) ) {
			$where[] = $status_parts['where'];
			$args    = array_merge( $args, $status_parts['args'] );
		}

		return array(
			'join'  => $join,
			'where' => $where,
			'args'  => $args,
		);
	}

	/**
	 * Form ACL / filter WHERE fragments.
	 *
	 * @param int             $form_id  Single form filter (0 = none).
	 * @param array<int>|null $form_ids Allowed form IDs (null = unrestricted).
	 * @return array{where: array<int, string>, args: array<int, mixed>}
	 */
	private static function form_filter_where_parts( $form_id, $form_ids = null ) {
		$form_id = absint( $form_id );

		if ( is_array( $form_ids ) ) {
			$form_ids = array_values( array_unique( array_filter( array_map( 'absint', $form_ids ) ) ) );
			if ( empty( $form_ids ) ) {
				return array(
					'where' => array( '1=0' ),
					'args'  => array(),
				);
			}
			if ( $form_id ) {
				if ( ! in_array( $form_id, $form_ids, true ) ) {
					return array(
						'where' => array( '1=0' ),
						'args'  => array(),
					);
				}
				return array(
					'where' => array( 's.form_id = %d' ),
					'args'  => array( $form_id ),
				);
			}
			$placeholders = implode( ',', array_fill( 0, count( $form_ids ), '%d' ) );
			return array(
				'where' => array( "s.form_id IN ({$placeholders})" ),
				'args'  => $form_ids,
			);
		}

		if ( $form_id ) {
			return array(
				'where' => array( 's.form_id = %d' ),
				'args'  => array( $form_id ),
			);
		}

		return array(
			'where' => array(),
			'args'  => array(),
		);
	}

	/**
	 * Whether a submission ID matches the current inbox filters.
	 *
	 * @param int             $id               Submission ID.
	 * @param int             $form_id          Form filter.
	 * @param string          $search           Search string.
	 * @param bool            $unread_only      Unread filter.
	 * @param bool            $starred_only     Starred filter.
	 * @param bool            $spam_only        Spam filter.
	 * @param bool            $read_only        Read filter.
	 * @param bool            $not_starred_only Not starred filter.
	 * @param bool            $trashed_only     Trash filter.
	 * @param int             $tag_id           Tag filter.
	 * @param string          $status_filter    Status filter (status id).
	 * @param array<int>|null $form_ids         ACL form IDs (null = unrestricted).
	 * @return bool
	 */
	public static function id_matches_inbox_filters( $id, $form_id = 0, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '', $form_ids = null ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$parts = self::list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only, $read_only, $not_starred_only, $trashed_only, $tag_id, $status_filter, $form_ids );

		$where_sql = 's.id = %d';
		$args      = array( $id );
		if ( ! empty( $parts['where'] ) ) {
			$where_sql .= ' AND ' . implode( ' AND ', $parts['where'] );
			$args       = array_merge( $args, $parts['args'] );
		}

		$join = isset( $parts['join'] ) ? (string) $parts['join'] : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic WHERE from list_query_parts.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} s {$join} WHERE {$where_sql} LIMIT 1", $args ) );

		return null !== $found;
	}

	/**
	 * Get a single submission by ID.
	 *
	 * @param int $id Submission ID.
	 * @return array|null
	 */
	public static function get_by_id( $id ) {
		if ( ! $id ) {
			return null;
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ),
			ARRAY_A
		);

		return $row ? self::hydrate_row( $row ) : null;
	}

	/**
	 * Toggle starred flag on a submission.
	 *
	 * @param int $id Submission ID.
	 * @return int|false New is_starred value (0|1), or false on failure.
	 */
	public static function toggle_starred( $id ) {
		$row = self::get_by_id( $id );
		if ( ! $row ) {
			return false;
		}

		global $wpdb;
		$new = $row['is_starred'] ? 0 : 1;

		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'is_starred' => $new ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		return false !== $updated ? $new : false;
	}

	/**
	 * Format a stored field value for admin display.
	 *
	 * @param array $item Field item with type and value keys.
	 * @return string
	 */
	public static function format_field_display( $item ) {
		$type  = $item['type'] ?? 'text';
		$value = $item['value'] ?? '';

		if ( 'file' === $type ) {
			return (string) ( $item['original_name'] ?? '' );
		}

		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $part ) {
				$part = (string) $part;
				if ( '' !== $part ) {
					$parts[] = $part;
				}
			}
			return implode( ' • ', $parts );
		}

		if ( 'checkbox' === $type && ! is_array( $value ) ) {
			return $value ? __( 'Yes', 'sobi-forms' ) : __( 'No', 'sobi-forms' );
		}

		return (string) $value;
	}

	/**
	 * List values for multi-select fields (e.g. checkbox group).
	 *
	 * @param array $item Field item with type and value keys.
	 * @return string[]
	 */
	public static function format_field_display_list( $item ) {
		$value = $item['value'] ?? '';

		if ( ! is_array( $value ) ) {
			return array();
		}

		$parts = array();
		foreach ( $value as $part ) {
			$part = (string) $part;
			if ( '' !== $part ) {
				$parts[] = $part;
			}
		}

		return $parts;
	}

	/**
	 * Checkbox rows for inbox detail — every option with checked state.
	 *
	 * Uses the current form field definition when available; orphaned submitted
	 * labels (removed/renamed options) are appended as checked rows.
	 *
	 * @param array      $item       Stored field value item.
	 * @param array|null $form_field Form field definition at read time.
	 * @return array<int, array{label: string, checked: bool}>
	 */
	public static function format_checkbox_inbox_options( $item, $form_field = null ) {
		$selected        = self::format_field_display_list( $item );
		$selected_lookup = array_fill_keys( $selected, true );
		$rows            = array();

		if ( is_array( $form_field ) && 'checkbox' === ( $form_field['type'] ?? '' ) ) {
			$form_field   = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $form_field ) )[0];
			$form_options = isset( $form_field['options'] ) && is_array( $form_field['options'] )
				? $form_field['options']
				: array();

			foreach ( $form_options as $option_label ) {
				$plain = Sobiforms_Form_Repository::strip_linked_text_plain( (string) $option_label );
				if ( '' === $plain ) {
					continue;
				}

				$rows[] = array(
					'label'   => $plain,
					'checked' => ! empty( $selected_lookup[ $plain ] ),
				);
				unset( $selected_lookup[ $plain ] );
			}
		}

		foreach ( array_keys( $selected_lookup ) as $orphan_label ) {
			$rows[] = array(
				'label'   => $orphan_label,
				'checked' => true,
			);
		}

		if ( ! empty( $rows ) ) {
			return $rows;
		}

		$value = $item['value'] ?? '';
		if ( is_array( $value ) ) {
			return $rows;
		}

		$label = '';
		if ( is_array( $form_field ) && ! empty( $form_field['options'][0] ) ) {
			$label = Sobiforms_Form_Repository::strip_linked_text_plain( (string) $form_field['options'][0] );
		}
		if ( '' === $label ) {
			$label = Sobiforms_Form_Repository::strip_linked_text_plain( (string) ( $item['label'] ?? '' ) );
		}
		if ( '' === $label ) {
			$label = __( 'Checkbox', 'sobi-forms' );
		}

		$checked = false;
		if ( is_bool( $value ) ) {
			$checked = $value;
		} elseif ( is_numeric( $value ) || is_string( $value ) ) {
			$str     = (string) $value;
			$checked = '' !== $str && '0' !== $str && 'false' !== strtolower( $str );
		}

		return array(
			array(
				'label'   => $label,
				'checked' => $checked,
			),
		);
	}

	/**
	 * @param int $form_id Filter by form (0 = all).
	 * @return int
	 */
	public static function count_unread( $form_id = 0, $search = '' ) {
		return self::count_filtered( $form_id, $search, true, false, false );
	}

	/**
	 * @param string $status Spam status slug.
	 * @return string
	 */
	public static function sanitize_spam_status( $status ) {
		return self::SPAM_SPAM === $status ? self::SPAM_SPAM : self::SPAM_HAM;
	}

	/**
	 * @param int    $id     Submission ID.
	 * @param string $status ham|spam.
	 * @return bool
	 */
	public static function update_spam_status( $id, $status ) {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'spam_status' => self::sanitize_spam_status( $status ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * @param array $row Submission row.
	 * @return bool
	 */
	public static function is_spam( $row ) {
		return is_array( $row ) && self::SPAM_SPAM === ( $row['spam_status'] ?? self::SPAM_HAM );
	}

	/**
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public static function mark_read( $id ) {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'is_read' => 1 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		if ( false !== $updated && $updated > 0 ) {
			self::bust_unread_count_cache();
		}

		return false !== $updated && $updated > 0;
	}

	/**
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public static function mark_unread( $id ) {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'is_read' => 0 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		if ( false !== $updated && $updated > 0 ) {
			self::bust_unread_count_cache();
		}

		return false !== $updated && $updated > 0;
	}

	/**
	 * @param int  $id       Submission ID.
	 * @param bool $starred  Starred state.
	 * @return bool
	 */
	public static function set_starred( $id, $starred ) {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$updated = $wpdb->update(
			Sobiforms_DB::table_name(),
			array( 'is_starred' => $starred ? 1 : 0 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Mark submissions matching list filters as read.
	 *
	 * @param int    $form_id          Filter by form (0 = all).
	 * @param string $search           Optional search.
	 * @param bool   $unread_only      Only unread rows.
	 * @param bool   $starred_only     Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @return int Rows updated.
	 */
	public static function mark_filtered_read( $form_id = 0, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '' ) {
		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$parts = self::list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only, $read_only, $not_starred_only, $trashed_only, $tag_id, $status_filter );
		$where = array_merge( $parts['where'], array( 's.is_read = 0' ) );

		$sql = "UPDATE {$table} s{$parts['join']} SET s.is_read = 1 WHERE " . implode( ' AND ', $where );

		if ( empty( $parts['args'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$updated = (int) $wpdb->query( $sql );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$updated = (int) $wpdb->query( $wpdb->prepare( $sql, ...$parts['args'] ) );
		}

		if ( $updated > 0 ) {
			self::bust_unread_count_cache();
		}

		return $updated;
	}

	/**
	 * Soft-trash submissions matching list filters.
	 *
	 * @param int    $form_id          Filter by form (0 = all).
	 * @param string $search           Optional search.
	 * @param bool   $unread_only      Only unread rows.
	 * @param bool   $starred_only     Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @param bool   $trashed_only     Only trashed rows.
	 * @return int Rows trashed.
	 */
	public static function trash_filtered( $form_id = 0, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '' ) {
		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$parts = self::list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only, $read_only, $not_starred_only, $trashed_only, $tag_id, $status_filter );
		$where = array_merge( $parts['where'], array( 's.trashed_at IS NULL' ) );

		$sql = "UPDATE {$table} s{$parts['join']} SET s.trashed_at = %s WHERE " . implode( ' AND ', $where );
		$args = array_merge( array( current_time( 'mysql' ) ), $parts['args'] );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$updated = (int) $wpdb->query( $wpdb->prepare( $sql, ...$args ) );

		if ( $updated > 0 ) {
			self::bust_unread_count_cache();
		}

		return $updated;
	}

	/**
	 * Delete submissions matching list filters (permanent).
	 *
	 * @param int    $form_id          Filter by form (0 = all).
	 * @param string $search           Optional search.
	 * @param bool   $unread_only      Only unread rows.
	 * @param bool   $starred_only     Only starred rows.
	 * @param bool   $spam_only        Only spam rows.
	 * @param bool   $read_only        Only read rows.
	 * @param bool   $not_starred_only Only not-starred rows.
	 * @return int Rows deleted.
	 */
	public static function purge_filtered( $form_id = 0, $search = '', $unread_only = false, $starred_only = false, $spam_only = false, $read_only = false, $not_starred_only = false, $trashed_only = false, $tag_id = 0, $status_filter = '' ) {
		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$parts = self::list_query_parts( $form_id, $search, $unread_only, $starred_only, $spam_only, $read_only, $not_starred_only, $trashed_only, $tag_id, $status_filter );

		$select_sql = "SELECT s.data FROM {$table} s{$parts['join']}";
		if ( ! empty( $parts['where'] ) ) {
			$select_sql .= ' WHERE ' . implode( ' AND ', $parts['where'] );
		}

		if ( empty( $parts['args'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_col( $select_sql );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_col( $wpdb->prepare( $select_sql, ...$parts['args'] ) );
		}

		foreach ( $rows as $data_json ) {
			$values = json_decode( (string) $data_json, true );
			if ( is_array( $values ) ) {
				Sobiforms_File_Upload::delete_files_from_values( $values );
			}
		}

		$sql = "DELETE s FROM {$table} s{$parts['join']}";
		if ( ! empty( $parts['where'] ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $parts['where'] );
		}

		if ( empty( $parts['args'] ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$deleted = (int) $wpdb->query( $sql );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$deleted = (int) $wpdb->query( $wpdb->prepare( $sql, ...$parts['args'] ) );
		}

		if ( $deleted > 0 ) {
			self::bust_unread_count_cache();
		}

		return $deleted;
	}

	/**
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public static function trash( $id ) {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET trashed_at = %s WHERE id = %d AND trashed_at IS NULL",
				current_time( 'mysql' ),
				absint( $id )
			)
		);

		if ( false !== $updated && $updated > 0 ) {
			self::bust_unread_count_cache();
			return true;
		}

		return false;
	}

	/**
	 * Map submission IDs that have at least one stored file upload.
	 *
	 * @param array<int> $ids Submission IDs.
	 * @return array<int, true> ID => true for rows with attachments.
	 */
	public static function map_ids_with_attachments( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		global $wpdb;
		$table       = Sobiforms_DB::table_name();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table from Sobiforms_DB; placeholders built from count.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, data FROM {$table} WHERE id IN ({$placeholders})",
				...$ids
			),
			ARRAY_A
		);

		$map = array();
		foreach ( (array) $rows as $row ) {
			$id     = (int) ( $row['id'] ?? 0 );
			$values = json_decode( (string) ( $row['data'] ?? '' ), true );
			if ( $id && Sobiforms_File_Upload::values_have_attachment( $values ) ) {
				$map[ $id ] = true;
			}
		}

		return $map;
	}

	/**
	 * @param array $ids Submission IDs.
	 * @return array<int> IDs that were trashed.
	 */
	public static function trash_ids( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$trashed = array();
		foreach ( $ids as $id ) {
			if ( self::trash( $id ) ) {
				$trashed[] = $id;
			}
		}

		return $trashed;
	}

	/**
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public static function restore( $id ) {
		if ( ! $id ) {
			return false;
		}

		global $wpdb;
		$table   = Sobiforms_DB::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from Sobiforms_DB only.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET trashed_at = NULL WHERE id = %d AND trashed_at IS NOT NULL",
				absint( $id )
			)
		);

		return false !== $updated && $updated > 0;
	}

	/**
	 * @param array $ids Submission IDs.
	 * @return int Rows restored.
	 */
	public static function restore_ids( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}

		$restored = 0;
		foreach ( $ids as $id ) {
			if ( self::restore( $id ) ) {
				++$restored;
			}
		}

		return $restored;
	}

	/**
	 * Whether a hydrated submission row matches an email for privacy tools (#070).
	 *
	 * Checks the legacy `email` column and any email-type field value in `values`.
	 *
	 * @param array  $row   Hydrated submission row.
	 * @param string $email Email address (already sanitized preferred).
	 * @return bool
	 */
	public static function row_matches_email( array $row, $email ) {
		$email = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}

		$column = strtolower( sanitize_email( (string) ( $row['email'] ?? '' ) ) );
		if ( $column && $column === $email ) {
			return true;
		}

		$values = is_array( $row['values'] ?? null ) ? $row['values'] : array();
		foreach ( $values as $item ) {
			if ( ! is_array( $item ) || 'email' !== ( $item['type'] ?? '' ) ) {
				continue;
			}
			$field_email = strtolower( sanitize_email( (string) ( $item['value'] ?? '' ) ) );
			if ( $field_email && $field_email === $email ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Submission IDs matching an email for privacy export/erase (ordered ascending).
	 *
	 * @param string $email Email address.
	 * @return int[]
	 */
	public static function get_ids_matching_email( $email ) {
		$email = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return array();
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();
		$like  = '%' . $wpdb->esc_like( $email ) . '%';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$candidate_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE email = %s OR data LIKE %s ORDER BY id ASC",
				$email,
				$like
			)
		);

		if ( empty( $candidate_ids ) ) {
			return array();
		}

		$matched = array();
		foreach ( $candidate_ids as $id ) {
			$row = self::get_by_id( (int) $id );
			if ( $row && self::row_matches_email( $row, $email ) ) {
				$matched[] = (int) $id;
			}
		}

		return $matched;
	}

	/**
	 * Delete related timeline events and tag assignments for submission IDs.
	 *
	 * @param int[] $ids Submission IDs.
	 */
	private static function delete_related_rows( array $ids ) {
		if ( empty( $ids ) ) {
			return;
		}

		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		$timeline = Sobiforms_DB::timeline_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$timeline} WHERE submission_id IN ({$placeholders})", ...$ids ) );

		$assignments = Sobiforms_DB::tag_assignments_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$assignments} WHERE submission_id IN ({$placeholders})", ...$ids ) );
	}

	/**
	 * @param array $ids Submission IDs.
	 * @return int Rows deleted.
	 */
	public static function delete_ids( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}

		foreach ( $ids as $id ) {
			$row = self::get_by_id( $id );
			if ( $row ) {
				Sobiforms_File_Upload::delete_files_from_values( $row['values'] );
			}
		}

		self::delete_related_rows( $ids );

		global $wpdb;
		$table        = Sobiforms_DB::table_name();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = "DELETE FROM {$table} WHERE id IN ({$placeholders})";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$deleted = (int) $wpdb->query( $wpdb->prepare( $sql, ...$ids ) );

		if ( $deleted > 0 ) {
			self::bust_unread_count_cache();
		}

		return $deleted;
	}

	/**
	 * @param int $form_id Filter by form (0 = all).
	 * @return int Rows updated.
	 */
	public static function mark_all_read( $form_id = 0 ) {
		global $wpdb;
		$table   = Sobiforms_DB::table_name();
		$form_id = absint( $form_id );

		if ( $form_id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$updated = (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET is_read = 1 WHERE is_read = 0 AND spam_status != %s AND form_id = %d",
					self::SPAM_SPAM,
					$form_id
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$updated = (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET is_read = 1 WHERE is_read = 0 AND spam_status != %s",
					self::SPAM_SPAM
				)
			);
		}

		if ( $updated > 0 ) {
			self::bust_unread_count_cache();
		}

		return $updated;
	}

	/**
	 * @param int    $id   Submission ID.
	 * @param string $note Admin note text.
	 * @return bool
	 */
	public static function update_note( $id, $note ) {
		if ( ! $id ) {
			return false;
		}

		return Sobiforms_Submission_Timeline::upsert_free_note( $id, $note );
	}

	/**
	 * @return int
	 */
	public static function count_failed() {
		global $wpdb;
		$table = Sobiforms_DB::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} WHERE mail_status = 'failed'"
		);
	}

	/**
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		if ( ! $id ) {
			return false;
		}

		return self::delete_ids( array( $id ) ) > 0;
	}

	/**
	 * @return int
	 */
	public static function purge_all() {
		global $wpdb;
		$table = Sobiforms_DB::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$table}" );
	}

	/**
	 * Delete submissions older than this form's retention period.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function run_purge_old( $form_id ) {
		self::maybe_purge_old( absint( $form_id ) );
	}

	/**
	 * Schedule async retention purge (debounced per form).
	 *
	 * @param int $form_id Form ID.
	 */
	public static function schedule_purge_old( $form_id ) {
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return;
		}

		if ( wp_next_scheduled( 'sobiforms_purge_old', array( $form_id ) ) ) {
			return;
		}

		wp_schedule_single_event( time() + 60, 'sobiforms_purge_old', array( $form_id ) );
	}

	/**
	 * Delete submissions older than this form's retention period.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function maybe_purge_old( $form_id ) {
		$form = Sobiforms_Form_Repository::get_by_id( absint( $form_id ) );
		if ( ! $form || ! Sobiforms_Form_Repository::form_saves_submissions( $form ) ) {
			return;
		}

		$days = (int) ( $form['retention_days'] ?? Sobiforms_Form_Repository::DEFAULT_RETENTION_DAYS );
		if ( $days <= 0 ) {
			return;
		}

		global $wpdb;
		$table = Sobiforms_DB::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE form_id = %d AND created_at < DATE_SUB( %s, INTERVAL %d DAY )",
				absint( $form_id ),
				current_time( 'mysql' ),
				$days
			)
		);
	}

	private static function hydrate_list_row( $row ) {
		$row['id']          = (int) $row['id'];
		$row['form_id']     = (int) $row['form_id'];
		$row['is_read']     = (int) ( $row['is_read'] ?? 0 );
		$row['is_starred']  = (int) ( $row['is_starred'] ?? 0 );
		$row['spam_status'] = self::sanitize_spam_status( $row['spam_status'] ?? self::SPAM_HAM );
		$row['trashed_at']  = isset( $row['trashed_at'] ) ? (string) $row['trashed_at'] : '';
		$row['status_id']   = absint( $row['status_id'] ?? 0 );
		$row['values']      = array();
		return $row;
	}

	/**
	 * @param array $row Submission row.
	 * @return bool
	 */
	public static function is_trashed( $row ) {
		return ! empty( $row['trashed_at'] );
	}

	/**
	 * @param string $title Frozen page title at submit.
	 * @return string
	 */
	public static function sanitize_source_title( $title ) {
		$title = sanitize_text_field( (string) $title );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $title, 0, self::MAX_SOURCE_TITLE );
		}
		return substr( $title, 0, self::MAX_SOURCE_TITLE );
	}

	/**
	 * @param string $path Frozen pathname at submit (no query string).
	 * @return string
	 */
	public static function sanitize_source_path( $path ) {
		$path = sanitize_text_field( (string) $path );
		$query_pos = strpos( $path, '?' );
		if ( false !== $query_pos ) {
			$path = substr( $path, 0, $query_pos );
		}
		$hash_pos = strpos( $path, '#' );
		if ( false !== $hash_pos ) {
			$path = substr( $path, 0, $hash_pos );
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $path, 0, self::MAX_SOURCE_PATH );
		}
		return substr( $path, 0, self::MAX_SOURCE_PATH );
	}

	/**
	 * Normalize a DB row for admin use.
	 *
	 * @param array $row Raw DB row.
	 * @return array
	 */
	private static function hydrate_row( $row ) {
		$row['id']           = (int) $row['id'];
		$row['form_id']      = (int) $row['form_id'];
		$row['is_read']      = (int) ( $row['is_read'] ?? 0 );
		$row['is_starred']   = (int) ( $row['is_starred'] ?? 0 );
		$row['spam_status']  = self::sanitize_spam_status( $row['spam_status'] ?? self::SPAM_HAM );
		$row['admin_note']   = (string) ( $row['admin_note'] ?? '' );
		$row['status_id']    = absint( $row['status_id'] ?? 0 );
		$row['source_title']   = (string) ( $row['source_title'] ?? '' );
		$row['source_path']    = (string) ( $row['source_path'] ?? '' );
		$row['source_post_id'] = absint( $row['source_post_id'] ?? 0 );
		$row['values']         = json_decode( $row['data'] ?? '', true );
		if ( ! is_array( $row['values'] ) ) {
			$row['values'] = array();
		}
		// Reserved snapshot key for page/ACF meta (#086) — not a form field.
		if ( isset( $row['values']['_page_meta'] ) && is_array( $row['values']['_page_meta'] ) ) {
			$row['page_meta'] = $row['values']['_page_meta'];
		} else {
			$row['page_meta'] = array();
		}
		$row['webhook_dispatched_at'] = $row['webhook_dispatched_at'] ?? null;
		$row['automation_dispatches'] = self::get_automation_dispatches( $row );
		return $row;
	}

	/**
	 * Sanitize a post meta / ACF field key for page-meta routing and tokens.
	 *
	 * @param mixed $key Raw key.
	 * @return string
	 */
	public static function sanitize_page_meta_key( $key ) {
		$key = preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key );
		$key = is_string( $key ) ? $key : '';
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $key, 0, 191 );
		}
		return substr( $key, 0, 191 );
	}

	/**
	 * HMAC for a trusted source post ID embedded in the form markup.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function sign_source_post_id( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		return hash_hmac( 'sha256', 'source_post:' . $post_id, wp_salt( 'nonce' ) );
	}

	/**
	 * Whether a submitted source post ID matches its embed signature.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $sig     Signature from the form embed.
	 * @return bool
	 */
	public static function verify_source_post_id( $post_id, $sig ) {
		$post_id = absint( $post_id );
		$sig     = is_string( $sig ) ? $sig : '';
		if ( $post_id <= 0 || '' === $sig ) {
			return false;
		}

		$expected = self::sign_source_post_id( $post_id );
		return '' !== $expected && hash_equals( $expected, $sig );
	}
}

// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
