<?php
/**
 * Database tables and data access.
 *
 * @package Magna_Website_Chat
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own custom tables.

/**
 * Conversation, message and event storage.
 *
 * Direct queries are used on purpose: the data lives in the plugin's own tables,
 * changes all the time and is read on admin screens or by the chat window itself.
 */
class Magna_WSC_DB {

	const STATUSES = array( 'new', 'open', 'closed', 'hidden' );

	/**
	 * Threads table.
	 *
	 * @return string
	 */
	public static function threads_table() {
		global $wpdb;
		return $wpdb->prefix . 'magna_wsc_threads';
	}

	/**
	 * Messages table.
	 *
	 * @return string
	 */
	public static function messages_table() {
		global $wpdb;
		return $wpdb->prefix . 'magna_wsc_messages';
	}

	/**
	 * Events table.
	 *
	 * @return string
	 */
	public static function events_table() {
		global $wpdb;
		return $wpdb->prefix . 'magna_wsc_events';
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::install();
		if ( false === get_option( Magna_WSC_Settings::OPTION ) ) {
			add_option( Magna_WSC_Settings::OPTION, Magna_WSC_Settings::defaults() );
		}
		if ( ! wp_next_scheduled( 'magna_wsc_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'magna_wsc_cleanup' );
		}
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'magna_wsc_cleanup' );
	}

	/**
	 * Runs the installer when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'magna_wsc_db_version' ) !== MAGNA_WSC_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset  = $wpdb->get_charset_collate();
		$threads  = self::threads_table();
		$messages = self::messages_table();
		$events   = self::events_table();

		dbDelta(
			"CREATE TABLE {$threads} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			token_hash char(64) NOT NULL DEFAULT '',
			name varchar(100) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			page_url varchar(255) NOT NULL DEFAULT '',
			lang varchar(12) NOT NULL DEFAULT '',
			department varchar(60) NOT NULL DEFAULT '',
			agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			after_hours tinyint(1) unsigned NOT NULL DEFAULT 0,
			last_sender varchar(10) NOT NULL DEFAULT '',
			notified_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status_updated (status,updated_at),
			KEY email (email),
			KEY department (department)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			thread_id bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			sender varchar(10) NOT NULL DEFAULT 'visitor',
			author_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(20) NOT NULL DEFAULT '',
			body text NOT NULL,
			PRIMARY KEY  (id),
			KEY thread_id (thread_id,id)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			type varchar(20) NOT NULL DEFAULT '',
			ref varchar(60) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY type_created (type,created_at)
			) {$charset};"
		);
		update_option( 'magna_wsc_db_version', MAGNA_WSC_DB_VERSION, false );
	}

	/**
	 * Starts a conversation.
	 *
	 * @param array  $data  Clean data: name, email, phone, page_url, lang, department, after_hours.
	 * @param string $token Secret visitor token (only its hash is stored).
	 * @return int New id or 0.
	 */
	public static function create_thread( $data, $token ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			self::threads_table(),
			array(
				'created_at'  => $now,
				'updated_at'  => $now,
				'token_hash'  => hash( 'sha256', $token ),
				'name'        => isset( $data['name'] ) ? (string) $data['name'] : '',
				'email'       => isset( $data['email'] ) ? (string) $data['email'] : '',
				'phone'       => isset( $data['phone'] ) ? (string) $data['phone'] : '',
				'status'      => 'new',
				'page_url'    => isset( $data['page_url'] ) ? (string) $data['page_url'] : '',
				'lang'        => isset( $data['lang'] ) ? (string) $data['lang'] : '',
				'department'  => isset( $data['department'] ) ? (string) $data['department'] : '',
				'after_hours' => empty( $data['after_hours'] ) ? 0 : 1,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One thread.
	 *
	 * @param int $id Thread id.
	 * @return array|null
	 */
	public static function get_thread( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::threads_table(), $id ), ARRAY_A );
	}

	/**
	 * Thread for a visitor, only when the secret token matches.
	 *
	 * @param int    $id    Thread id.
	 * @param string $token Visitor token.
	 * @return array|null
	 */
	public static function thread_for_visitor( $id, $token ) {
		$token = (string) $token;
		if ( ! $id || strlen( $token ) < 20 ) {
			return null;
		}
		$thread = self::get_thread( $id );
		if ( ! $thread || 'hidden' === $thread['status'] || '' === $thread['token_hash'] ) {
			return null;
		}
		return hash_equals( $thread['token_hash'], hash( 'sha256', $token ) ) ? $thread : null;
	}

	/**
	 * Updates some thread columns.
	 *
	 * @param int   $id   Thread id.
	 * @param array $data Column => value (strings and ints only).
	 * @return bool
	 */
	public static function update_thread( $id, $data ) {
		global $wpdb;
		$allowed = array( 'name', 'email', 'phone', 'status', 'lang', 'department', 'agent_id', 'last_sender', 'notified_at', 'updated_at', 'token_hash' );
		$clean   = array();
		$formats = array();
		foreach ( $data as $col => $val ) {
			if ( in_array( $col, $allowed, true ) ) {
				$clean[ $col ] = $val;
				$formats[]     = 'agent_id' === $col ? '%d' : '%s';
			}
		}
		if ( ! $clean ) {
			return false;
		}
		return false !== $wpdb->update( self::threads_table(), $clean, array( 'id' => (int) $id ), $formats, array( '%d' ) );
	}

	/**
	 * Adds a message and bumps the thread.
	 *
	 * @param int    $thread_id Thread.
	 * @param string $sender    visitor|agent|bot.
	 * @param string $body      Clean text.
	 * @param int    $author_id User id for agents.
	 * @param string $source    Where an automatic answer came from (faq, away, or an add-on name).
	 * @return int Message id or 0.
	 */
	public static function add_message( $thread_id, $sender, $body, $author_id = 0, $source = '' ) {
		global $wpdb;
		if ( ! in_array( $sender, array( 'visitor', 'agent', 'bot' ), true ) ) {
			return 0;
		}
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			self::messages_table(),
			array(
				'thread_id'  => (int) $thread_id,
				'created_at' => $now,
				'sender'     => $sender,
				'author_id'  => (int) $author_id,
				'source'     => sanitize_key( $source ),
				'body'       => (string) $body,
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
		if ( ! $ok ) {
			return 0;
		}
		$id     = (int) $wpdb->insert_id;
		$update = array(
			'updated_at'  => $now,
			'last_sender' => $sender,
		);
		if ( 'visitor' === $sender ) {
			$update['status'] = 'new';
		}
		self::update_thread( $thread_id, $update );
		return $id;
	}

	/**
	 * Messages of a thread.
	 *
	 * @param int $thread_id Thread.
	 * @param int $after_id  Only messages with a larger id.
	 * @param int $limit     Max rows.
	 * @return array
	 */
	public static function messages( $thread_id, $after_id = 0, $limit = 200 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, created_at, sender, author_id, source, body FROM %i WHERE thread_id = %d AND id > %d ORDER BY id ASC LIMIT %d',
				self::messages_table(),
				(int) $thread_id,
				(int) $after_id,
				(int) $limit
			),
			ARRAY_A
		);
	}

	/**
	 * Number of visitor messages in a thread.
	 *
	 * @param int $thread_id Thread.
	 * @return int
	 */
	public static function visitor_message_count( $thread_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE thread_id = %d AND sender = 'visitor'", self::messages_table(), (int) $thread_id ) );
	}

	/**
	 * Changes the status of threads.
	 *
	 * @param int[]  $ids    Thread ids.
	 * @param string $status new|open|closed|hidden.
	 * @return int Rows changed.
	 */
	public static function set_status( $ids, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$count = 0;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			if ( $id ) {
				$count += (int) $wpdb->update( self::threads_table(), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
			}
		}
		return $count;
	}

	/**
	 * Logs an anonymous event.
	 *
	 * @param string $type Event type (faq, away, auto, or add-on types).
	 * @param string $ref  Short reference.
	 */
	public static function add_event( $type, $ref = '' ) {
		global $wpdb;
		$wpdb->insert(
			self::events_table(),
			array(
				'created_at' => current_time( 'mysql', true ),
				'type'       => sanitize_key( $type ),
				'ref'        => mb_substr( sanitize_text_field( $ref ), 0, 60 ),
			),
			array( '%s', '%s', '%s' )
		);
	}

	/**
	 * Lists threads for the inbox.
	 *
	 * @param array $args status, search, department, agent_id, orderby, order, per_page, page.
	 * @return array { rows: array, total: int }
	 */
	public static function query_threads( $args ) {
		global $wpdb;
		$args     = wp_parse_args(
			$args,
			array(
				'status'     => 'all',
				'search'     => '',
				'department' => '',
				'agent_id'   => 0,
				'order'      => 'DESC',
				'per_page'   => 20,
				'page'       => 1,
			)
		);
		$threads  = self::threads_table();
		$messages = self::messages_table();
		$status   = 'all' === $args['status'] ? '' : (string) $args['status'];
		$search   = (string) $args['search'];
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$dept     = (string) $args['department'];
		$agent    = (int) $args['agent_id'];
		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) * $per_page );
		$asc      = 'ASC' === strtoupper( (string) $args['order'] ) ? 'asc' : 'desc';

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i t
				WHERE ( ( %s = '' AND t.status <> 'hidden' ) OR t.status = %s )
				AND ( %s = '' OR t.department = %s )
				AND ( %d = 0 OR t.agent_id = %d )
				AND ( %s = '' OR t.name LIKE %s OR t.email LIKE %s OR t.phone LIKE %s
					OR EXISTS ( SELECT 1 FROM %i m WHERE m.thread_id = t.id AND m.body LIKE %s ) )",
				$threads,
				$status,
				$status,
				$dept,
				$dept,
				$agent,
				$agent,
				$search,
				$like,
				$like,
				$like,
				$messages,
				$like
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.*,
					( SELECT m.body FROM %i m WHERE m.thread_id = t.id ORDER BY m.id DESC LIMIT 1 ) AS last_body,
					( SELECT COUNT(*) FROM %i m2 WHERE m2.thread_id = t.id ) AS message_count
				FROM %i t
				WHERE ( ( %s = '' AND t.status <> 'hidden' ) OR t.status = %s )
				AND ( %s = '' OR t.department = %s )
				AND ( %d = 0 OR t.agent_id = %d )
				AND ( %s = '' OR t.name LIKE %s OR t.email LIKE %s OR t.phone LIKE %s
					OR EXISTS ( SELECT 1 FROM %i m3 WHERE m3.thread_id = t.id AND m3.body LIKE %s ) )
				ORDER BY
					CASE WHEN %s = 'asc' THEN t.updated_at END ASC,
					t.updated_at DESC,
					t.id DESC
				LIMIT %d OFFSET %d",
				$messages,
				$messages,
				$threads,
				$status,
				$status,
				$dept,
				$dept,
				$agent,
				$agent,
				$search,
				$like,
				$like,
				$like,
				$messages,
				$like,
				$asc,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Counts threads per status.
	 *
	 * @return array status => count
	 */
	public static function status_counts() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', self::threads_table() ), ARRAY_A );
		$out  = array_fill_keys( self::STATUSES, 0 );
		foreach ( (array) $rows as $row ) {
			if ( isset( $out[ $row['status'] ] ) ) {
				$out[ $row['status'] ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/**
	 * Stats for the last N days.
	 *
	 * @param int $days Days back.
	 * @return array
	 */
	public static function stats( $days ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * (int) $days );

		$chats = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'hidden'", self::threads_table(), $since ) );
		$leads = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'hidden' AND ( email <> '' OR phone <> '' )", self::threads_table(), $since ) );
		$after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'hidden' AND after_hours = 1", self::threads_table(), $since ) );
		$quick = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND type = 'faq'", self::events_table(), $since ) );

		return array(
			'chats'       => $chats,
			'leads'       => $leads,
			'after_hours' => $after,
			'quick'       => $quick,
		);
	}

	/**
	 * Threads for one email address (privacy tools).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function by_email( $email ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC', self::threads_table(), $email ), ARRAY_A );
	}

	/**
	 * Removes a thread and its messages for good (privacy eraser and retention).
	 *
	 * @param int $id Thread id.
	 * @return bool
	 */
	public static function erase_thread( $id ) {
		global $wpdb;
		$wpdb->delete( self::messages_table(), array( 'thread_id' => (int) $id ), array( '%d' ) );
		return (bool) $wpdb->delete( self::threads_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Daily cleanup: removes conversations older than the retention setting (0 keeps everything)
	 * and events older than two years.
	 *
	 * @return int Threads removed.
	 */
	public static function cleanup() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::events_table(), gmdate( 'Y-m-d H:i:s', time() - 2 * YEAR_IN_SECONDS ) ) );
		$days = (int) Magna_WSC_Settings::value( 'retention_days' );
		if ( $days < 1 ) {
			return 0;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE updated_at < %s LIMIT 500', self::threads_table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$n   = 0;
		foreach ( (array) $ids as $id ) {
			$n += self::erase_thread( (int) $id ) ? 1 : 0;
		}
		return $n;
	}
}
