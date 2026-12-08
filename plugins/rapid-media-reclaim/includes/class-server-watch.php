<?php
/**
 * Observe missing upload requests that actually reach WordPress.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Server routing is verified by a canary, never inferred from server branding. */
final class Server_Watch {
	const PROBE    = 'safe_media_cleaner_server_probe';
	const VERIFIED = 'safe_media_cleaner_server_verified';
	const GAP      = 'safe_media_cleaner_server_watch_gap';

	/** Register the opt-in missing-file observer. */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 0 );
	}

	/**
	 * Validate a raw missing-request path against the configured uploads URL.
	 *
	 * Decode one canonical URI layer; encoded separators, controls and nested encodings are rejected.
	 *
	 * @param string $uri Raw request URI.
	 * @param string $baseurl Upload base URL.
	 * @return string|null Exact uploads-relative path.
	 */
	public static function request_path( string $uri, string $baseurl ): ?string {
		$raw = explode( '?', $uri, 2 )[0];
		if ( strlen( $uri ) > 4096 || '/' !== substr( $raw, 0, 1 ) || '//' === substr( $raw, 0, 2 ) || preg_match( '/[\\\\\x00-\x20\x7f]|%(?![a-f0-9]{2})|%(?:2f|5c|00)/i', $raw ) ) {
			return null; }
		$path = rawurldecode( $raw );
		if ( preg_match( '/[%\\\\\x00-\x1f\x7f]/', $path ) ) {
			return null; }
		$prefix = rtrim( rawurldecode( (string) wp_parse_url( $baseurl, PHP_URL_PATH ) ), '/' ) . '/';
		if ( 0 !== strpos( $path, $prefix ) ) {
			return null; }
		$relative = substr( $path, strlen( $prefix ) );
		if ( '' === $relative || '/' === substr( $relative, 0, 1 ) || preg_match( '#(^|/)(\.|\.\.|smc-quarantine-[^/]*|rapid-media-reclaim-[^/]*)(/|$)#', $relative ) || false !== strpos( $relative, '//' ) ) {
			return null; }
		return $relative;
	}

	/**
	 * Match only exact manifest source paths within bounded JSON work.
	 *
	 * @param string $relative Upload path.
	 * @param array  $rows Active owner records, capped again here.
	 * @return array Matching owner records without payload paths.
	 */
	public static function matches( string $relative, array $rows ): array {
		$out   = array();
		$bytes = 0;
		foreach ( array_slice( $rows, 0, 500 ) as $row ) {
			$json = (string) ( $row['files'] ?? '' );
			if ( strlen( $json ) > 16384 ) {
				continue;
			}
			$bytes += strlen( $json );
			if ( $bytes > 1048576 ) {
				break;
			}
			$manifest = json_decode( $json, true, 32 );
			if ( ! is_array( $manifest ) || count( $manifest ) > 200 ) {
				continue;
			}
			foreach ( $manifest as $file ) {
				if ( is_array( $file ) && ( $file['from'] ?? null ) === $relative ) {
					$out[] = array(
						'attachment_id' => (int) $row['attachment_id'],
						'bytes'         => max( 0, (int) $row['bytes'] ),
					);
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Report measured routing, not a promise of complete request coverage.
	 *
	 * @return array Mode, verification expiry and most recent coverage gap.
	 */
	public static function status(): array {
		$window  = Routing_Window::status();
		$enabled = ! empty( Settings::get()['request_watch'] );
		return array(
			'mode'                     => ! $enabled ? 'unavailable' : ( $window['start'] && time() < $window['expires'] ? 'verified-PHP' : 'unverified' ),
			'enabled'                  => $enabled,
			'fallback_mode'            => $enabled ? 'browser-only' : 'unavailable',
			'verified_at'              => $window['last_success'],
			'expires_at'               => $window['expires'],
			'coverage_gap_at'          => $window['interrupted_at'],
			'window'                   => $window,
			'effective_scope'          => __( 'Same-origin missing uploads that reach WordPress; periodic GIF canary only.', 'rapid-media-reclaim' ),
			'elapsed_seconds'          => $window['start'] ? max( 0, time() - $window['start'] ) : 0,
			'required_days'            => (int) Settings::get()['quarantine_days'],
			'verified_window_complete' => $window['start'] > 0 && time() < $window['expires'] && time() - $window['start'] >= (int) Settings::get()['quarantine_days'] * DAY_IN_SECONDS,
			'coverage'                 => __( 'Routing canary checks only. No known interruption in routing verification does not mean continuous traffic capture. Other extensions, CDN and browser caches, upstream requests and encoded paths can bypass observation. A total database outage cannot promise durable knowledge of interruptions.', 'rapid-media-reclaim' ),
		);
	}

	/** Standard-layout examples tested in isolated Apache and Nginx; never installed automatically. */
	public static function configuration(): array {
		$prefix = (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_PATH );
		$home   = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '/wp-content/uploads' !== rtrim( $prefix, '/' ) || '/' !== $home ) {
			return array(
				'standard_layout' => false,
				'guidance'        => __( 'This site uses a custom uploads or installation path. Ask your host to route missing uploads to the WordPress front controller and deny every quarantine path, then run the routing test.', 'rapid-media-reclaim' ),
			);
		}
		return array(
			'standard_layout' => true,
			'guidance'        => __( 'Have your hosting administrator adapt these examples to existing rules, validate the configuration and rerun the routing test. Never overwrite a live configuration. A GIF canary does not verify every static/CDN rule.', 'rapid-media-reclaim' ),
			'nginx'           => <<<'NGINX'
# Put these deny rules before general PHP/static regular expressions.
location ~ "^/wp-content/uploads/smc-quarantine-[a-z0-9]{16}/" { deny all; }
location ~* "^/wp-content/uploads/.*\\.php(?:/|$)" { deny all; }
# Adapt your EXISTING static-file rule; do not add a competing rule.
location ~* \.(?:gif|png|jpe?g|webp|avif|svg|txt|pdf|mp4|mp3)$ {
    try_files $uri @safe_media_cleaner_missing_upload;
}
location @safe_media_cleaner_missing_upload {
    if ($uri !~ "^/wp-content/uploads/") { return 404; }
    rewrite ^ /index.php last;
}
NGINX
			,
			'apache'          => <<<'APACHE'
# Review the existing WordPress root rewrite block; do not replace it blindly.
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
APACHE
			,
		);
	}

	/**
	 * Admin-only same-origin missing-image canary; never modifies server config.
	 *
	 * @return array Status or an authorization error.
	 */
	public static function probe(): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array( 'error' => 'forbidden' );
		}
		return self::run_probe();
	}

	/** One bounded native cron check; never impersonates an administrator. */
	public static function cron_probe(): void {
		self::run_probe();
	}

	/**
	 * Private implementation shared by the authorized manual entry and native cron.
	 *
	 * @return array Fresh status.
	 */
	private static function run_probe(): array {
		$id = null;
		try {
			$ticket = Routing_Window::begin();
			if ( null === $ticket ) {
				return self::status();
			}
			$uploads = wp_upload_dir();
			$base    = (string) $uploads['baseurl'];
			if ( self::origin( $base ) !== self::origin( home_url() ) ) {
				Routing_Window::interrupt( 'off_origin_uploads' );
				return self::status();
			}
			$id    = $ticket['pending'];
			$token = wp_generate_password( 40, false, false );
			$path  = 'rapid-media-reclaim-probe-' . $id . '.gif';
			if ( ! self::publish_probe( $id, $token ) ) {
				Routing_Window::finish( $ticket, false );
				return self::status();
			}
			$response = wp_safe_remote_get(
				rtrim( $base, '/' ) . '/' . $path,
				array(
					'timeout'             => 5,
					'redirection'         => 0,
					'cookies'             => array(),
					'headers'             => array( 'Cache-Control' => 'no-cache' ),
					'limit_response_size' => 1024,
				)
			);
			Routing_Window::finish( $ticket, ! is_wp_error( $response ) && 204 === wp_remote_retrieve_response_code( $response ) && hash_equals( hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ), (string) wp_remote_retrieve_header( $response, 'x-rapid-media-reclaim-probe' ) ) );
		} catch ( \Throwable $error ) {
			Routing_Window::interrupt( 'worker_error' );
		} finally {
			if ( null !== $id ) {
				self::clear_probe( $id );
			}
		}
		return self::status();
	}

	/**
	 * Publish a never-reused ticket key directly in the transient database store.
	 * Object caches are deliberately bypassed across publisher/HTTP worker/cleanup.
	 * Bounded maintenance collects abandoned workers' expired keys.
	 *
	 * @param string $id Random routing ticket UUID.
	 * @param string $token Private challenge.
	 * @return bool Fresh publication readback succeeded.
	 */
	private static function publish_probe( string $id, string $token ): bool {
		global $wpdb;
		$name = self::PROBE . '_' . $id;
		$raw  = wp_json_encode(
			array(
				'token'   => $token,
				'expires' => time() + 30,
			)
		);
		self::expire_probes();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Publish both unique rows in one statement; no timeout/value orphan if a worker stops between writes.
		$put = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no'),(%s,%s,'no')", '_transient_timeout_' . $name, (string) ( time() + 30 ), '_transient_' . $name, $raw ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh publication readback, including SQL failure.
		$read = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", '_transient_' . $name ) );
		return 2 === $put && ! $wpdb->last_error && $raw === $read;
	}

	/** Collect a bounded number of expired ticket pairs, even with an external cache. */
	public static function expire_probes(): void {
		global $wpdb;
		$prefix = '_transient_timeout_' . self::PROBE . '_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only this service's expired keys; bounded hourly repair and publication maintenance.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 20", $wpdb->esc_like( $prefix ) . '%', time() ) );
		foreach ( (array) $names as $name ) {
			$id = substr( $name, strlen( $prefix ) );
			if ( preg_match( '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $id ) ) {
				self::clear_probe( $id );
			}
		}
	}

	/**
	 * Delete only this never-reused ticket's rows, even after another probe starts.
	 *
	 * @param string $id Owned UUID; never the shared legacy challenge slot.
	 */
	private static function clear_probe( string $id ): void {
		global $wpdb;
		foreach ( array( '_transient_', '_transient_timeout_' ) as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Ticket-specific cleanup cannot delete a replacement worker's challenge.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s", $prefix . self::PROBE . '_' . $id ) );
		}
	}

	/**
	 * Consume fresh proof atomically; a cached match or a losing DELETE gives none.
	 *
	 * @param string $id Strictly validated request UUID.
	 * @return string Private token on one successful consume, otherwise empty.
	 */
	private static function consume_probe( string $id ): string {
		global $wpdb;
		$name = '_transient_' . self::PROBE . '_' . $id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Public path performs one bounded uncached lookup.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) );
		if ( $wpdb->last_error || ! is_string( $raw ) || strlen( $raw ) > 256 ) {
			return '';
		}
		$probe = json_decode( $raw, true );
		if ( ! is_array( $probe ) || ! is_string( $probe['token'] ?? null ) || ! preg_match( '/^[a-zA-Z0-9]{40}$/D', $probe['token'] ) || ! is_int( $probe['expires'] ?? null ) || time() >= $probe['expires'] || $probe['expires'] > time() + 30 ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Exact-byte atomic consume fences cleanup and competing response handlers.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND BINARY option_value=%s", $name, $raw ) );
		return 1 === $deleted && ! $wpdb->last_error ? $probe['token'] : '';
	}

	/** Observe requests without requiring Origin headers from legitimate hotlinks. */
	public static function handle(): void {
		global $wpdb;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Raw URI is validated strictly before comparison; never rendered.
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$uploads  = wp_upload_dir();
		$settings = Settings::get();
		$prefix   = rtrim( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ), '/' ) . '/rapid-media-reclaim-probe-';
		$path     = explode( '?', $uri, 2 )[0];
		if ( ! empty( $settings['request_watch'] ) && self::origin( $uploads['baseurl'] ) === self::origin( home_url() ) && 0 === strpos( $path, $prefix ) && preg_match( '/^([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})\.gif$/D', substr( $path, strlen( $prefix ) ), $match ) ) {
			$token = self::consume_probe( $match[1] );
			if ( '' !== $token ) {
				nocache_headers();
				header( 'X-Rapid-Media-Reclaim-Probe: ' . hash_hmac( 'sha256', $token, wp_salt( 'nonce' ) ) );
				status_header( 204 );
				exit;
			}
		}
		$relative = self::request_path( $uri, $uploads['baseurl'] );
		if ( empty( $settings['request_watch'] ) || null === $relative || self::origin( $uploads['baseurl'] ) !== self::origin( home_url() ) || ! self::missing_safe_path( $uploads['basedir'], $relative ) ) {
			return;
		}
		$lock = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize evidence against purge before reading active records.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			self::gap( 'operation_lock' );
			return;
		}
		$redirect = '';
		try {
			$rate = get_transient( 'safe_media_cleaner_server_rate' );
			if ( ! is_array( $rate ) || (int) $rate['start'] < time() - 60 ) {
				$rate = array(
					'start' => time(),
					'count' => 0,
				);
			}
			if ( (int) $rate['count'] >= 60 ) {
				self::gap( 'server_rate' );
				return;
			}
			++$rate['count'];
			set_transient( 'safe_media_cleaner_server_rate', $rate, 60 );
			if ( get_transient( 'safe_media_cleaner_server_rate' ) !== $rate ) {
				self::gap( 'rate_persistence' );
				return;
			}
			if ( File_Quarantine::requested( $relative ) ) {
				$redirect = rtrim( $uploads['baseurl'], '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
			}
			$table = Installer::table( 'quarantine' );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal identifier, bounded current recovery state.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT attachment_id,bytes,LEFT(files,%d) AS files FROM {$table} WHERE status=%s ORDER BY id DESC LIMIT 500", 16385, 'quarantined' ), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $rows ) ) {
				self::gap( 'manifest_sql' );
				return;
			}
			$json_bytes = 0;
			foreach ( (array) $rows as $manifest_row ) {
				$length      = strlen( (string) $manifest_row['files'] );
				$json_bytes += $length;
				if ( count( $rows ) >= 500 || $length > 16384 || $json_bytes > 1048576 || ! self::valid_manifest( (string) $manifest_row['files'] ) ) {
					self::gap( 'manifest_bound' );
					break;
				}
			}
			foreach ( self::matches( $relative, (array) $rows ) as $row ) {
				$id = $row['attachment_id'];
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Evidence must persist before restoration; table identifier is internal.
				$written = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hits=hits+1,last_hit_at=%s WHERE attachment_id=%d AND status=%s", gmdate( 'Y-m-d H:i:s' ), $id, 'quarantined' ) );
				update_post_meta( $id, Request_Watcher::SEEN_META, time() );
				Keep::set( array( $id ), true );
				if ( ! $written || ! Request_Watcher::seen( $id ) || ! Keep::is_kept( $id ) ) {
					self::gap( 'hit_persistence' );
				}
				if ( ! $written || empty( $settings['auto_restore'] ) || $row['bytes'] > 67108864 || ! Request_Watcher::is_public( $id ) || count( Index::with_copies( array( $id ) ) ) > 100 ) {
					continue;
				}
				$result = Quarantine::restore( array( $id ) );
				if ( empty( $result['failed'] ) && Upload_Audit::resolve( $uploads['basedir'], $relative ) ) {
					$redirect = rtrim( $uploads['baseurl'], '/' ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
					break;
				}
			}
		} catch ( \Throwable $error ) {
			// Public file requests receive no recovery/database details.
			self::gap( 'server_worker' );
			return;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release this connection's operation lock.
			if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ) ) {
				self::gap( 'operation_unlock' );
			}
		}
		if ( '' !== $redirect ) {
			nocache_headers();
			wp_safe_redirect( $redirect, 302, 'Rapid Media Reclaim' );
			exit;
		}
	}

	/**
	 * Bound and validate manifest work; malformed records mean incomplete observation.
	 *
	 * @param string $json Stored manifest.
	 * @return bool Whether every entry has an exact source path.
	 */
	public static function valid_manifest( string $json ): bool {
		if ( strlen( $json ) > 16384 ) {
			return false;
		}
		$files = json_decode( $json, true, 32 );
		if ( ! is_array( $files ) || count( $files ) > 200 ) {
			return false;
		}
		foreach ( $files as $file ) {
			if ( ! is_array( $file ) || ! is_string( $file['from'] ?? null ) || '' === $file['from'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Retain the legacy diagnostic while invalidating the authoritative epoch.
	 *
	 * @param string $reason Bounded diagnostic code.
	 */
	public static function gap( string $reason ): void {
		update_option( self::GAP, time(), false );
		Routing_Window::interrupt( $reason );
	}

	/**
	 * A missing basename may have only real, non-symlink directory parents.
	 *
	 * @param string $root Upload root.
	 * @param string $relative Validated relative path.
	 * @return bool Whether safe and currently absent.
	 */
	public static function missing_safe_path( string $root, string $relative ): bool {
		$directory = dirname( $relative );
		$parent    = Upload_Audit::resolve( $root, '.' === $directory ? '' : $directory );
		return null !== $parent && is_dir( $parent ) && ! file_exists( $parent . '/' . basename( $relative ) ) && ! is_link( $parent . '/' . basename( $relative ) );
	}

	/**
	 * Normalize origins without assuming server or proxy headers.
	 *
	 * @param string $url Configured URL.
	 * @return string Origin.
	 */
	private static function origin( string $url ): string {
		$parts = wp_parse_url( $url );
		return strtolower( ( $parts['scheme'] ?? '' ) . '://' . ( $parts['host'] ?? '' ) . ':' . ( $parts['port'] ?? ( 'https' === ( $parts['scheme'] ?? '' ) ? 443 : 80 ) ) );
	}
}
