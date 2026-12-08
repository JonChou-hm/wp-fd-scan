<?php
/**
 * Bearer verification, idempotency, optimistic concurrency, rate limiting (§3, §8).
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Auth {

	/** Requests per minute per client IP against the adapter namespace. */
	const RATE_LIMIT = 300;

	/**
	 * Create / migrate the idempotency table (§8).
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = frontpagely_table( 'idempotency' );
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			idem_key VARCHAR(191) NOT NULL,
			article_id BIGINT UNSIGNED NOT NULL,
			op VARCHAR(20) NOT NULL DEFAULT '',
			status SMALLINT UNSIGNED NOT NULL DEFAULT 200,
			created_at BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY idem_key (idem_key)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	// --------------------------------------------------------------- bearer

	/**
	 * REST `permission_callback` for every `/v1/*` adapter route.
	 *
	 * @param WP_REST_Request $request
	 * @return true|WP_Error
	 */
	public static function verify_bearer( $request ) {
		if ( ! self::rate_ok() ) {
			return new WP_Error( 'frontpagely_rate_limited', __( 'Too many requests.', 'frontpagely' ), array( 'status' => 429 ) );
		}

		$key = self::extract_bearer( $request );
		if ( '' === $key ) {
			return new WP_Error( 'frontpagely_unauthorized', __( 'Missing bearer credential.', 'frontpagely' ), array( 'status' => 401 ) );
		}

		if ( ! FRONTPAGELY_Settings::verify_site_key( $key ) ) {
			// Never echo the presented key; log a redacted miss for audit.
			FRONTPAGELY_Logger::log( 'auth.reject', array( 'object_type' => 'auth', 'actor' => 'generator' ) );
			return new WP_Error( 'frontpagely_unauthorized', __( 'Invalid credential.', 'frontpagely' ), array( 'status' => 401 ) );
		}

		// Powers the "connected" state on the settings screen.
		FRONTPAGELY_Settings::mark_seen();

		return true;
	}

	/**
	 * Extract the raw bearer token from the Authorization header.
	 *
	 * @param WP_REST_Request $request
	 * @return string Empty when absent/malformed.
	 */
	public static function extract_bearer( $request ) {
		$header = '';
		if ( $request instanceof WP_REST_Request ) {
			$header = (string) $request->get_header( 'authorization' );
		}
		if ( '' === $header && isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$header = sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) );
		}
		if ( '' === $header && function_exists( 'getallheaders' ) ) {
			foreach ( getallheaders() as $k => $v ) {
				if ( 0 === strcasecmp( $k, 'authorization' ) ) {
					$header = (string) $v;
					break;
				}
			}
		}
		if ( '' === $header ) {
			return '';
		}
		if ( preg_match( '/^\s*Bearer\s+(.+)$/i', $header, $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	// ----------------------------------------------------------- rate limit

	/**
	 * Sliding-ish per-IP counter over a 60s transient window.
	 *
	 * @return bool True when the request is allowed.
	 */
	private static function rate_ok() {
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$bucket = 'frontpagely_rl_' . substr( hash( 'sha256', $ip ), 0, 20 );

		$count = (int) get_transient( $bucket );
		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}
		set_transient( $bucket, $count + 1, MINUTE_IN_SECONDS );
		return true;
	}

	// ---------------------------------------------------------- idempotency

	/**
	 * Look up a previously-committed idempotency key (§8). Rows are recorded
	 * SUCCESS-ONLY, so a hit always maps to a completed mutation. Expired rows
	 * (> TTL) are treated as absent.
	 *
	 * @param string $key
	 * @return array{article_id:int,op:string,status:int}|null
	 */
	public static function idem_lookup( $key ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT article_id, op, status, created_at FROM %i WHERE idem_key = %s',
				frontpagely_table( 'idempotency' ),
				$key
			),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		if ( ( time() - (int) $row['created_at'] ) > FRONTPAGELY_IDEM_TTL ) {
			// Stale — delete so a genuine retry re-attempts and re-records cleanly.
			$wpdb->delete( frontpagely_table( 'idempotency' ), array( 'idem_key' => $key ), array( '%s' ) );
			return null;
		}
		return array(
			'article_id' => (int) $row['article_id'],
			'op'         => (string) $row['op'],
			'status'     => (int) $row['status'],
		);
	}

	/**
	 * Record a key AFTER its mutation committed (§8). Callers hold the per-key
	 * named lock (see idem_lock) so this runs serialized; the ON DUPLICATE KEY
	 * UPDATE also lets a past-TTL retry refresh the stale row rather than no-op.
	 * A 412/5xx must NEVER call this.
	 *
	 * @param string $key
	 * @param int    $article_id
	 * @param string $op
	 * @param int    $status
	 */
	public static function idem_record( $key, $article_id, $op, $status = 200 ) {
		$key = trim( (string) $key );
		if ( '' === $key ) {
			return;
		}
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (idem_key, article_id, op, status, created_at) VALUES (%s, %d, %s, %d, %d)
				 ON DUPLICATE KEY UPDATE article_id = VALUES(article_id), op = VALUES(op), status = VALUES(status), created_at = VALUES(created_at)',
				frontpagely_table( 'idempotency' ),
				$key,
				(int) $article_id,
				substr( (string) $op, 0, 20 ),
				(int) $status,
				time()
			)
		);
	}

	/**
	 * Acquire a per-idempotency-key MySQL named lock so the lookup→mutate→record
	 * sequence is atomic against a concurrent same-key request (§8). Named locks
	 * are connection-scoped, and WordPress uses one $wpdb connection per request,
	 * so two concurrent requests hold two connections and serialize correctly.
	 *
	 * @param string $key
	 * @param int    $timeout Seconds to wait.
	 * @return bool True when the lock was acquired (release it via idem_unlock).
	 */
	public static function idem_lock( $key, $timeout = 10 ) {
		if ( '' === trim( (string) $key ) ) {
			return false;
		}
		global $wpdb;
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name( $key ), (int) $timeout ) );
		return '1' === (string) $got;
	}

	/**
	 * Release a lock taken by idem_lock().
	 *
	 * @param string $key
	 */
	public static function idem_unlock( $key ) {
		if ( '' === trim( (string) $key ) ) {
			return;
		}
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $key ) ) );
	}

	/**
	 * MySQL named-lock identifier (<= 64 chars) derived from the idempotency key.
	 *
	 * @param string $key
	 * @return string
	 */
	private static function lock_name( $key ) {
		return 'frontpagely_idem_' . substr( sha1( (string) $key ), 0, 40 );
	}

	/**
	 * Purge expired idempotency rows (daily cron).
	 */
	public static function gc_idempotency() {
		global $wpdb;
		$cutoff = time() - FRONTPAGELY_IDEM_TTL;
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < %d',
				frontpagely_table( 'idempotency' ),
				$cutoff
			)
		);
	}

	// ----------------------------------------------------------- concurrency

	/**
	 * Normalize an incoming `If-Match` header value (strip weak indicator + quotes).
	 *
	 * @param string $raw
	 * @return string Empty when no precondition supplied.
	 */
	public static function normalize_if_match( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw || '*' === $raw ) {
			return $raw;
		}
		// W/"etag" or "etag" -> etag.
		$raw = preg_replace( '/^W\//i', '', $raw );
		$raw = trim( $raw );
		if ( strlen( $raw ) >= 2 && '"' === $raw[0] && '"' === substr( $raw, -1 ) ) {
			$raw = substr( $raw, 1, -1 );
		}
		return $raw;
	}
}
