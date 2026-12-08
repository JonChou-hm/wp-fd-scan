<?php
/**
 * Bounded, opt-in browser reports. This does not intercept static HTTP requests.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Request Watcher service. */
final class Request_Watcher {
	const EVIDENCE_OPTION = 'safe_media_cleaner_watch_evidence';
	const RATE_OPTION     = 'safe_media_cleaner_watch_rate';
	const SEEN_META       = '_safe_media_cleaner_watch_seen';
	const CLIENT_LIMIT    = 10;

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register REST routes and permission callbacks.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'rapid-media-reclaim/v1',
			'/watch',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'report' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Public tokens are replayable, bounded hints, never administrator credentials.
	 */
	public static function token(): string {
		// Stable for a whole day so page caches keep serving a valid token.
		$expires = ( (int) floor( time() / DAY_IN_SECONDS ) + 2 ) * DAY_IN_SECONDS;
		return $expires . '.' . hash_hmac( 'sha256', 'smc-watch|' . get_current_blog_id() . '|' . $expires, wp_salt( 'auth' ) );
	}

	/**
	 * Enqueue the assets needed by this screen.
	 */
	public static function enqueue(): void {
		$settings = Settings::get();
		$post     = get_queried_object();
		if ( empty( $settings['request_watch'] ) || is_admin() || is_user_logged_in() || is_preview() || is_feed() || is_404() || ( $post instanceof \WP_Post && ( 'publish' !== $post->post_status || '' !== $post->post_password ) ) ) {
			return; }
		$uploads = wp_upload_dir();
		if ( self::origin( $uploads['baseurl'] ) !== self::origin( home_url() ) ) {
			return; }
		wp_enqueue_script(
			'rapid-media-reclaim-watcher',
			SAFE_MEDIA_CLEANER_URL . 'assets/js/watcher.js',
			array(),
			SAFE_MEDIA_CLEANER_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'rapid-media-reclaim-watcher',
			'safeMediaCleanerWatcher',
			array(
				'endpoint' => rest_url( 'rapid-media-reclaim/v1/watch' ),
				'uploads'  => $uploads['baseurl'],
				'token'    => self::token(),
			)
		);
	}

	/**
	 * Strict URL to uploads-relative path conversion; no filesystem or HTTP access.
	 *
	 * @param mixed $url Url.
	 */
	public static function upload_path( $url ): ?string {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\\\\]/', $url ) ) {
			return null; }
		$parts = wp_parse_url( $url );
		$base  = wp_parse_url( wp_upload_dir()['baseurl'] );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || self::origin( $url ) !== self::origin( home_url() ) || self::origin( $url ) !== self::origin( wp_upload_dir()['baseurl'] ) ) {
			return null; }
		$path   = rawurldecode( $parts['path'] ?? '' );
		$prefix = rtrim( rawurldecode( $base['path'] ?? '' ), '/' ) . '/';
		if ( 0 !== strpos( $path, $prefix ) ) {
			return null; }
		$relative = substr( $path, strlen( $prefix ) );
		if ( '' === $relative || strlen( $relative ) > 255 || preg_match( '/[\x00-\x20\\\\%]/', $relative ) || preg_match( '~(^|/)\.{1,2}(/|$)~', $relative ) || 0 === strpos( $relative, 'smc-quarantine-' ) ) {
			return null; }
		return $relative;
	}

	/**
	 * Return the site origin used by the request watcher.
	 *
	 * @param string $url Url.
	 */
	private static function origin( string $url ): string {
		$p = wp_parse_url( $url );
		if ( ! is_array( $p ) || empty( $p['host'] ) || ! in_array( strtolower( $p['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return ''; }
		$scheme = strtolower( $p['scheme'] );
		return $scheme . '://' . strtolower( $p['host'] ) . ':' . ( $p['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
	}

	/**
	 * Generic response reveals neither matching attachment IDs nor restore outcomes.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function report( \WP_REST_Request $request ): \WP_REST_Response {
		$reply = new \WP_REST_Response( null, 204 );
		$reply->header( 'Cache-Control', 'no-store' );
		$settings = Settings::get();
		if ( empty( $settings['request_watch'] ) || strlen( $request->get_body() ) > 24000 || self::origin( (string) $request->get_header( 'origin' ) ) !== self::origin( home_url() ) ) {
			return $reply; }
		$data = $request->get_json_params();
		if ( ! is_array( $data ) || ! is_string( $data['token'] ?? null ) || ! preg_match( '/^(\d{10})\.([a-f0-9]{64})$/D', $data['token'], $m ) || (int) $m[1] < time() || (int) $m[1] > time() + 2 * DAY_IN_SECONDS || ! hash_equals( hash_hmac( 'sha256', 'smc-watch|' . get_current_blog_id() . '|' . $m[1], wp_salt( 'auth' ) ), $m[2] ) || ! is_array( $data['urls'] ?? null ) || count( $data['urls'] ) > 10 || ! $data['urls'] ) {
			return $reply; }
		$paths = array();
		foreach ( $data['urls'] as $url ) {
			$path = self::upload_path( $url );
			if ( null === $path ) {
				return $reply;
			} $paths[ strtolower( $path ) ] = true; }
		global $wpdb;
		$lock = 'safe_media_cleaner_watch_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			Server_Watch::gap( 'browser_lock' );
			return $reply; }
		try {
			wp_cache_delete( self::RATE_OPTION, 'options' );
			$rate   = get_option( self::RATE_OPTION, array() );
			$minute = (int) floor( time() / 60 );
			$count  = (int) ( ( $rate['minute'] ?? 0 ) === $minute ? ( $rate['count'] ?? 0 ) : 0 );
			if ( $count >= 60 || ! self::client_allowed() ) {
				Server_Watch::gap( 'browser_rate' );
				return $reply; }
			$new_rate = array(
				'minute' => $minute,
				'count'  => $count + 1,
			);
			update_option( self::RATE_OPTION, $new_rate, false );
			wp_cache_delete( self::RATE_OPTION, 'options' );
			if ( get_option( self::RATE_OPTION ) !== $new_rate ) {
				Server_Watch::gap( 'browser_rate_persistence' );
				return $reply; }
			$ids           = array();
			$manifest_rows = self::manifest_rows();
			foreach ( array_keys( $paths ) as $path ) {
				File_Quarantine::requested( $path );
				$ids = array_merge( $ids, self::matching_ids( $path, $manifest_rows ) ); }
			if ( count( array_unique( $ids ) ) > 100 ) {
				Server_Watch::gap( 'browser_owner_bound' );
			}
			// Anonymous reports only count for media a visitor could actually see.
			$ids = array_values( array_filter( array_slice( array_unique( $ids ), 0, 100 ), array( __CLASS__, 'is_public' ) ) );
			// One timestamp per attachment: bounded by the library, never evicted
			// by other reports, and replayed into every new scan.
			foreach ( $ids as $id ) {
				update_post_meta( $id, self::SEEN_META, time() );
				if ( ! self::seen( $id ) ) {
					Server_Watch::gap( 'browser_hit_persistence' );
				}
			}
			foreach ( array_unique( array_filter( array( Scan_Runner::current_generation(), Scan_Runner::building_generation() ) ) ) as $generation ) {
				self::write_evidence( $ids, (int) $generation ); }
			foreach ( $ids as $id ) {
				$written = $wpdb->query( $wpdb->prepare( 'UPDATE ' . Installer::table( 'quarantine' ) . " SET hits=hits+1,last_hit_at=%s WHERE attachment_id=%d AND status='quarantined'", gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
				if ( false === $written || $wpdb->last_error ) {
					Server_Watch::gap( 'browser_hit_sql' );
				}
			}
			if ( ! empty( $settings['auto_restore'] ) && $ids ) {
				self::restore_bounded( $manifest_rows, $paths, $ids ); }
		} catch ( \Throwable $error ) {
			// Public callers receive no database details or quarantine state.
			Server_Watch::gap( 'browser_worker' );
			return $reply;
		} finally {
			if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A failed unlock is a known interruption, never a cached result.
				Server_Watch::gap( 'browser_unlock' );
			}
		}
		return $reply;
	}

	/**
	 * Last time a browser reported this attachment, or 0.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function seen( int $id ): int {
		wp_cache_delete( $id, 'post_meta' );
		return (int) get_post_meta( $id, self::SEEN_META, true );
	}

	/**
	 * True for media an anonymous visitor could see: unattached, or attached to
	 * published, non-password-protected content.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function is_public( $id ): bool {
		$post = get_post( (int) $id );
		if ( ! $post || 'attachment' !== $post->post_type || ! in_array( $post->post_status, array( 'inherit', 'publish' ), true ) ) {
			return false;
		}
		if ( ! $post->post_parent ) {
			return true;
		}
		$parent = get_post( $post->post_parent );
		return $parent && 'publish' === $parent->post_status && '' === $parent->post_password;
	}

	/**
	 * Per-visitor bucket next to the site-wide limit, so one client cannot use
	 * up every report. Keeps only a salted hash of the IP, for one minute.
	 */
	private static function client_allowed(): bool {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'safe_media_cleaner_wc_' . substr( wp_hash( 'watch|' . $ip ), 0, 20 );
		$count = (int) get_transient( $key );
		if ( $count >= self::CLIENT_LIMIT ) {
			return false;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		if ( (int) get_transient( $key ) !== $count + 1 ) {
			Server_Watch::gap( 'browser_client_rate_persistence' );
			return false;
		}
		return true;
	}

	/**
	 * Bound transfer and decoding independently of administrator-created manifest size.
	 */
	private static function manifest_rows(): array {
		global $wpdb;
		$table = Installer::table( 'quarantine' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id,bytes,LEFT(files,%d) AS files FROM {$table} WHERE status=%s ORDER BY id DESC LIMIT 500", 16385, 'quarantined' ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) >= 500 ) {
			Server_Watch::gap( 'browser_manifest_sql_or_bound' );
		}
		$out   = array();
		$bytes = 0;
		foreach ( (array) $rows as $row ) {
			$length = strlen( $row['files'] );
			if ( $length > 16384 ) {
				Server_Watch::gap( 'browser_manifest_bound' );
				continue; }
			if ( $bytes + $length > 1048576 ) {
				Server_Watch::gap( 'browser_manifest_bound' );
				break; }
			$bytes          += $length;
			$row['manifest'] = json_decode( $row['files'], true, 32 );
			if ( ! Server_Watch::valid_manifest( (string) $row['files'] ) ) {
				Server_Watch::gap( 'browser_manifest_invalid' );
				continue;
			}
			unset( $row['files'] );
			if ( is_array( $row['manifest'] ) ) {
				$out[] = $row; }
		}
		return $out;
	}

	/**
	 * Only bounded, recognized payload owners may trigger public filesystem work.
	 *
	 * @param array $rows Rows.
	 * @param array $paths Paths.
	 * @param array $public_ids Public attachment IDs.
	 */
	private static function restore_bounded( array $rows, array $paths, array $public_ids ): void {
		$public    = array_flip( array_map( 'intval', $public_ids ) );
		$remaining = 64 * MB_IN_BYTES;
		$owners    = 0;
		foreach ( $rows as $row ) {
			$files = $row['manifest'];
			if ( ! is_array( $files ) || ! $files || (int) $row['bytes'] > $remaining ) {
				continue; }
			$matched = false;
			foreach ( $files as $file ) {
				if ( is_array( $file ) && isset( $paths[ strtolower( (string) ( $file['from'] ?? '' ) ) ] ) ) {
					$matched = true;
					break; }
			}
			if ( ! $matched || ! isset( $public[ (int) $row['attachment_id'] ] ) || count( Index::with_copies( array( (int) $row['attachment_id'] ) ) ) > 100 ) {
				continue; }
			$remaining -= (int) $row['bytes'];
			Quarantine::restore( array( (int) $row['attachment_id'] ) );
			if ( ++$owners >= 10 ) {
				break; }
		}
	}

	/**
	 * Resolve uploaded paths to indexed attachment IDs.
	 *
	 * @param string $path Path.
	 * @param array  $rows Rows.
	 */
	private static function matching_ids( string $path, array $rows ): array {
		global $wpdb;
		$files      = Installer::table( 'files' );
		$generation = Scan_Runner::current_generation();
		$ids        = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT attachment_id FROM {$files} WHERE path = %s AND generation=%d LIMIT 100", strtolower( $path ), $generation ) ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
		if ( $wpdb->last_error || count( (array) $ids ) >= 100 ) {
			Server_Watch::gap( 'browser_lookup_sql_or_bound' );
		}
		// Quarantined files can be absent from a later file map. Bound manifest work.
		foreach ( $rows as $row ) {
			$manifest = $row['manifest'];
			if ( ! is_array( $manifest ) ) {
				continue; }
			foreach ( $manifest as $file ) {
				if ( is_array( $file ) && strtolower( (string) ( $file['from'] ?? '' ) ) === strtolower( $path ) ) {
					$ids[] = (int) $row['attachment_id'];
					break; }
			}
		}
		return Index::with_copies( array_map( 'intval', $ids ) );
	}

	/**
	 * Reapply bounded evidence after a new generation has built its file map.
	 *
	 * @param int $generation Generation.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	public static function replay( int $generation ): void {
		global $wpdb;
		$lock = 'safe_media_cleaner_watch_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
			throw new \RuntimeException( __( 'Browser evidence is busy; retry the scan.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data; REST JSON or the admin render boundary escapes output.
		try {
			$cursor = 0;
			do {
				$chunk = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id > %d ORDER BY post_id LIMIT 500", self::SEEN_META, $cursor ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current evidence in bounded batches.
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Could not read browser usage evidence.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal error, escaped at the render boundary.
				}
				self::write_evidence( Index::with_copies( $chunk ), $generation );
				if ( $chunk ) {
					$cursor = max( $chunk );
				}
				$count = count( $chunk );
			} while ( 500 === $count );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks must execute against the live connection and cannot be cached.
	}

	/**
	 * Record browser-observed usage evidence.
	 *
	 * @param array $ids Ids.
	 * @param int   $generation Generation.
	 * @throws \RuntimeException When the operation cannot safely complete.
	 */
	private static function write_evidence( array $ids, int $generation ): void {
		Status_Index::write(
			array( $generation ),
			static function () use ( $ids, $generation ) {
				self::write_evidence_rows( $ids, $generation );
			}
		);
	}

	/**
	 * Write observed evidence.
	 *
	 * @param array $ids IDs.
	 * @param int   $generation Generation.
	 * @throws \RuntimeException Evidence write failed.
	 */
	private static function write_evidence_rows( array $ids, int $generation ): void {
		global $wpdb;
		if ( $generation < 1 ) {
			return; }
		$table = Installer::table( 'refs' );
		foreach ( $ids as $id ) {
			if ( 'attachment' !== get_post_type( $id ) ) {
				continue; }
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (attachment_id,strength,source_type,source_id,source_key,context,match_type,generation) SELECT %d,'strong','request_watch',0,'browser',%s,'url',%d WHERE NOT EXISTS (SELECT 1 FROM {$table} r WHERE r.attachment_id=%d AND r.generation=%d AND r.source_type='request_watch')", $id, __( 'Public browser media error report', 'rapid-media-reclaim' ), $generation, $id, $generation ) ) ) { // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom index/recovery query requires current database state; identifiers are internal, values are prepared or integer-normalized.
				throw new \RuntimeException( __( 'Could not preserve browser usage evidence.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data; REST JSON or the admin render boundary escapes output.
		}
	}
}
