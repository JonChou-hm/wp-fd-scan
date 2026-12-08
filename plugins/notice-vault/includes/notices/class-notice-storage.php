<?php
/**
 * Notice Storage Class
 *
 * Backed by a custom database table (created by Upgrader::ensure_table)
 * with row-level UPDATEs, eliminating the read-modify-write races and
 * cross-user FIFO eviction of the previous options-based storage.
 *
 * Public API (signatures and return shapes) is identical to the
 * pre-1.0 options-based implementation, so every caller — Notice_Capture,
 * Notice_Popup, Admin_Toolbar, Cleanup, templates/settings-page.php —
 * works unchanged.
 *
 * @package Notice_Vault
 * @subpackage Notices
 */

namespace Notice_Vault\Notices;

use Notice_Vault\Core\Upgrader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice Storage Class
 *
 * @since 1.0.0
 */
class Notice_Storage {

	/**
	 * Maximum number of notices retained PER USER. Enforced with a
	 * post-insert trim. Cross-user eviction (the v0.x problem) no longer
	 * happens because notices are now indexed by user_id in their own rows.
	 *
	 * @var int
	 */
	const MAX_NOTICES = 100;

	/**
	 * Hard byte ceiling for the `content` / `html` columns.
	 *
	 * The columns are MEDIUMTEXT (16,777,215 bytes). This cap sits far below that
	 * so a pathological payload is trimmed instead of failing the INSERT, while
	 * being high enough that no realistic admin notice is ever touched.
	 *
	 * @since 1.0.5
	 * @var int
	 */
	const MAX_FIELD_BYTES = 4194304;

	/**
	 * Auto-expire window bounds, mirroring the settings form's 1–365 range.
	 *
	 * @since 1.0.6
	 * @var int
	 */
	const MIN_EXPIRE_DAYS     = 1;
	const MAX_EXPIRE_DAYS     = 365;
	const DEFAULT_EXPIRE_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * Pre-1.0 callers passed the legacy option name here. PHP ignores extra
	 * arguments to a userland constructor, so dropping the parameter keeps
	 * those calls working while leaving nothing unused for static analysis.
	 */
	public function __construct() {
		// Nothing to initialize: storage lives in the custom table.
	}

	/**
	 * Fully-qualified table name for the current blog.
	 *
	 * @return string
	 */
	private function table() {
		return Upgrader::notices_table();
	}

	/**
	 * Transient key for the current user's unread count cache.
	 *
	 * @return string
	 */
	private function unread_count_cache_key() {
		return 'notice_vault_notice_count_' . absint( get_current_user_id() );
	}

	/**
	 * Store a notice.
	 *
	 * @since 1.0.0
	 * @param array  $notice Notice data. Expects at least `type`, `content`, `hash`.
	 * @param string $reason Optional. Set by reference to why the call ended:
	 *                       'stored', 'vetoed' (the before-store filter aborted it),
	 *                       'duplicate' (the row is already in this user's vault),
	 *                       or 'insert_failed' (the database rejected the row).
	 *                       Lets callers tell a deliberate veto or a harmless
	 *                       duplicate apart from a real failure — see
	 *                       Notice_Capture::store_notice().
	 * @return string|false The generated notice_id on success, false otherwise.
	 */
	public function store( $notice, &$reason = null ) {
		global $wpdb;

		$reason = 'stored';

		$notice_id = $this->generate_id();
		$user_id   = (int) get_current_user_id();
		$created   = current_time( 'mysql', true );
		$expires   = $this->get_expiration_date();

		// Compose the array the filter sees. Mirrors v0.x shape.
		$notice['id']         = $notice_id;
		$notice['user_id']    = $user_id;
		$notice['is_read']    = false;
		$notice['created_at'] = $created;
		$notice['expires_at'] = $expires;

		/**
		 * Filter a notice array immediately before it is persisted.
		 *
		 * Return a falsy/empty value to abort the store — useful for veto-style
		 * integrations that don't want certain notices captured. Return the
		 * (possibly mutated) array to proceed.
		 *
		 * @since 1.0.0
		 * @param array $notice The notice data.
		 */
		$notice = apply_filters( 'notice_vault_before_store_notice', $notice );
		if ( ! is_array( $notice ) || empty( $notice ) ) {
			$reason = 'vetoed';
			return false;
		}

		// Normalize for INSERT. The filter may shape the payload, but user_id is forced
		// to the current user so a filter can never plant a notice in another user's vault.
		$row     = array(
			'notice_id'   => isset( $notice['id'] ) ? (string) $notice['id'] : $notice_id,
			'user_id'     => $user_id,
			'notice_type' => isset( $notice['type'] ) ? sanitize_key( $notice['type'] ) : 'other',
			'content'     => isset( $notice['content'] ) ? (string) $notice['content'] : '',
			'html'        => isset( $notice['html'] ) ? (string) $notice['html'] : '',
			'hash'        => isset( $notice['hash'] ) ? (string) $notice['hash'] : md5( (string) ( $notice['content'] ?? '' ) ),
			'is_read'     => empty( $notice['is_read'] ) ? 0 : 1,
			'created_at'  => isset( $notice['created_at'] ) ? (string) $notice['created_at'] : $created,
			'expires_at'  => isset( $notice['expires_at'] ) ? (string) $notice['expires_at'] : $expires,
		);
		$formats = array( '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' );

		// Last-resort guard against a pathological payload overflowing the column.
		// mb_strcut() cuts on a byte boundary without splitting a UTF-8 sequence.
		$row['content'] = self::limit_field_bytes( $row['content'] );
		$row['html']    = self::limit_field_bytes( $row['html'] );

		// Suppress the insert error notice: a duplicate is an expected outcome now
		// that (user_id, hash) is unique, and it must not surface as a PHP warning.
		$suppress = $wpdb->suppress_errors( true );
		$inserted = $wpdb->insert( $this->table(), $row, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$db_error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );

		if ( false === $inserted || 0 === $inserted ) {
			// A unique-index collision means another request already captured this
			// exact notice for this user. Nothing was lost, so this is a success
			// from the caller's point of view — it must NOT be echoed as a failure.
			if ( '' !== (string) $db_error && false !== stripos( (string) $db_error, 'duplicate entry' ) ) {
				$reason = 'duplicate';
				return false;
			}

			$reason = 'insert_failed';
			return false;
		}

		// Per-user FIFO cap. Atomic enough — even under concurrency we'll just
		// trim slightly more aggressively, never less.
		$this->enforce_max_per_user( (int) $row['user_id'] );

		delete_transient( $this->unread_count_cache_key() );

		/**
		 * Fires after a notice has been successfully stored.
		 *
		 * @since 1.0.0
		 * @param string $notice_id The generated notice ID (UUID-prefixed).
		 * @param array  $notice    The full notice array as inserted.
		 */
		do_action( 'notice_vault_notice_stored', $row['notice_id'], $notice );

		return $row['notice_id'];
	}

	/**
	 * Clamp a column value to MAX_FIELD_BYTES without splitting a UTF-8 character.
	 *
	 * Guards the MEDIUMTEXT columns against a pathological payload. Realistic admin
	 * notices are orders of magnitude smaller, so this is a no-op in practice.
	 *
	 * @since 1.0.5
	 * @param string $value Value bound for the database.
	 * @return string Possibly truncated value.
	 */
	private static function limit_field_bytes( $value ) {
		$value = (string) $value;

		if ( strlen( $value ) <= self::MAX_FIELD_BYTES ) {
			return $value;
		}

		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $value, 0, self::MAX_FIELD_BYTES, 'UTF-8' );
		}

		// mbstring unavailable — cut on a byte boundary, then drop any trailing
		// partial UTF-8 sequence so the column never receives invalid encoding.
		$cut = substr( $value, 0, self::MAX_FIELD_BYTES );
		while ( '' !== $cut && ! preg_match( '//u', $cut ) ) {
			$cut = substr( $cut, 0, -1 );
		}

		return $cut;
	}

	/**
	 * Trim the current user's rows down to MAX_NOTICES, oldest first.
	 *
	 * @param int $user_id User to trim.
	 * @return void
	 */
	private function enforce_max_per_user( $user_id ) {
		global $wpdb;
		$table = $this->table();

		// $table comes from $wpdb->prefix + a class constant — safe to interpolate.
		// Per-insert count check; caching would be stale immediately.
		$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);

		if ( $count <= self::MAX_NOTICES ) {
			return;
		}

		// Atomic keep-newest trim: delete everything except the newest MAX_NOTICES rows
		// for this user in one statement. Idempotent under concurrency — two racing trims
		// converge on the same surviving set — unlike the old count-then-delete-excess,
		// which could over-trim and drop extra notices.
		// {$table} is $wpdb->prefix + a class constant (see Upgrader::notices_table()); every
		// value is bound with a %d placeholder. A table name can't be a placeholder, so the
		// interpolation is the safe, unavoidable pattern — suppress the sniff across the block.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE user_id = %d AND id NOT IN (
					SELECT id FROM ( SELECT id FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d ) keep
				)",
				$user_id,
				$user_id,
				self::MAX_NOTICES
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Get notices for the current user, filtered.
	 *
	 * @since 1.0.0
	 * @param array $args Optional. Query filters. 'type' restricts to one
	 *                    notice_type; 'is_read' (bool|null) restricts to read or
	 *                    unread rows, null for both; 'limit' (int) 0 for no
	 *                    limit; 'offset' (int) rows to skip; 'columns' set to
	 *                    'preview' skips the MEDIUMTEXT `html` column.
	 * @return array Notices keyed by notice_id, newest first, same shape as v0.x.
	 */
	public function get_all( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'type'    => '',
			'is_read' => null,
			'limit'   => 0,
			'offset'  => 0,
		);
		$args     = wp_parse_args( $args, $defaults );

		$user_id = (int) get_current_user_id();
		$now     = current_time( 'mysql', true );
		$table   = $this->table();

		$where      = array( 'user_id = %d', 'expires_at > %s' );
		$where_args = array( $user_id, $now );

		if ( ! empty( $args['type'] ) ) {
			$where[]      = 'notice_type = %s';
			$where_args[] = $args['type'];
		}

		if ( null !== $args['is_read'] ) {
			$where[]      = 'is_read = %d';
			$where_args[] = $args['is_read'] ? 1 : 0;
		}

		// Callers that only render a text preview (the admin toolbar) ask for
		// 'preview' so the MEDIUMTEXT `html` payload is left in the database
		// instead of being hydrated on every admin page load.
		$columns = ( isset( $args['columns'] ) && 'preview' === $args['columns'] )
			? 'notice_id, user_id, notice_type, content, hash, is_read, created_at, expires_at'
			: '*';

		$sql = "SELECT {$columns} FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY created_at DESC, id DESC';

		$limit  = (int) $args['limit'];
		$offset = max( 0, (int) $args['offset'] );

		if ( $limit > 0 ) {
			$sql         .= ' LIMIT %d OFFSET %d';
			$where_args[] = $limit;
			$where_args[] = $offset;
		} elseif ( $offset > 0 ) {
			// Effectively no limit, but we still need an offset; use a huge bound.
			$sql         .= ' LIMIT 18446744073709551615 OFFSET %d';
			$where_args[] = $offset;
		}

		// $sql is composed from constant fragments + numeric placeholders; only $table (from $wpdb->prefix + class constant) is interpolated.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $where_args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( empty( $rows ) ) {
			return array();
		}

		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['notice_id'] ] = $this->row_to_notice( $row );
		}
		return $out;
	}

	/**
	 * Fetch just the dedupe hashes of the current user's live (non-expired) notices.
	 *
	 * Used by the capture pipeline's in-memory dedupe index — far cheaper than
	 * get_all(), which hydrates every full row including the TEXT html/content columns.
	 *
	 * @since 1.0.4
	 * @return string[]
	 */
	public function get_hashes() {
		global $wpdb;
		$user_id = (int) get_current_user_id();
		$now     = current_time( 'mysql', true );
		$table   = $this->table();

		return $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT hash FROM {$table} WHERE user_id = %d AND expires_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				$now
			)
		);
	}

	/**
	 * Count notices for the current user with the same filters get_all() accepts,
	 * minus limit/offset. Used for pagination "total" without rehydrating rows.
	 *
	 * @since 1.0.0
	 * @param array $args See get_all().
	 * @return int
	 */
	public function count( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'type'    => '',
			'is_read' => null,
		);
		$args     = wp_parse_args( $args, $defaults );

		$user_id = (int) get_current_user_id();
		$now     = current_time( 'mysql', true );
		$table   = $this->table();

		$where      = array( 'user_id = %d', 'expires_at > %s' );
		$where_args = array( $user_id, $now );

		if ( ! empty( $args['type'] ) ) {
			$where[]      = 'notice_type = %s';
			$where_args[] = $args['type'];
		}

		if ( null !== $args['is_read'] ) {
			$where[]      = 'is_read = %d';
			$where_args[] = $args['is_read'] ? 1 : 0;
		}

		$sql = "SELECT COUNT(*) FROM {$table} WHERE " . implode( ' AND ', $where );

		// $table is built from $wpdb->prefix + a class constant; remaining values are placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $where_args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Convert a DB row to the array shape v0.x callers expect.
	 *
	 * @param array $row Row from $wpdb->get_results( ..., ARRAY_A ).
	 * @return array
	 */
	private function row_to_notice( $row ) {
		// Every field is guarded: get_all() can be asked for a reduced column
		// set, so a missing key must degrade to an empty value, never a notice.
		return array(
			'id'         => isset( $row['notice_id'] ) ? $row['notice_id'] : '',
			'user_id'    => isset( $row['user_id'] ) ? (int) $row['user_id'] : 0,
			'type'       => isset( $row['notice_type'] ) ? $row['notice_type'] : 'other',
			'content'    => isset( $row['content'] ) ? $row['content'] : '',
			'html'       => isset( $row['html'] ) ? (string) $row['html'] : '',
			'hash'       => isset( $row['hash'] ) ? $row['hash'] : '',
			'is_read'    => ! empty( $row['is_read'] ),
			'created_at' => isset( $row['created_at'] ) ? $row['created_at'] : '',
			'expires_at' => isset( $row['expires_at'] ) ? $row['expires_at'] : '',
		);
	}

	/**
	 * Mark a notice as read. Scoped to the current user.
	 *
	 * @since 1.0.0
	 * @param string $notice_id Notice ID (UUID-prefixed).
	 * @return bool True on success.
	 */
	public function mark_read( $notice_id ) {
		global $wpdb;

		if ( ! is_string( $notice_id ) || '' === $notice_id ) {
			return false;
		}

		$user_id = (int) get_current_user_id();
		$updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array( 'is_read' => 1 ),
			array(
				'notice_id' => $notice_id,
				'user_id'   => $user_id,
			),
			array( '%d' ),
			array( '%s', '%d' )
		);

		if ( $updated ) {
			delete_transient( $this->unread_count_cache_key() );
		}

		return false !== $updated && $updated > 0;
	}

	/**
	 * Delete a single notice. Scoped to the current user.
	 *
	 * @since 1.0.0
	 * @param string $notice_id Notice ID.
	 * @return bool True on success.
	 */
	public function delete( $notice_id ) {
		global $wpdb;

		if ( ! is_string( $notice_id ) || '' === $notice_id ) {
			return false;
		}

		$user_id = (int) get_current_user_id();
		$deleted = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array(
				'notice_id' => $notice_id,
				'user_id'   => $user_id,
			),
			array( '%s', '%d' )
		);

		if ( $deleted ) {
			delete_transient( $this->unread_count_cache_key() );
		}

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Count unread notices for the current user. Transient-cached for an hour.
	 *
	 * @since 1.0.0
	 * @return int
	 */
	public function get_unread_count() {
		global $wpdb;

		$cache_key = $this->unread_count_cache_key();
		$count     = get_transient( $cache_key );

		if ( false === $count ) {
			$user_id = (int) get_current_user_id();
			$now     = current_time( 'mysql', true );
			$table   = $this->table();
			// Wrapped in a transient cache (set_transient below); $table is safe ($wpdb->prefix + class constant).
			$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND is_read = 0 AND expires_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id,
					$now
				)
			);
			set_transient( $cache_key, $count, HOUR_IN_SECONDS );
		}

		return absint( $count );
	}

	/**
	 * Generate a unique notice ID.
	 *
	 * @return string Format: `notice_<uuid4>`. The `notice_` prefix is for legacy
	 *                callers that match on that pattern.
	 */
	private function generate_id() {
		return 'notice_' . wp_generate_uuid4();
	}

	/**
	 * MySQL datetime N days from now (auto-expire window from settings).
	 *
	 * @return string
	 */
	private function get_expiration_date() {
		$settings = get_option( 'notice_vault_settings', array() );
		$days     = isset( $settings['auto_expire_days'] ) ? absint( $settings['auto_expire_days'] ) : self::DEFAULT_EXPIRE_DAYS;

		// Clamp here as well as in the settings form. The form is not the only way
		// this value gets written — an importer, a migration, or wp_options edited
		// directly can all land a 0, which produced an `expires_at` of "now" and a
		// notice that was invisible the moment it was stored.
		if ( $days < self::MIN_EXPIRE_DAYS ) {
			$days = self::MIN_EXPIRE_DAYS;
		}
		if ( $days > self::MAX_EXPIRE_DAYS ) {
			$days = self::MAX_EXPIRE_DAYS;
		}

		return gmdate( 'Y-m-d H:i:s', strtotime( "+{$days} days" ) );
	}

	/**
	 * Mark all of the current user's unread notices as read.
	 *
	 * @since 1.0.0
	 * @return bool True on success (including when no rows matched), false on database error.
	 */
	public function mark_all_read() {
		global $wpdb;
		$user_id = (int) get_current_user_id();
		$table   = $this->table();

		$result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"UPDATE {$table} SET is_read = 1 WHERE user_id = %d AND is_read = 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);

		delete_transient( $this->unread_count_cache_key() );
		return false !== $result;
	}

	/**
	 * Delete all of the current user's notices.
	 *
	 * @since 1.0.0
	 * @return bool True on success (including when no rows matched), false on database error.
	 */
	public function delete_all() {
		global $wpdb;
		$user_id = (int) get_current_user_id();

		$result = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->table(),
			array( 'user_id' => $user_id ),
			array( '%d' )
		);

		delete_transient( $this->unread_count_cache_key() );
		return false !== $result;
	}

	/**
	 * Delete every expired notice (called by the daily cleanup cron).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function clean_expired() {
		global $wpdb;
		$now   = current_time( 'mysql', true );
		$table = $this->table();

		$deleted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE expires_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now
			)
		);

		// If anything actually expired, sweep the per-user unread-count transients so
		// users don't see a stale badge until the 1h TTL elapses. Skipped when a
		// persistent object cache is active, since transients then live in the cache,
		// not the options table, so the LIKE scan would be a pointless full-table read.
		if ( $deleted && ! wp_using_ext_object_cache() ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					$wpdb->esc_like( '_transient_notice_vault_notice_count_' ) . '%',
					$wpdb->esc_like( '_transient_timeout_notice_vault_notice_count_' ) . '%'
				)
			);
		}
	}
}
