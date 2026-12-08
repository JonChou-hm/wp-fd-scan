<?php
/**
 * Limits which sites can display files hosted here.
 *
 * @package Jmwsh
 * @since   1.0.0
 */

namespace Jmwsh;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Protects uploaded images with server rules written through WordPress APIs.
 *
 * On Apache and LiteSpeed every rule lives in the site-root `.htaccess`:
 * rewrite lines also go through {@see 'mod_rewrite_rules'}, and the full
 * block (including headers for static files) is written with
 * {@see insert_with_markers()}. On nginx the settings screen shows the
 * equivalent configuration to paste into the server block.
 *
 * @since 1.0.0
 */
class Hotlink {

	/**
	 * Marker used around rules outside the WordPress rewrite block.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private const MARKER = 'JMWSH';

	/**
	 * Registers the WordPress filters that own the server rules.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'mod_rewrite_rules', array( self::class, 'filter_mod_rewrite_rules' ) );
	}

	/**
	 * Applies rules after an existing option changes.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $old Previous value.
	 * @param mixed $new New value.
	 * @return void
	 */
	public static function sync_updated( $old, $new ): void {
		unset( $old );
		self::sync( $new );
	}

	/**
	 * Applies rules when the option is created.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Option value.
	 * @return void
	 */
	public static function sync_added( $name, $value ): void {
		unset( $name );
		self::sync( $value );
	}

	/**
	 * Writes or clears root .htaccess rules to match the saved answers.
	 *
	 * Always attempts a root `.htaccess` write when protection is on and the file
	 * is writable. Detection helpers must not skip the write: many hosts report
	 * nginx in SERVER_SOFTWARE or fail `got_mod_rewrite()` while still honoring
	 * a root `.htaccess`.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $settings Settings just saved.
	 * @return void
	 */
	public static function sync( $settings ): void {
		self::restore_misplaced_images();
		self::clear_legacy_uploads_markers();

		$active = is_array( $settings ) && self::protection_active( $settings );

		if ( ! $active ) {
			self::clear_marker_rules();
			self::flush_home_rewrite_block();
			return;
		}

		// Refresh the WordPress rewrite block first, then write JMWSH last so
		// save_mod_rewrite_rules() cannot leave the file without our markers.
		self::flush_home_rewrite_block();

		$written = false;
		$tried   = array();

		foreach ( self::htaccess_targets() as $file ) {
			$tried[] = $file;

			if ( self::write_marker_file( $file, self::home_marker_rules( $settings ), $settings ) ) {
				$written = true;
			}
		}

		set_transient( 'jmwsh_htaccess_status', self::diagnose(), MINUTE_IN_SECONDS * 30 );

		if ( ! $written ) {
			$paths = array_map( 'wp_normalize_path', $tried );
			$message = sprintf(
				/* translators: %s: absolute .htaccess path(s) the plugin tried to update. */
				__( 'The answers were saved, but WordPress could not update the root .htaccess file (%s). Make that file writable by PHP (often 644 with the same owner as WordPress), then save again. A subdomain is fine; the file that matters is the .htaccess next to wp-config.php for this site, not the parent domain.', 'jm-website-security-hardening' ),
				implode( ', ', $paths )
			);

			add_settings_error( OPTION, 'jmwsh_htaccess', esc_html( $message ), 'warning' );
		}
	}

	/**
	 * Refreshes rules when an older format is still on disk.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function maybe_refresh_rules(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::restore_misplaced_images();
		self::clear_legacy_uploads_markers();

		$settings = Settings::get();

		if ( ! self::protection_active( $settings ) ) {
			return;
		}

		$stale = true;

		foreach ( self::htaccess_targets() as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}

			$contents = file_get_contents( $file );

			if ( ! is_string( $contents ) || str_contains( $contents, 'serve.php' ) ) {
				continue;
			}

			if ( ! str_contains( $contents, '# BEGIN ' . self::MARKER ) ) {
				continue;
			}

			if ( 'site' === ( $settings['downloads']['mode'] ?? '' ) && ! str_contains( $contents, 'Cross-Origin-Resource-Policy' ) ) {
				continue;
			}

			$stale = false;
			break;
		}

		if ( $stale ) {
			self::sync( $settings );
		}
	}

	/**
	 * Removes every rule this plugin wrote.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function remove_rules(): void {
		self::restore_misplaced_images();
		self::clear_marker_rules();
		self::flush_home_rewrite_block();
	}

	/**
	 * Continues restoring media moved by a previous release.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function cron_restore_batch(): void {
		self::restore_misplaced_images( 150 );

		if ( self::private_has_files() ) {
			wp_schedule_single_event( time() + 30, 'jmwsh_restore_batch' );
		}
	}

	/**
	 * Injects hotlink rewrite rules into the home .htaccess WordPress writes.
	 *
	 * @since 1.0.0
	 *
	 * @param string $rules Existing mod_rewrite rules.
	 * @return string
	 */
	public static function filter_mod_rewrite_rules( $rules ) {
		if ( ! is_string( $rules ) || '' === $rules ) {
			return $rules;
		}

		$settings = Settings::get();

		if ( ! self::protection_active( $settings ) ) {
			return $rules;
		}

		$extra = self::home_rewrite_directives( $settings );

		if ( array() === $extra ) {
			return $rules;
		}

		/**
		 * Filters the hotlink rewrite lines added to the home .htaccess file.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $extra    Rewrite directives.
		 * @param array    $settings Plugin settings.
		 * @param string   $rules    Full rules string WordPress is about to write.
		 */
		$filtered = apply_filters( 'jmwsh_mod_rewrite_rules', $extra, $settings, $rules );

		if ( ! is_array( $filtered ) || array() === $filtered ) {
			return $rules;
		}

		$block = implode( "\n", $filtered ) . "\n";

		if ( str_contains( $rules, 'RewriteEngine On' ) ) {
			return preg_replace( '/RewriteEngine On\n/', "RewriteEngine On\n" . $block, $rules, 1 );
		}

		return $block . $rules;
	}

	/**
	 * Blocks image requests that reach WordPress from a site that is not allowed.
	 *
	 * Static files are normally handled by the server rules. This remains as a
	 * fallback when a request is forced through WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function guard_request(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		$settings = Settings::get();

		if ( ! self::protection_active( $settings ) ) {
			return;
		}

		$path = self::request_path();

		if ( '' === $path || ! preg_match( '/\.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$/i', $path ) ) {
			return;
		}

		$uploads = wp_upload_dir();
		$base    = isset( $uploads['baseurl'] ) ? wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) : '';

		if ( ! is_string( $base ) || '' === $base || ! str_starts_with( $path, $base ) ) {
			return;
		}

		if ( Sources::referrer_allowed( Sources::download_patterns( $settings ) ) ) {
			return;
		}

		status_header( 403 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html__( 'Forbidden.', 'jm-website-security-hardening' );
		exit;
	}

	/**
	 * Whether a writable root .htaccess is available for Apache-style rules.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function supports_htaccess(): bool {
		foreach ( self::htaccess_targets() as $file ) {
			if ( self::path_is_writable( $file ) ) {
				return true;
			}
		}

		self::include_misc();

		if ( function_exists( 'got_mod_rewrite' ) && got_mod_rewrite() ) {
			return true;
		}

		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';

		return str_contains( $software, 'apache' ) || str_contains( $software, 'litespeed' );
	}

	/**
	 * Whether a root marker block is currently present.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function rules_present(): bool {
		foreach ( self::htaccess_targets() as $file ) {
			if ( is_readable( $file ) && self::markers_present( $file ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Diagnostic rows for the settings screen when a write fails or looks stale.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{path:string, exists:bool, writable:bool, has_marker:bool}>
	 */
	public static function diagnose(): array {
		$rows = array();

		foreach ( self::htaccess_targets() as $file ) {
			$rows[] = array(
				'path'       => wp_normalize_path( $file ),
				'exists'     => is_file( $file ),
				'writable'   => self::path_is_writable( $file ),
				'has_marker' => is_readable( $file ) && self::markers_present( $file ),
			);
		}

		return $rows;
	}

	/**
	 * Runs a verbose .htaccess write for the settings debug panel.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $force_site When true and downloads mode is Anyone, save “Only this website” first.
	 * @return string[] Log lines.
	 */
	public static function debug_write( bool $force_site = false ): array {
		$log = array();
		$add = static function ( string $line ) use ( &$log ): void {
			$log[] = '[' . gmdate( 'H:i:s' ) . '] ' . $line;
		};

		$add( 'Plugin version: ' . VERSION );
		$add( 'PHP: ' . PHP_VERSION );
		$add( 'ABSPATH: ' . wp_normalize_path( ABSPATH ) );
		$add( 'SERVER_SOFTWARE: ' . ( isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '(empty)' ) );
		$add( 'home_url: ' . home_url( '/' ) );
		$add( 'site_url: ' . site_url( '/' ) );

		self::include_misc();
		$add( 'got_mod_rewrite: ' . ( function_exists( 'got_mod_rewrite' ) && got_mod_rewrite() ? 'yes' : 'no' ) );
		$add( 'supports_htaccess(): ' . ( self::supports_htaccess() ? 'yes' : 'no' ) );
		$add( 'is_nginx(): ' . ( self::is_nginx() ? 'yes' : 'no' ) );

		if ( function_exists( 'get_home_path' ) ) {
			$add( 'get_home_path(): ' . wp_normalize_path( (string) get_home_path() ) );
		} else {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$add( 'get_home_path(): ' . ( function_exists( 'get_home_path' ) ? wp_normalize_path( (string) get_home_path() ) : '(missing)' ) );
		}

		$settings = Settings::get();
		$mode     = isset( $settings['downloads']['mode'] ) ? (string) $settings['downloads']['mode'] : 'anyone';
		$add( 'settings.enabled: ' . ( ! empty( $settings['enabled'] ) ? 'yes' : 'no' ) );
		$add( 'settings.downloads.mode: ' . $mode );
		$add( 'force_site requested: ' . ( $force_site ? 'yes' : 'no' ) );

		if ( $force_site && 'anyone' === $mode ) {
			$add( 'downloads.mode is Anyone — saving Only this website so hotlink rules can be written.' );
			$settings['downloads']['mode'] = 'site';
			// Avoid recursion through sanitize's sync; write once below.
			remove_action( 'update_option_' . OPTION, array( self::class, 'sync_updated' ), 10 );
			remove_action( 'add_option_' . OPTION, array( self::class, 'sync_added' ), 10 );
			update_option( OPTION, $settings, true );
			add_action( 'update_option_' . OPTION, array( self::class, 'sync_updated' ), 10, 2 );
			add_action( 'add_option_' . OPTION, array( self::class, 'sync_added' ), 10, 2 );
			$settings = Settings::get();
			$mode     = isset( $settings['downloads']['mode'] ) ? (string) $settings['downloads']['mode'] : 'anyone';
			$add( 'settings.downloads.mode after force: ' . $mode );
		}

		$add( 'protection_active() for hotlink rules: ' . ( self::protection_active( $settings ) ? 'yes' : 'no' ) );
		$add( 'download host patterns: ' . implode( ', ', Sources::download_patterns( $settings ) ) );

		$targets = self::htaccess_targets();
		$add( 'htaccess targets (' . count( $targets ) . '):' );

		foreach ( $targets as $file ) {
			$perms = is_file( $file ) ? substr( sprintf( '%o', (int) fileperms( $file ) ), -4 ) : '----';
			$owner = function_exists( 'posix_getpwuid' ) && is_file( $file ) ? ( posix_getpwuid( (int) fileowner( $file ) )['name'] ?? (string) fileowner( $file ) ) : ( is_file( $file ) ? (string) fileowner( $file ) : '-' );
			$add(
				'  - ' . wp_normalize_path( $file )
				. ' | exists=' . ( is_file( $file ) ? 'yes' : 'no' )
				. ' | readable=' . ( is_readable( $file ) ? 'yes' : 'no' )
				. ' | is_writable=' . ( is_writable( $file ) || ( ! is_file( $file ) && is_writable( dirname( $file ) ) ) ? 'yes' : 'no' ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
				. ' | path_is_writable=' . ( self::path_is_writable( $file ) ? 'yes' : 'no' )
				. ' | perms=' . $perms
				. ' | owner=' . $owner
				. ' | has_marker=' . ( is_readable( $file ) && self::markers_present( $file ) ? 'yes' : 'no' )
			);
		}

		if ( ! self::protection_active( $settings ) ) {
			$add( 'ACTION: protection is not active — clearing marker blocks (no hotlink rules written).' );
			self::clear_marker_rules();
			self::flush_home_rewrite_block();
			$add( 'clear_marker_rules() + flush_home_rewrite_block() finished.' );
			$add( 'rules_present() after clear: ' . ( self::rules_present() ? 'yes' : 'no' ) );
			$add( 'RESULT: no rules written because enabled is off or downloads mode is Anyone.' );
			return $log;
		}

		$lines = self::home_marker_rules( $settings );
		$add( 'Rule lines to write (' . count( $lines ) . '):' );

		foreach ( $lines as $line ) {
			$add( '  | ' . $line );
		}

		$add( 'Calling flush_home_rewrite_block() first…' );
		self::flush_home_rewrite_block();
		$add( 'flush_home_rewrite_block() finished.' );

		$written = false;

		foreach ( $targets as $file ) {
			$add( '--- Writing ' . wp_normalize_path( $file ) . ' ---' );

			if ( ! self::path_is_writable( $file ) ) {
				$add( 'SKIP: path_is_writable() is false.' );
				continue;
			}

			$before = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
			$add( 'File size before: ' . strlen( $before ) . ' bytes; marker before: ' . ( self::markers_present( $file ) ? 'yes' : 'no' ) );

			self::include_misc();

			if ( ! function_exists( 'insert_with_markers' ) ) {
				$add( 'FAIL: insert_with_markers() is not available.' );
				continue;
			}

			$filtered = apply_filters( 'jmwsh_htaccess_rules', $lines, $settings, $file );
			$safe     = array();

			if ( is_array( $filtered ) ) {
				foreach ( $filtered as $line ) {
					if ( ! is_string( $line ) ) {
						continue;
					}

					$line = str_replace( array( "\r", "\n" ), '', $line );

					if ( '' === $line || str_contains( $line, 'BEGIN ' . self::MARKER ) || str_contains( $line, 'END ' . self::MARKER ) ) {
						continue;
					}

					$safe[] = $line;
				}
			}

			$add( 'Safe lines after filter: ' . count( $safe ) );

			$ok = insert_with_markers( $file, self::MARKER, $safe );
			$add( 'insert_with_markers() returned: ' . ( false === $ok ? 'false' : ( true === $ok ? 'true' : (string) $ok ) ) );

			$after = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
			$add( 'File size after: ' . strlen( $after ) . ' bytes; marker after: ' . ( self::markers_present( $file ) ? 'yes' : 'no' ) );
			$add( 'Bytes changed: ' . ( $before === $after ? 'no' : 'yes' ) );

			if ( false !== $ok && self::markers_present( $file ) ) {
				$written = true;
				$add( 'OK: markers present after write.' );

				if ( preg_match( '/# BEGIN JMWSH.*?# END JMWSH/s', $after, $match ) ) {
					$add( 'Marker block now in file:' );
					foreach ( explode( "\n", $match[0] ) as $block_line ) {
						$add( '  | ' . $block_line );
					}
				}
			} else {
				$add( 'FAIL: markers still missing or insert_with_markers() failed.' );

				$last = error_get_last();

				if ( is_array( $last ) ) {
					$add( 'error_get_last(): ' . wp_json_encode( $last ) );
				}
			}
		}

		$add( 'rules_present() final: ' . ( self::rules_present() ? 'yes' : 'no' ) );
		$add( $written ? 'RESULT: write succeeded.' : 'RESULT: write failed for every target.' );

		return $log;
	}

	/**
	 * Whether this install looks like nginx (no Apache-style .htaccess control).
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_nginx(): bool {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';

		return str_contains( $software, 'nginx' );
	}

	/**
	 * Nginx configuration the administrator can copy into the server block.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	public static function nginx_example( array $settings ): string {
		$uploads = self::uploads_request_path();
		$names   = array( 'none', 'server_names' );

		foreach ( Sources::download_patterns( $settings ) as $pattern ) {
			if ( preg_match( '/^(\*\.)?[a-z0-9.-]+$/', $pattern ) ) {
				$names[] = $pattern;
			}
		}

		$location = '' !== $uploads
			? 'location ~* ^/' . preg_quote( $uploads, '/' ) . '/.*\.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$ {'
			: 'location ~* \.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$ {';

		$lines = array(
			'# JM Website Security Hardening — paste into the nginx server block',
			$location,
			'    valid_referers ' . implode( ' ', array_unique( $names ) ) . ';',
			'    if ($invalid_referer) {',
			'        return 403;',
			'    }',
		);

		if ( isset( $settings['downloads']['mode'] ) && 'site' === $settings['downloads']['mode'] ) {
			$lines[] = '    add_header Cross-Origin-Resource-Policy "same-origin" always;';
		}

		$lines[] = '}';

		return implode( "\n", $lines );
	}

	/**
	 * Whether hotlink limits are turned on.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private static function protection_active( array $settings ): bool {
		$mode = isset( $settings['downloads']['mode'] ) ? $settings['downloads']['mode'] : 'anyone';

		return ! empty( $settings['enabled'] ) && 'anyone' !== $mode;
	}

	/**
	 * Rewrite directives injected into the WordPress rewrite block.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string[]
	 */
	private static function home_rewrite_directives( array $settings ): array {
		$uploads = self::uploads_request_path();

		if ( '' === $uploads ) {
			return array();
		}

		$lines = array(
			'# JM Website Security Hardening image hotlink rules',
			'RewriteCond %{REQUEST_URI} ^/' . preg_quote( $uploads, '/' ) . '/ [NC]',
			'RewriteCond %{HTTP_REFERER} !^$',
		);

		foreach ( Sources::download_patterns( $settings ) as $pattern ) {
			$condition = self::rewrite_condition( $pattern );

			if ( '' !== $condition ) {
				$lines[] = $condition;
			}
		}

		$lines[] = 'RewriteRule \.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$ - [F,L,NC]';

		return $lines;
	}

	/**
	 * Full marker block for the root .htaccess (rewrite + static-file headers).
	 *
	 * Every Apache rule for hotlinking lives here. Cross-Origin-Resource-Policy
	 * is not a rewrite rule, so it cannot live inside `mod_rewrite_rules` alone.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string[]
	 */
	private static function home_marker_rules( array $settings ): array {
		$uploads = self::uploads_request_path();
		$lines   = array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
		);

		if ( '' !== $uploads ) {
			$lines[] = 'RewriteCond %{REQUEST_URI} ^/' . preg_quote( $uploads, '/' ) . '/ [NC]';
		}

		$lines[] = 'RewriteCond %{HTTP_REFERER} !^$';

		foreach ( Sources::download_patterns( $settings ) as $pattern ) {
			$condition = self::rewrite_condition( $pattern );

			if ( '' !== $condition ) {
				$lines[] = $condition;
			}
		}

		$lines[] = 'RewriteRule \.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$ - [F,L,NC]';
		$lines[] = '</IfModule>';

		return array_merge( $lines, self::corp_header_rules( $settings ) );
	}

	/**
	 * Cross-Origin-Resource-Policy lines for "only this website" mode.
	 *
	 * Scoped to the uploads path so a root .htaccess covers media library files.
	 *
	 * @since 1.0.0
	 *
	 * @param array $settings Plugin settings.
	 * @return string[]
	 */
	private static function corp_header_rules( array $settings ): array {
		if ( ! isset( $settings['downloads']['mode'] ) || 'site' !== $settings['downloads']['mode'] ) {
			return array();
		}

		$uploads = self::uploads_request_path();
		$uri     = '' !== $uploads
			? '^/' . preg_quote( $uploads, '/' ) . '/.*\.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$'
			: '\.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$';

		return array(
			'<IfModule mod_setenvif.c>',
			'SetEnvIf Request_URI "' . $uri . '" jmwsh_image',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'Header set Cross-Origin-Resource-Policy "same-origin" env=jmwsh_image',
			'</IfModule>',
		);
	}

	/**
	 * Public path of the uploads directory, without leading or trailing slashes.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function uploads_request_path(): string {
		$uploads = wp_parse_url( content_url( 'uploads' ), PHP_URL_PATH );

		if ( ! is_string( $uploads ) || '' === $uploads ) {
			return '';
		}

		return trim( $uploads, '/' );
	}

	/**
	 * One negative referrer condition.
	 *
	 * @since 1.0.0
	 *
	 * @param string $pattern Host pattern.
	 * @return string
	 */
	private static function rewrite_condition( string $pattern ): string {
		if ( str_starts_with( $pattern, '*.' ) ) {
			$apex = preg_quote( substr( $pattern, 2 ), '/' );

			if ( '' === $apex ) {
				return '';
			}

			return 'RewriteCond %{HTTP_REFERER} !^https?://([a-z0-9-]+\.)+' . $apex . '(:[0-9]+)?([/?#]|$) [NC]';
		}

		$host = preg_quote( $pattern, '/' );

		if ( '' === $host ) {
			return '';
		}

		return 'RewriteCond %{HTTP_REFERER} !^https?://' . $host . '(:[0-9]+)?([/?#]|$) [NC]';
	}

	/**
	 * Asks WordPress to refresh the permalink rewrite block (mod_rewrite_rules).
	 *
	 * Marker blocks are written separately with {@see insert_with_markers()}.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function flush_home_rewrite_block(): void {
		if ( ! self::supports_htaccess() ) {
			return;
		}

		self::include_misc();

		if ( ! function_exists( 'save_mod_rewrite_rules' ) || ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( function_exists( 'save_mod_rewrite_rules' ) ) {
			save_mod_rewrite_rules();
			return;
		}

		flush_rewrite_rules( true );
	}

	/**
	 * Clears the root marker blocks this plugin owns.
	 *
	 * {@see insert_with_markers()} with an empty list still leaves BEGIN/END
	 * comments behind, so this removes the whole block from the file.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function clear_marker_rules(): void {
		foreach ( self::htaccess_targets() as $file ) {
			self::strip_marker_block( $file );
		}
	}

	/**
	 * Removes JMWSH markers left in uploads by older releases.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function clear_legacy_uploads_markers(): void {
		self::strip_marker_block( self::uploads_htaccess_path() );
	}

	/**
	 * Deletes one BEGIN/END marker block from an .htaccess file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	private static function strip_marker_block( string $file ): void {
		if ( '' === $file || ! is_readable( $file ) || ! self::path_is_writable( $file ) || ! self::markers_present( $file ) ) {
			return;
		}

		$contents = file_get_contents( $file );

		if ( ! is_string( $contents ) ) {
			return;
		}

		$pattern = '/\n?# BEGIN ' . preg_quote( self::MARKER, '/' ) . '.*?# END ' . preg_quote( self::MARKER, '/' ) . '\s*/s';
		$updated = preg_replace( $pattern, "\n", $contents, 1 );

		if ( ! is_string( $updated ) || $updated === $contents ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Removing a marker block requires a full-file rewrite; WP_Filesystem is not bootstrapped here.
		file_put_contents( $file, trim( $updated ) . "\n" );
	}

	/**
	 * Writes one marker block with {@see insert_with_markers()}.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $file     Absolute path.
	 * @param string[] $lines    Rule lines.
	 * @param array    $settings Plugin settings.
	 * @return bool
	 */
	private static function write_marker_file( string $file, array $lines, array $settings ): bool {
		if ( '' === $file ) {
			return false;
		}

		$dir = dirname( $file );

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		/**
		 * Filters the Apache lines written into the root marked .htaccess block.
		 *
		 * Covers rewrite rules and headers for static files that never run PHP.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $lines    Rule lines.
		 * @param array    $settings Plugin settings.
		 * @param string   $file     Absolute path of the .htaccess file.
		 */
		$filtered = apply_filters( 'jmwsh_htaccess_rules', $lines, $settings, $file );
		$safe     = array();

		if ( is_array( $filtered ) ) {
			foreach ( $filtered as $line ) {
				if ( ! is_string( $line ) ) {
					continue;
				}

				$line = str_replace( array( "\r", "\n" ), '', $line );

				if ( '' === $line || str_contains( $line, 'BEGIN ' . self::MARKER ) || str_contains( $line, 'END ' . self::MARKER ) ) {
					continue;
				}

				$safe[] = $line;
			}
		}

		self::include_misc();

		if ( ! function_exists( 'insert_with_markers' ) ) {
			return false;
		}

		if ( ! self::path_is_writable( $file ) ) {
			return false;
		}

		$ok = insert_with_markers( $file, self::MARKER, $safe );

		return false !== $ok && self::markers_present( $file );
	}

	/**
	 * Absolute .htaccess paths that should receive the JMWSH block.
	 *
	 * Always includes the WordPress ABSPATH root (the file administrators usually
	 * open). Also includes {@see get_home_path()} when it points elsewhere.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	private static function htaccess_targets(): array {
		$paths = array( trailingslashit( ABSPATH ) . '.htaccess' );

		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( function_exists( 'get_home_path' ) ) {
			$home = get_home_path();

			if ( is_string( $home ) && '' !== $home ) {
				$paths[] = trailingslashit( $home ) . '.htaccess';
			}
		}

		$unique = array();

		foreach ( $paths as $path ) {
			$normalized = str_replace( '\\', '/', $path );

			if ( '' !== $normalized ) {
				$unique[ $normalized ] = $normalized;
			}
		}

		return array_values( $unique );
	}

	/**
	 * Whether a file or its parent directory can be written with native PHP checks.
	 *
	 * Avoids {@see wp_is_writable()}, which often returns false on hosts that still
	 * allow fopen() updates to `.htaccess`.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute file path.
	 * @return bool
	 */
	private static function path_is_writable( string $path ): bool {
		if ( is_file( $path ) ) {
			return is_writable( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Native check required for .htaccess hosts where wp_is_writable() is wrong.
		}

		$dir = dirname( $path );

		return is_dir( $dir ) && is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
	}

	/**
	 * Absolute path of the uploads .htaccess file.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function uploads_htaccess_path(): string {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( $uploads['basedir'] ) . '.htaccess';
	}

	/**
	 * Path of the current request, without the query string.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function request_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = wp_parse_url( $uri, PHP_URL_PATH );

		return is_string( $path ) ? $path : '';
	}

	/**
	 * Whether the file already contains this plugin's marker.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Absolute path.
	 * @return bool
	 */
	private static function markers_present( string $file ): bool {
		$contents = file_get_contents( $file );

		if ( ! is_string( $contents ) || '' === $contents ) {
			return false;
		}

		// Require the real marker line, not the instructional comment that mentions the name.
		return (bool) preg_match( '/^# BEGIN ' . preg_quote( self::MARKER, '/' ) . '\s*$/m', $contents );
	}

	/**
	 * Puts media back if a previous release moved it out of uploads.
	 *
	 * @since 1.0.0
	 *
	 * @param int $limit Maximum files to restore in this run.
	 * @return void
	 */
	private static function restore_misplaced_images( int $limit = 200 ): void {
		$root = self::legacy_private_dir();

		if ( '' === $root || ! is_dir( $root ) ) {
			return;
		}

		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}

		$moved = 0;

		foreach ( self::list_image_files( $root ) as $file ) {
			$relative = self::relative_from_legacy_private( $file );

			if ( '' === $relative ) {
				continue;
			}

			$target = trailingslashit( $uploads['basedir'] ) . $relative;
			wp_mkdir_p( dirname( $target ) );

			if ( self::move_file( $file, $target ) ) {
				++$moved;
			} elseif ( copy( $file, $target ) ) {
				wp_delete_file( $file );
				++$moved;
			}

			if ( $moved >= $limit ) {
				wp_schedule_single_event( time() + 30, 'jmwsh_restore_batch' );
				return;
			}
		}

		if ( ! self::private_has_files() ) {
			foreach ( array( $root . '/index.php', $root . '/.htaccess' ) as $extra ) {
				if ( is_file( $extra ) ) {
					wp_delete_file( $extra );
				}
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Cleanup of empty legacy private directory.
			@rmdir( $root );
		}
	}

	/**
	 * Legacy private directory used by 1.0.4 only.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function legacy_private_dir(): string {
		return untrailingslashit( dirname( ABSPATH ) . '/jmwsh-protected-media' );
	}

	/**
	 * Whether the legacy private directory still holds image files.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	private static function private_has_files(): bool {
		$root = self::legacy_private_dir();

		if ( '' === $root || ! is_dir( $root ) ) {
			return false;
		}

		foreach ( self::list_image_files( $root ) as $file ) {
			unset( $file );
			return true;
		}

		return false;
	}

	/**
	 * Relative uploads path for a legacy private file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Absolute private path.
	 * @return string
	 */
	private static function relative_from_legacy_private( string $file ): string {
		$root = self::legacy_private_dir();
		$real = realpath( $file );
		$base = realpath( $root );

		if ( '' === $root || false === $real || false === $base || ! str_starts_with( $real, $base . DIRECTORY_SEPARATOR ) ) {
			return '';
		}

		return ltrim( str_replace( '\\', '/', substr( $real, strlen( $base ) ) ), '/' );
	}

	/**
	 * Lists image files under a directory.
	 *
	 * @since 1.0.0
	 *
	 * @param string $directory Absolute directory.
	 * @return \Generator<string>
	 */
	private static function list_image_files( string $directory ): \Generator {
		if ( ! is_dir( $directory ) ) {
			return;
		}

		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS )
			);
		} catch ( \Exception $exception ) {
			unset( $exception );
			return;
		}

		foreach ( $iterator as $file ) {
			if ( ! $file instanceof \SplFileInfo || ! $file->isFile() ) {
				continue;
			}

			$path = $file->getPathname();

			if ( preg_match( '/\.(avif|bmp|gif|ico|jpe?g|png|svg|webp)$/i', $path ) ) {
				yield $path;
			}
		}
	}

	/**
	 * Moves a file, preferring rename and allowing a silent failure.
	 *
	 * @since 1.0.0
	 *
	 * @param string $from Absolute source path.
	 * @param string $to   Absolute destination path.
	 * @return bool
	 */
	private static function move_file( string $from, string $to ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
		return @rename( $from, $to );
	}

	/**
	 * Loads the WordPress file helpers when they are not already loaded.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function include_misc(): void {
		if ( ! function_exists( 'insert_with_markers' ) || ! function_exists( 'got_mod_rewrite' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
	}
}
