<?php
/**
 * Audit log — every adapter write and SEO edit lands here so a fix can be
 * audited / reverted (§6, §9). Backed by a custom table (`frontpagely_log`).
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Logger {

	/**
	 * Create / migrate the log table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = frontpagely_table( 'log' );
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ts BIGINT UNSIGNED NOT NULL,
			actor VARCHAR(40) NOT NULL DEFAULT '',
			action VARCHAR(60) NOT NULL,
			object_type VARCHAR(40) NOT NULL DEFAULT '',
			object_id VARCHAR(64) NOT NULL DEFAULT '',
			detail LONGTEXT NULL,
			reverted TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			KEY ts (ts),
			KEY object_id (object_id)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Record an audited action.
	 *
	 * @param string $action      Short verb, e.g. 'article.publish', 'redirect.add'.
	 * @param array  $args        object_type, object_id, detail (array|scalar), actor.
	 * @return int|false Inserted row id.
	 */
	public static function log( $action, array $args = array() ) {
		global $wpdb;

		$actor = isset( $args['actor'] ) ? (string) $args['actor'] : self::current_actor();
		$detail = array_key_exists( 'detail', $args ) ? $args['detail'] : null;

		if ( null !== $detail ) {
			$detail = wp_json_encode( self::redact_deep( $detail ) );
		}

		$ok = $wpdb->insert(
			frontpagely_table( 'log' ),
			array(
				'ts'          => time(),
				'actor'       => substr( $actor, 0, 40 ),
				'action'      => substr( (string) $action, 0, 60 ),
				'object_type' => substr( (string) ( $args['object_type'] ?? '' ), 0, 40 ),
				'object_id'   => substr( (string) ( $args['object_id'] ?? '' ), 0, 64 ),
				'detail'      => $detail,
				'reverted'    => ! empty( $args['reverted'] ) ? 1 : 0,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d' )
		);

		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Recent log entries for the admin activity view.
	 *
	 * @param int $limit
	 * @param int $offset
	 * @return array<int,array>
	 */
	public static function entries( $limit = 100, $offset = 0 ) {
		global $wpdb;
		$limit  = max( 1, min( 500, (int) $limit ) );
		$offset = max( 0, (int) $offset );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
				frontpagely_table( 'log' ),
				$limit,
				$offset
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Mark a prior log row reverted (used by SEO revert flows).
	 *
	 * @param int $id
	 */
	public static function mark_reverted( $id ) {
		global $wpdb;
		$wpdb->update( frontpagely_table( 'log' ), array( 'reverted' => 1 ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
	}

	/**
	 * Best-effort actor label. Never a bare key; the REST layer passes 'generator'.
	 *
	 * @return string
	 */
	private static function current_actor() {
		if ( is_user_logged_in() ) {
			$u = wp_get_current_user();
			return 'user:' . $u->user_login;
		}
		return 'system';
	}

	/**
	 * Redact anything that looks like a bearer key / token before persisting (§9).
	 * Walks arrays recursively; scrubs known-sensitive keys and long bearer-ish strings.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function redact_deep( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				if ( self::is_sensitive_key( (string) $k ) ) {
					$out[ $k ] = '[redacted]';
				} else {
					$out[ $k ] = self::redact_deep( $v );
				}
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			return self::redact( $value );
		}
		return $value;
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	private static function is_sensitive_key( $key ) {
		$key = strtolower( $key );
		foreach ( array( 'authorization', 'bearer', 'token', 'api_key', 'apikey', 'key', 'secret', 'password' ) as $needle ) {
			if ( false !== strpos( $key, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Scrub bearer keys embedded in free text.
	 *
	 * @param string $str
	 * @return string
	 */
	public static function redact( $str ) {
		$str = preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [redacted]', $str );
		// Frontpagely public key prefix (fork-drift: prearrive_ / frontpagely_).
		$str = preg_replace( '/\b(?:prearrive|frontpagely)_(?:live|test)_(?:sk|rk)_[A-Za-z0-9_\-]+/', '[redacted-key]', $str );
		return $str;
	}
}
