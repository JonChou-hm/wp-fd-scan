<?php
/**
 * Stores Content Security Policy reports in a log file.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Receives browser reports and shows them to the administrator.
 *
 * @since 1.0.0
 */
class Reports {

	/**
	 * Registers the public report endpoint.
	 *
	 * Browsers send these reports without a WordPress session, so the route
 * cannot require a logged-in user. It only stores a short summary in a
 * log file, and only while reporting is turned on.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register_route(): void {
		register_rest_route(
			'jmwsh/v1',
			'/csp-report',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'collect' ),
				'permission_callback' => array( self::class, 'allow_browser_report' ),
			)
		);
	}

	/**
	 * Whether the browser may submit a report right now.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function allow_browser_report(): bool {
		$settings = Settings::get();

		return ! empty( $settings['enabled'] ) && ! empty( $settings['reporting'] );
	}

	/**
	 * Stores a sanitized summary of one report.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public static function collect( $request ) {
		if ( ! $request instanceof \WP_REST_Request ) {
			return new \WP_REST_Response( null, 400 );
		}

		if ( self::is_rate_limited() ) {
			return new \WP_REST_Response( null, 429 );
		}

		$body = $request->get_body();

		if ( strlen( $body ) > 8192 ) {
			return new \WP_REST_Response( null, 413 );
		}

		$type  = $request->get_content_type();
		$value = is_array( $type ) && isset( $type['value'] ) ? $type['value'] : '';

		if ( ! in_array( $value, array( 'application/csp-report', 'application/reports+json', 'application/json' ), true ) ) {
			return new \WP_REST_Response( null, 204 );
		}

		$payload = json_decode( $body, true );

		if ( ! is_array( $payload ) ) {
			return new \WP_REST_Response( null, 204 );
		}

		foreach ( self::entries_from_payload( $payload ) as $entry ) {
			self::remember( $entry );
		}

		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Folder that holds the log, inside the uploads directory.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function directory(): string {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $uploads['basedir'] ) . 'jm-website-security-hardening';
	}

	/**
	 * Absolute path of the log file.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function file(): string {
		$directory = self::directory();

		if ( '' === $directory ) {
			return '';
		}

		return $directory . '/csp.log';
	}

	/**
	 * Log path relative to the WordPress directory.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function relative_path(): string {
		$file = self::file();

		if ( '' === $file ) {
			return '';
		}

		$relative = str_replace( trailingslashit( wp_normalize_path( ABSPATH ) ), '', wp_normalize_path( $file ) );

		return ltrim( $relative, '/' );
	}

	/**
	 * Saved reports, newest first.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		self::discard_database_copy();

		$file = self::file();

		if ( '' === $file || ! is_readable( $file ) ) {
			return array();
		}

		$raw = file_get_contents( $file );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		if ( strlen( $raw ) > 200000 ) {
			$raw = substr( $raw, 0, 200000 );
		}

		$items = array();

		foreach ( explode( "\n", $raw ) as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$item = json_decode( $line, true );

			if ( is_array( $item ) ) {
				$items[] = $item;
			}

			if ( count( $items ) >= 40 ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * Deletes the saved reports.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function clear(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You are not allowed to do this.', 'jm-website-security-hardening' ),
				'',
				array( 'response' => 403 )
			);
		}

		check_admin_referer( 'jmwsh_clear_reports' );
		self::discard_database_copy();

		$file = self::file();

		if ( '' !== $file && is_file( $file ) ) {
			wp_delete_file( $file );
		}

		wp_safe_redirect( admin_url( 'options-general.php?page=jmwsh-website-security' ) );
		exit;
	}

	/**
	 * Lets the page visit collect notes without the short rate limit.
	 *
	 * The window closes itself if the visit is abandoned.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function pause_rate_limit(): void {
		set_transient( 'jmwsh_scan_open', 1, 20 * MINUTE_IN_SECONDS );
	}

	/**
	 * Restores the normal report rate limit.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function resume_rate_limit(): void {
		delete_transient( 'jmwsh_scan_open' );
	}

	/**
	 * Whether this address has sent too many reports in a short time.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function is_rate_limited(): bool {
		if ( get_transient( 'jmwsh_scan_open' ) ) {
			return false;
		}

		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = 'unknown';
		}

		$key   = 'jmwsh_rl_' . wp_hash( $ip );
		$count = (int) get_transient( $key );

		if ( $count > 30 ) {
			return true;
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		return false;
	}

	/**
	 * Reads both the legacy and the newer report formats.
	 *
	 * @since 1.0.0
	 *
	 * @param array $payload Decoded JSON.
	 * @return array<int, array<string, string>>
	 */
	private static function entries_from_payload( array $payload ): array {
		$entries = array();

		if ( isset( $payload['csp-report'] ) && is_array( $payload['csp-report'] ) ) {
			$entry = self::entry_from_report( $payload['csp-report'], false );

			if ( array() !== $entry ) {
				$entries[] = $entry;
			}

			return $entries;
		}

		$reports = isset( $payload[0] ) ? $payload : array( $payload );

		foreach ( $reports as $report ) {
			if ( ! is_array( $report ) ) {
				continue;
			}

			$body  = isset( $report['body'] ) && is_array( $report['body'] ) ? $report['body'] : $report;
			$entry = self::entry_from_report( $body, true );

			if ( array() !== $entry ) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}

	/**
	 * One stored row, or an empty array when the report is not useful.
	 *
	 * @since 1.0.0
	 *
	 * @param array $report     Report body.
	 * @param bool  $newer_keys Whether the newer field names are expected.
	 * @return array<string, string>
	 */
	private static function entry_from_report( array $report, bool $newer_keys ): array {
		if ( $newer_keys ) {
			$directive = $report['effectiveDirective'] ?? ( $report['violatedDirective'] ?? '' );
			$blocked   = $report['blockedURL'] ?? '';
			$document  = $report['documentURL'] ?? '';
		} else {
			$directive = $report['effective-directive'] ?? ( $report['violated-directive'] ?? '' );
			$blocked   = $report['blocked-uri'] ?? '';
			$document  = $report['document-uri'] ?? '';
		}

		$directive = is_string( $directive ) ? strtolower( $directive ) : '';
		$directive = explode( ' ', $directive, 2 )[0];

		if ( ! preg_match( '/^[a-z0-9-]{1,40}$/', $directive ) ) {
			return array();
		}

		$document = self::clip( is_string( $document ) ? $document : '' );
		$document = remove_query_arg( 'jmwsh_probe', $document );
		$host     = wp_parse_url( $document, PHP_URL_HOST );

		if ( ! is_string( $host ) || ! in_array( strtolower( $host ), Sources::site_hosts(), true ) ) {
			return array();
		}

		return array(
			'directive' => $directive,
			'blocked'   => self::clip( is_string( $blocked ) ? $blocked : '' ),
			'document'  => $document,
		);
	}

	/**
	 * Stores one blocked address found while visiting a page.
	 *
	 * @since 1.0.0
	 *
	 * @param string $directive CSP directive, such as img-src.
	 * @param string $blocked   Address that the policy would block.
	 * @param string $document  Page that asked for the address.
	 * @return void
	 */
	public static function note( string $directive, string $blocked, string $document ): void {
		if ( ! self::allow_browser_report() ) {
			return;
		}

		$entry = self::entry_from_report(
			array(
				'effective-directive' => $directive,
				'blocked-uri'         => $blocked,
				'document-uri'        => $document,
			),
			false
		);

		if ( array() === $entry ) {
			return;
		}

		self::remember( $entry );
	}

	/**
	 * Keeps one note per image file.
	 *
	 * A page lists the same picture at several sizes. A visit would otherwise
	 * store each size, and store that set again on every page that shares it.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function collapse_images(): void {
		$items = self::all();
		$kept  = array();
		$seen  = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( isset( $item['directive'] ) && 'img-src' === $item['directive'] ) {
				$file = self::image_file( isset( $item['blocked'] ) ? (string) $item['blocked'] : '' );

				if ( isset( $seen[ $file ] ) ) {
					continue;
				}

				$seen[ $file ] = true;
			}

			$kept[] = $item;
		}

		if ( count( $kept ) !== count( $items ) ) {
			self::save( array_values( $kept ) );
		}
	}

	/**
	 * Whether two notes point at the same image file, ignoring its size.
	 *
	 * @since 1.0.0
	 *
	 * @param array $item  Stored note.
	 * @param array $entry Incoming note.
	 * @return bool
	 */
	private static function same_image_file( array $item, array $entry ): bool {
		if ( ( $item['directive'] ?? '' ) !== 'img-src' || ( $entry['directive'] ?? '' ) !== 'img-src' ) {
			return false;
		}

		$file = self::image_file( isset( $entry['blocked'] ) ? (string) $entry['blocked'] : '' );

		return '' !== $file && $file === self::image_file( isset( $item['blocked'] ) ? (string) $item['blocked'] : '' );
	}

	/**
	 * Image identity without the query that only changes its pixel size.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url Image address.
	 * @return string
	 */
	private static function image_file( string $url ): string {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $url;
		}

		$file = strtolower( (string) ( $parts['scheme'] ?? 'https' ) ) . '://' . strtolower( (string) $parts['host'] );

		if ( isset( $parts['port'] ) ) {
			$file .= ':' . (int) $parts['port'];
		}

		return $file . (string) ( $parts['path'] ?? '/' );
	}

	/**
	 * Adds a row or increases the count of the same event.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $entry Report summary.
	 * @return void
	 */
	private static function remember( array $entry ): void {
		$items = self::all();
		$now   = time();

		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( get_transient( 'jmwsh_scan_open' ) && self::same_image_file( $item, $entry ) ) {
				return;
			}

			$same_directive = isset( $item['directive'] ) && $item['directive'] === $entry['directive'];
			$same_blocked   = isset( $item['blocked'] ) && $item['blocked'] === $entry['blocked'];
			$same_document  = isset( $item['document'] ) && $item['document'] === $entry['document'];

			if ( $same_directive && $same_blocked && $same_document ) {
				$seen_at = isset( $item['time'] ) ? (int) $item['time'] : 0;
				$repeat  = get_transient( 'jmwsh_scan_open' ) && ( $now - $seen_at ) < 30;

				if ( ! $repeat ) {
					$item['count'] = isset( $item['count'] ) ? ( (int) $item['count'] + 1 ) : 2;
				}

				$item['time'] = $now;
				unset( $items[ $index ] );
				array_unshift( $items, $item );
				self::save( array_values( $items ) );
				return;
			}
		}

		array_unshift(
			$items,
			array(
				'time'      => $now,
				'directive' => $entry['directive'],
				'blocked'   => $entry['blocked'],
				'document'  => $entry['document'],
				'count'     => 1,
			)
		);

		self::save( array_slice( $items, 0, 40 ) );
	}

	/**
	 * Rewrites the log. Only the latest notes are kept.
	 *
	 * @since 1.0.0
	 *
	 * @param array $items Report rows.
	 * @return void
	 */
	private static function save( array $items ): void {
		if ( ! self::ensure_storage() ) {
			return;
		}

		$lines = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$encoded = wp_json_encode( $item );

			if ( is_string( $encoded ) ) {
				$lines[] = $encoded;
			}
		}

		$body = implode( "\n", $lines );

		if ( '' !== $body ) {
			$body .= "\n";
		}

		file_put_contents( self::file(), $body, LOCK_EX );
		self::discard_database_copy();
	}

	/**
	 * Creates the log folder and blocks visitors from reading it on Apache.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function ensure_storage(): bool {
		$directory = self::directory();

		if ( '' === $directory || ! wp_mkdir_p( $directory ) ) {
			return false;
		}

		$index = $directory . '/index.php';

		if ( ! is_file( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		$htaccess = $directory . '/.htaccess';

		if ( ! is_file( $htaccess ) ) {
			$rules  = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
			$rules .= "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			file_put_contents( $htaccess, $rules );
		}

		return true;
	}

	/**
	 * Removes notes saved by older versions in the database.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function discard_database_copy(): void {
		if ( false !== get_option( REPORTS, false ) ) {
			delete_option( REPORTS );
		}
	}

	/**
	 * Deletes the log folder when the plugin is uninstalled.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function delete_storage(): void {
		delete_option( 'jmwsh_reports' );

		$directory = self::directory();

		if ( '' === $directory || ! is_dir( $directory ) ) {
			return;
		}

		foreach ( array( 'csp.log', 'index.php', '.htaccess' ) as $name ) {
			$path = $directory . '/' . $name;

			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}

		// Removing this plugin's now-empty uploads folder. WP_Filesystem is a poor fit during uninstall.
		rmdir( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Single-line text, limited in length.
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function clip( string $value ): string {
		$value = sanitize_text_field( $value );

		if ( strlen( $value ) > 300 ) {
			$value = substr( $value, 0, 300 );
		}

		return $value;
	}
}
