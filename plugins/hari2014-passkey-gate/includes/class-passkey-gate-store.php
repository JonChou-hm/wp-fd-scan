<?php
/**
 * Database layer for stored passkeys.
 *
 * @package PasskeyGate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Credential store.
 */
class Passkey_Gate_Store {

	const DB_VERSION = '1.0';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'passkey_gate_credentials';
	}

	/**
	 * Create / upgrade the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$t       = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				credential_id varchar(1400) NOT NULL,
				credential_hash char(64) NOT NULL,
				public_key text NOT NULL,
				alg smallint(6) NOT NULL,
				sign_count bigint(20) unsigned NOT NULL DEFAULT 0,
				aaguid varchar(36) NOT NULL DEFAULT '',
				name varchar(100) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				last_used datetime NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY credential_hash (credential_hash),
				KEY user_id (user_id)
			) {$charset};"
		);
		update_option( 'passkey_gate_db_version', self::DB_VERSION, false );
	}

	/**
	 * Self-healing: recreate table if missing or outdated.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		global $wpdb;
		$t = self::table();
		if ( get_option( 'passkey_gate_db_version' ) !== self::DB_VERSION
			|| $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::install();
		}
	}

	/**
	 * Hash for credential lookup.
	 *
	 * @param string $cred_id_b64u Base64url credential ID.
	 * @return string
	 */
	public static function hash_id( $cred_id_b64u ) {
		return hash( 'sha256', $cred_id_b64u );
	}

	/**
	 * Find by credential ID.
	 *
	 * @param string $cred_id_b64u Base64url credential ID.
	 * @return object|null
	 */
	public static function find_by_credential( $cred_id_b64u ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE credential_hash = %s", self::hash_id( $cred_id_b64u ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Find by row ID.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Credentials of a user.
	 *
	 * @param int $user_id User ID.
	 * @return object[]
	 */
	public static function for_user( $user_id ) {
		global $wpdb;
		$t = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d ORDER BY created_at ASC", $user_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Count credentials of a user.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function count_for_user( $user_id ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Insert a credential.
	 *
	 * @param int    $user_id User ID.
	 * @param array  $cred    Verified credential.
	 * @param string $name    Display name.
	 * @return int|false Insert ID.
	 */
	public static function insert( $user_id, $cred, $name ) {
		global $wpdb;
		$b64u = Passkey_Gate_WebAuthn::b64u_encode( $cred['credential_id'] );
		$ok   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'user_id'         => (int) $user_id,
				'credential_id'   => $b64u,
				'credential_hash' => self::hash_id( $b64u ),
				'public_key'      => $cred['public_key'],
				'alg'             => (int) $cred['alg'],
				'sign_count'      => (int) $cred['sign_count'],
				'aaguid'          => $cred['aaguid'],
				'name'            => $name,
				'created_at'      => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Update counter and last use.
	 *
	 * @param int $id    Row ID.
	 * @param int $count Counter.
	 * @return void
	 */
	public static function touch( $id, $count ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'sign_count' => (int) $count,
				'last_used'  => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Rename.
	 *
	 * @param int    $id   Row ID.
	 * @param string $name New name.
	 * @return void
	 */
	public static function rename( $id, $name ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'name' => $name ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete one.
	 *
	 * @param int $id Row ID.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete all of a user.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function delete_for_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Paginated list of all credentials (admin overview).
	 *
	 * @param int    $page     Page number.
	 * @param int    $per_page Rows per page.
	 * @param string $search   Search term (user login/email/name).
	 * @return array{rows:object[],total:int}
	 */
	public static function all( $page, $per_page, $search = '' ) {
		global $wpdb;
		$t      = self::table();
		$offset = max( 0, ( (int) $page - 1 ) * (int) $per_page );
		$where  = '1=1';
		$args   = array();
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = '( u.user_login LIKE %s OR u.user_email LIKE %s OR c.name LIKE %s )';
			$args  = array( $like, $like, $like );
		}
		$total_sql = "SELECT COUNT(*) FROM {$t} c LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id WHERE {$where}";
		$rows_sql  = "SELECT c.*, u.user_login, u.user_email FROM {$t} c LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id WHERE {$where} ORDER BY c.created_at DESC LIMIT %d OFFSET %d";
		// phpcs:disable WordPress.DB
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $total_sql, $args ) ) : $wpdb->get_var( $total_sql ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $args, array( (int) $per_page, $offset ) ) ) );
		// phpcs:enable WordPress.DB
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}
}
