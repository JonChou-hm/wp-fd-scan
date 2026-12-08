<?php
/**
 * Database schema, migrations and data access.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_DB
 */
class Modir20_SC_DB {

	/**
	 * Database error recorded by the last delete attempt.
	 *
	 * @var string
	 */
	private static $last_db_error = '';

	/**
	 * Conversations table name.
	 *
	 * @return string
	 */
	public static function conversations() {
		global $wpdb;
		return $wpdb->prefix . 'm20sc_conversations';
	}

	/**
	 * Messages table name.
	 *
	 * @return string
	 */
	public static function messages() {
		global $wpdb;
		return $wpdb->prefix . 'm20sc_messages';
	}

	/**
	 * Bale message links table name.
	 *
	 * @return string
	 */
	public static function bale_links() {
		global $wpdb;
		return $wpdb->prefix . 'm20sc_bale';
	}

	/**
	 * Create (or update) the tables using dbDelta.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$conversations   = self::conversations();
		$messages        = self::messages();
		$bale            = self::bale_links();

		$sql_conversations = "CREATE TABLE $conversations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			public_id char(32) NOT NULL,
			session_hash char(64) NOT NULL DEFAULT '',
			visitor_name varchar(120) NOT NULL DEFAULT '',
			visitor_family varchar(120) NOT NULL DEFAULT '',
			visitor_email varchar(190) NOT NULL DEFAULT '',
			visitor_phone varchar(40) NOT NULL DEFAULT '',
			locale varchar(10) NOT NULL DEFAULT 'fa',
			source_url varchar(255) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'open',
			handled_by varchar(20) NOT NULL DEFAULT 'human',
			unread_admin int(11) NOT NULL DEFAULT 0,
			unread_visitor int(11) NOT NULL DEFAULT 0,
			message_count int(11) NOT NULL DEFAULT 0,
			rating tinyint(1) NOT NULL DEFAULT 0,
			rating_note varchar(500) NOT NULL DEFAULT '',
			rated_at datetime DEFAULT NULL,
			transcript_sent_at datetime DEFAULT NULL,
			last_message_at datetime DEFAULT NULL,
			notified_at datetime DEFAULT NULL,
			unanswered_notified_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY public_id (public_id),
			KEY status_last (status,last_message_at),
			KEY created_at (created_at),
			KEY unread_admin (unread_admin),
			KEY ip_hash (ip_hash)
		) $charset_collate;";

		$sql_messages = "CREATE TABLE $messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			sender varchar(20) NOT NULL DEFAULT 'visitor',
			content longtext NOT NULL,
			meta longtext DEFAULT NULL,
			is_read tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY conv_id (conversation_id,id),
			KEY sender (sender),
			KEY created_at (created_at)
		) $charset_collate;";

		$sql_bale = "CREATE TABLE $bale (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			chat_id varchar(64) NOT NULL DEFAULT '',
			message_id varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			UNIQUE KEY chat_message (chat_id,message_id)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_conversations );
		dbDelta( $sql_messages );
		dbDelta( $sql_bale );

		// dbDelta silently skips a statement when another plugin filters the
		// upgrade filesystem. A direct CREATE IF NOT EXISTS keeps activation
		// deterministic without ever touching existing data.
		foreach ( array( $sql_conversations, $sql_messages, $sql_bale ) as $sql ) {
			$wpdb->query( str_replace( 'CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
	}

	/**
	 * Run versioned migrations outside activation.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$installed = (string) get_option( 'm20sc_db_version', '' );

		if ( M20SC_DB_VERSION === $installed ) {
			return;
		}

		if ( version_compare( $installed, '2.0.0', '<' ) ) {
			self::remove_legacy_ai_schema();
		}

		self::create_tables();
		update_option( 'm20sc_db_version', M20SC_DB_VERSION, false );
	}

	/**
	 * Delete tables and columns that belonged to the removed AI feature.
	 *
	 * Runs once for installs that were upgraded from 1.x.
	 *
	 * @return void
	 */
	private static function remove_legacy_ai_schema() {
		global $wpdb;

		$conversations = self::conversations();

		// Every conversation is now handled by a human.
		$wpdb->query( "UPDATE $conversations SET handled_by = 'human' WHERE handled_by = 'ai'" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$column = $wpdb->get_results( "SHOW COLUMNS FROM $conversations LIKE 'ai_enabled'" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( ! empty( $column ) ) {
			$wpdb->query( "ALTER TABLE $conversations DROP COLUMN ai_enabled" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}

		// Knowledge base tables are no longer used by any feature.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'm20sc_chunks`' ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'm20sc_docs`' ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Infer wpdb format placeholders for a data array.
	 *
	 * @param array $data Column => value.
	 * @return array
	 */
	private static function formats( array $data ) {
		$formats = array();
		foreach ( $data as $value ) {
			// null must use %s so wpdb writes SQL NULL instead of 0.
			$formats[] = ( is_int( $value ) || is_bool( $value ) ) ? '%d' : '%s';
		}
		return $formats;
	}

	/**
	 * Insert a conversation.
	 *
	 * @param array $data Column => value.
	 * @return int|false New row id.
	 */
	public static function insert_conversation( array $data ) {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$defaults = array(
			'public_id'      => Modir20_SC_Security::random_id( 16 ),
			'session_hash'   => '',
			'visitor_name'   => '',
			'visitor_family' => '',
			'visitor_email'  => '',
			'visitor_phone'  => '',
			'locale'         => 'fa',
			'source_url'     => '',
			'user_agent'     => '',
			'ip_hash'        => '',
			'status'         => 'pending',
			'handled_by'     => 'human',
			'unread_admin'   => 0,
			'unread_visitor' => 0,
			'message_count'  => 0,
			'created_at'     => $now,
			'updated_at'     => $now,
		);

		$row = array_merge( $defaults, $data );

		$inserted = $wpdb->insert( self::conversations(), $row, self::formats( $row ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( false === $inserted ) {
			error_log( 'Modir20 Smart Chat: conversation insert failed - ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch a conversation by primary key.
	 *
	 * @param int $id Conversation id.
	 * @return object|null
	 */
	public static function get_conversation( $id ) {
		global $wpdb;
		$table = self::conversations();

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d LIMIT 1", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Fetch a conversation by its public identifier.
	 *
	 * @param string $public_id Public id.
	 * @return object|null
	 */
	public static function get_conversation_by_public_id( $public_id ) {
		global $wpdb;
		$table = self::conversations();

		$public_id = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $public_id ) );
		if ( 32 !== strlen( $public_id ) ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE public_id = %s LIMIT 1", $public_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Update a conversation row.
	 *
	 * @param int   $id   Conversation id.
	 * @param array $data Column => value.
	 * @return bool
	 */
	public static function update_conversation( $id, array $data ) {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );

		$result = $wpdb->update( self::conversations(), $data, array( 'id' => (int) $id ), self::formats( $data ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return false !== $result;
	}

	/**
	 * Atomic conditional update used to make e-mail notifications idempotent.
	 *
	 * @param int    $id     Conversation id.
	 * @param string $column Column to stamp.
	 * @return bool True when this request won the race.
	 */
	public static function claim_timestamp( $id, $column ) {
		global $wpdb;

		$allowed = array( 'notified_at', 'unanswered_notified_at' );
		if ( ! in_array( $column, $allowed, true ) ) {
			return false;
		}

		$table = self::conversations();
		$now   = current_time( 'mysql', true );

		$affected = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"UPDATE $table SET $column = %s WHERE id = %d AND $column IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL
				$now,
				(int) $id
			)
		);

		return 1 === (int) $affected;
	}

	/**
	 * Insert a message and update conversation aggregates in one place.
	 *
	 * @param int    $conversation_id Conversation id.
	 * @param string $sender          visitor|admin|system.
	 * @param string $content         Message text.
	 * @param array  $meta            Optional metadata.
	 * @return int|false Message id.
	 */
	public static function add_message( $conversation_id, $sender, $content, array $meta = array() ) {
		global $wpdb;

		$conversation_id = (int) $conversation_id;
		if ( $conversation_id <= 0 ) {
			return false;
		}

		$now = current_time( 'mysql', true );

		$row = array(
			'conversation_id' => $conversation_id,
			'sender'          => in_array( $sender, array( 'visitor', 'admin', 'system' ), true ) ? $sender : 'system',
			'content'         => (string) $content,
			'meta'            => $meta ? wp_json_encode( $meta ) : null,
			'is_read'         => 0,
			'created_at'      => $now,
		);

		$inserted = $wpdb->insert( self::messages(), $row, self::formats( $row ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( false === $inserted ) {
			error_log( 'Modir20 Smart Chat: message insert failed - ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return false;
		}

		$message_id = (int) $wpdb->insert_id;

		$unread_admin   = ( 'visitor' === $row['sender'] ) ? 1 : 0;
		$unread_visitor = ( 'visitor' === $row['sender'] ) ? 0 : 1;

		$table = self::conversations();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is built from $wpdb->prefix.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"UPDATE $table
				 SET message_count = message_count + 1,
				     last_message_at = %s,
				     updated_at = %s,
				     unread_admin = unread_admin + %d,
				     unread_visitor = unread_visitor + %d,
				     status = CASE WHEN status = 'closed' THEN 'open' ELSE status END
				 WHERE id = %d",
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now,
				$now,
				$unread_admin,
				$unread_visitor,
				$conversation_id
			)
		);

		return $message_id;
	}

	/**
	 * Fetch messages of a conversation.
	 *
	 * @param int   $conversation_id Conversation id.
	 * @param array $args            after_id, limit, order, visible_only.
	 * @return array
	 */
	public static function get_messages( $conversation_id, array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'after_id'     => 0,
				'limit'        => 50,
				'order'        => 'ASC',
				'visible_only' => false,
			)
		);

		$table = self::messages();
		$limit = max( 1, min( 200, (int) $args['limit'] ) );

		$where = 'conversation_id = ' . (int) $conversation_id;

		if ( $args['after_id'] > 0 ) {
			$where .= ' AND id > ' . (int) $args['after_id'];
		}

		if ( $args['visible_only'] ) {
			$where .= " AND sender IN ('visitor','admin')";
		}

		$order = ( 'DESC' === strtoupper( (string) $args['order'] ) ) ? 'DESC' : 'ASC';

		$rows = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY id $order LIMIT $limit" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count messages, optionally only visitor visible ones.
	 *
	 * @param int  $conversation_id Conversation id.
	 * @param bool $visible_only    Exclude system messages.
	 * @return int
	 */
	public static function count_messages( $conversation_id, $visible_only = false ) {
		global $wpdb;
		$table = self::messages();

		$sql = "SELECT COUNT(*) FROM $table WHERE conversation_id = " . (int) $conversation_id;
		if ( $visible_only ) {
			$sql .= " AND sender IN ('visitor','admin')";
		}

		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Mark messages of a conversation as read for one side.
	 *
	 * @param int  $conversation_id Conversation id.
	 * @param bool $for_admin       True for admin, false for visitor.
	 * @return void
	 */
	public static function mark_read( $conversation_id, $for_admin ) {
		global $wpdb;

		$table      = self::messages();
		$conv_table = self::conversations();
		$id         = (int) $conversation_id;

		if ( $for_admin ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET is_read = 1 WHERE conversation_id = %d AND is_read = 0", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( "UPDATE $conv_table SET unread_admin = 0 WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET is_read = 1 WHERE conversation_id = %d AND is_read = 0 AND sender <> 'visitor'", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( "UPDATE $conv_table SET unread_visitor = 0 WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
	}

	/**
	 * Paginated conversation list with filters.
	 *
	 * @param array $args Filters and pagination.
	 * @return array{items:array,total:int,pages:int,page:int}
	 */
	public static function list_conversations( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'    => '',
				'search'    => '',
				'date_from' => '',
				'date_to'   => '',
				'page'      => 1,
				'per_page'  => 20,
				'orderby'   => 'last_message_at',
				'order'     => 'DESC',
			)
		);

		$table  = self::conversations();
		$msg    = self::messages();
		$where  = array( '1=1' );
		$params = array();

		if ( in_array( $args['status'], array( 'open', 'pending', 'resolved', 'closed' ), true ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $args['status'];
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(c.visitor_name LIKE %s OR c.visitor_email LIKE %s OR c.visitor_phone LIKE %s OR c.public_id LIKE %s OR EXISTS (SELECT 1 FROM ' . $msg . ' m WHERE m.conversation_id = c.id AND m.content LIKE %s))';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( '' !== $args['date_from'] ) {
			$from = self::sanitize_date( $args['date_from'], ' 00:00:00' );
			if ( $from ) {
				$where[]  = 'c.created_at >= %s';
				$params[] = $from;
			}
		}

		if ( '' !== $args['date_to'] ) {
			$to = self::sanitize_date( $args['date_to'], ' 23:59:59' );
			if ( $to ) {
				$where[]  = 'c.created_at <= %s';
				$params[] = $to;
			}
		}

		$orderby_allowed = array( 'last_message_at', 'created_at', 'id', 'message_count', 'status' );
		$orderby         = in_array( $args['orderby'], $orderby_allowed, true ) ? $args['orderby'] : 'last_message_at';
		$order           = ( 'ASC' === strtoupper( (string) $args['order'] ) ) ? 'ASC' : 'DESC';

		$per_page = max( 1, min( 100, (int) $args['per_page'] ) );
		$page     = max( 1, (int) $args['page'] );
		$offset   = ( $page - 1 ) * $per_page;

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM $table c WHERE $where_sql";
		$list_sql  = "SELECT c.* FROM $table c WHERE $where_sql ORDER BY c.$orderby $order, c.id DESC LIMIT %d OFFSET %d";

		if ( $params ) {
			$count_sql = $wpdb->prepare( $count_sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
			$list_sql  = $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, $offset ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} else {
			$list_sql = $wpdb->prepare( $list_sql, $per_page, $offset ); // phpcs:ignore WordPress.DB.PreparedSQL
		}

		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results( $list_sql ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
			'page'  => $page,
		);
	}

	/**
	 * Convert a Y-m-d date to a GMT datetime string.
	 *
	 * @param string $date   Date string.
	 * @param string $suffix Time suffix.
	 * @return string Empty string when invalid.
	 */
	private static function sanitize_date( $date, $suffix = ' 00:00:00' ) {
		$date = trim( (string) $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}

		// Admin picks a local date; stored timestamps are GMT.
		return get_gmt_from_date( $date . $suffix );
	}

	/**
	 * Aggregate counters for the dashboard.
	 *
	 * @return array
	 */
	public static function dashboard_stats() {
		global $wpdb;

		$table = self::conversations();
		$msg   = self::messages();

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"SELECT
				COUNT(*) AS total,
				SUM(CASE WHEN created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS new_recent,
				SUM(CASE WHEN status IN ('open','pending') THEN 1 ELSE 0 END) AS unanswered,
				SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved,
				SUM(unread_admin) AS unread_messages
			 FROM $table", // phpcs:ignore WordPress.DB.PreparedSQL
			ARRAY_A
		);

		$stats = array(
			'total'            => 0,
			'new_recent'       => 0,
			'unanswered'       => 0,
			'resolved'         => 0,
			'unread_messages'  => 0,
			'today'            => 0,
			'visitor_messages' => 0,
			'admin_messages'   => 0,
			'rating_count'     => 0,
			'rating_avg'       => 0,
		);

		if ( is_array( $row ) ) {
			foreach ( $row as $key => $value ) {
				$stats[ $key ] = (int) $value;
			}
		}

		// "Today" means midnight in the site timezone, converted to the stored GMT value.
		$local_midnight = get_gmt_from_date( wp_date( 'Y-m-d 00:00:00' ) );

		$stats['today'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE created_at >= %s", $local_midnight ) // phpcs:ignore WordPress.DB.PreparedSQL
		);

		$stats['visitor_messages'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"SELECT COUNT(*) FROM $msg WHERE sender = 'visitor'" // phpcs:ignore WordPress.DB.PreparedSQL
		);

		$stats['admin_messages'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"SELECT COUNT(*) FROM $msg WHERE sender = 'admin'" // phpcs:ignore WordPress.DB.PreparedSQL
		);

		$stats['rating_count'] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"SELECT COUNT(*) FROM $table WHERE rating > 0" // phpcs:ignore WordPress.DB.PreparedSQL
		);

		$stats['rating_avg'] = (float) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			"SELECT AVG(rating) FROM $table WHERE rating > 0" // phpcs:ignore WordPress.DB.PreparedSQL
		);

		return $stats;
	}

	/**
	 * Recent conversations for the dashboard.
	 *
	 * @param int $limit Number of rows.
	 * @return array
	 */
	public static function recent_conversations( $limit = 6 ) {
		global $wpdb;
		$table = self::conversations();
		$limit = max( 1, min( 20, (int) $limit ) );

		$rows = $wpdb->get_results( "SELECT * FROM $table ORDER BY COALESCE(last_message_at, created_at) DESC LIMIT $limit" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete a conversation and all of its messages.
	 *
	 * @param int $id Conversation id.
	 * @return bool
	 */
	public static function delete_conversation( $id ) {
		global $wpdb;

		self::$last_db_error = '';

		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}

		$messages      = self::messages();
		$bale          = self::bale_links();
		$conversations = self::conversations();

		// Children first, so nothing keeps pointing at a removed thread.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $messages WHERE conversation_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( $wpdb->prepare( "DELETE FROM $bale WHERE conversation_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$removed = $wpdb->query( $wpdb->prepare( "DELETE FROM $conversations WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// Only rows the database really removed count as a successful delete.
		if ( ! is_int( $removed ) || $removed < 1 ) {
			self::$last_db_error = trim( (string) $wpdb->last_error );
			return false;
		}

		return true;
	}

	/**
	 * Database error recorded by the last delete attempt.
	 *
	 * @return string Empty when the last delete did not fail.
	 */
	public static function last_db_error() {
		return self::$last_db_error;
	}

	/**
	 * Store the visitor rating once per conversation.
	 *
	 * @param int    $id     Conversation id.
	 * @param int    $rating Score 1-5.
	 * @param string $note   Optional comment.
	 * @return bool True when this request stored the rating.
	 */
	public static function set_rating( $id, $rating, $note = '' ) {
		global $wpdb;

		$rating = (int) $rating;
		if ( $rating < 1 || $rating > 5 ) {
			return false;
		}

		$table = self::conversations();
		$now   = current_time( 'mysql', true );

		// "rating = 0" makes the update a one-shot claim, like claim_timestamp().
		$affected = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"UPDATE $table SET rating = %d, rating_note = %s, rated_at = %s, updated_at = %s WHERE id = %d AND rating = 0", // phpcs:ignore WordPress.DB.PreparedSQL
				$rating,
				(string) $note,
				$now,
				$now,
				(int) $id
			)
		);

		return 1 === (int) $affected;
	}

	/**
	 * Delete conversations that are older than a retention window.
	 *
	 * Recent threads are never touched: only rows created before the cutoff
	 * qualify, and with $resolved_only the open/pending ones stay as well.
	 * Work happens in batches so a large backlog cannot hit max_execution_time.
	 *
	 * @param int  $days          Retention window in days; 0 means every conversation.
	 * @param bool $resolved_only Restrict to resolved/closed conversations.
	 * @param int  $max_batches   Safety cap (batches of 500 rows).
	 * @return int Number of deleted conversations.
	 */
	public static function cleanup_conversations( $days, $resolved_only = true, $max_batches = 20 ) {
		global $wpdb;

		$days = (int) $days;
		if ( $days < 0 ) {
			return 0;
		}

		$table  = self::conversations();
		$msg    = self::messages();
		$bale   = self::bale_links();
		$status = $resolved_only ? " AND status IN ('resolved','closed')" : '';

		$limit       = 500;
		$max_batches = max( 1, min( 50, (int) $max_batches ) );
		$deleted     = 0;
		$batches     = 0;

		do {
			if ( $days > 0 ) {
				// Last activity decides the age: a thread that is still active is never old.
				$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
				$ids    = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$wpdb->prepare(
						"SELECT id FROM $table WHERE COALESCE( last_message_at, created_at ) < %s$status ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
						$cutoff,
						$limit
					)
				);
			} else {
				// A zero window means every conversation, regardless of age and status.
				// Only the explicitly confirmed "delete everything" request uses it.
				$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
					$wpdb->prepare(
						"SELECT id FROM $table WHERE 1=1$status ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL
						$limit
					)
				);
			}

			if ( empty( $ids ) ) {
				break;
			}

			$ids_in = implode( ',', array_map( 'intval', $ids ) );

			$wpdb->query( "DELETE FROM $msg WHERE conversation_id IN ($ids_in)" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "DELETE FROM $bale WHERE conversation_id IN ($ids_in)" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$removed = $wpdb->query( "DELETE FROM $table WHERE id IN ($ids_in)" ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

			// Count only rows the database really removed, and stop instead of
			// selecting the same conversations again when the query failed.
			if ( ! is_int( $removed ) || $removed < 1 ) {
				self::$last_db_error = trim( (string) $wpdb->last_error );
				break;
			}

			$deleted += $removed;
			$batches++;
		} while ( count( $ids ) === $limit && $batches < $max_batches );

		return $deleted;
	}

	/**
	 * Delete every conversation, whatever its age or status.
	 *
	 * Only the explicitly confirmed "wipe everything" request uses this. It runs
	 * the batched cleanup with no date window at all.
	 *
	 * @param int $max_batches Safety cap (batches of 500 rows).
	 * @return int Number of deleted conversations.
	 */
	public static function delete_all_conversations( $max_batches = 50 ) {
		// A real "everything" pass: no date cutoff at all. Asking for a very old
		// window used to compare against a 1926 date, which matched nothing.
		return self::cleanup_conversations( 0, false, $max_batches );
	}

	/**
	 * Conversations eligible for the "unanswered" reminder.
	 *
	 * @param int $hours Hours without an answer.
	 * @param int $limit Maximum rows.
	 * @return array
	 */
	public static function unanswered_candidates( $hours, $limit = 20 ) {
		global $wpdb;

		$table  = self::conversations();
		$msg    = self::messages();
		$hours  = max( 1, (int) $hours );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $hours * HOUR_IN_SECONDS ) );
		$limit  = max( 1, min( 100, (int) $limit ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table/$msg are built from $wpdb->prefix.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare(
				"SELECT c.* FROM $table c
				 WHERE c.status IN ('open','pending')
				   AND c.unanswered_notified_at IS NULL
				   AND c.last_message_at IS NOT NULL
				   AND c.last_message_at <= %s
				   AND EXISTS (SELECT 1 FROM $msg m WHERE m.conversation_id = c.id AND m.sender = 'visitor')
				   AND NOT EXISTS (SELECT 1 FROM $msg a WHERE a.conversation_id = c.id AND a.sender = 'admin' AND a.id > (
						SELECT MAX(v.id) FROM $msg v WHERE v.conversation_id = c.id AND v.sender = 'visitor'
				   ))
				 ORDER BY c.last_message_at ASC
				 LIMIT %d",
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				$limit
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Remember which Bale message belongs to which conversation.
	 *
	 * @param int    $conversation_id Conversation id.
	 * @param string $chat_id         Bale chat id.
	 * @param string $message_id      Bale message id.
	 * @return bool
	 */
	public static function add_bale_link( $conversation_id, $chat_id, $message_id ) {
		global $wpdb;

		$conversation_id = (int) $conversation_id;
		$chat_id         = (string) $chat_id;
		$message_id      = (string) $message_id;

		if ( $conversation_id <= 0 || '' === $chat_id || '' === $message_id ) {
			return false;
		}

		$row = array(
			'conversation_id' => $conversation_id,
			'chat_id'         => $chat_id,
			'message_id'      => $message_id,
			'created_at'      => current_time( 'mysql', true ),
		);

		return false !== $wpdb->insert( self::bale_links(), $row, self::formats( $row ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Conversation id behind a Bale message.
	 *
	 * @param string $chat_id    Bale chat id.
	 * @param string $message_id Bale message id.
	 * @return int 0 when unknown.
	 */
	public static function get_bale_conversation( $chat_id, $message_id ) {
		global $wpdb;
		$table = self::bale_links();

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->prepare( "SELECT conversation_id FROM $table WHERE chat_id = %s AND message_id = %s LIMIT 1", (string) $chat_id, (string) $message_id ) // phpcs:ignore WordPress.DB.PreparedSQL
		);
	}

	/**
	 * Find a conversation by the first characters of its public id.
	 *
	 * @param string $prefix Hex prefix (6-32 chars).
	 * @return object|null
	 */
	public static function find_conversation_by_prefix( $prefix ) {
		global $wpdb;
		$table = self::conversations();

		$prefix = preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $prefix ) );
		if ( strlen( $prefix ) < 6 ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE public_id LIKE %s ORDER BY id DESC LIMIT 1", $prefix . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Retention cleanup: delete conversations older than N days.
	 *
	 * @param int $days Retention window (0 disables).
	 * @return int Number of deleted conversations.
	 */
	public static function purge_old_conversations( $days ) {
		// Retention removes old conversations whatever their status, but never
		// the recent ones, and it drains more than one batch when a backlog built up.
		return self::cleanup_conversations( $days, false, 10 );
	}
}
