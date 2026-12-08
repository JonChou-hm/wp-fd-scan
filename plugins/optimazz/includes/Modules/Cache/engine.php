<?php
/**
 * OPTIMAZZ_ENGINE — self-contained page-cache engine.
 *
 * This file is loaded by advanced-cache.php BEFORE WordPress (and the plugin's
 * autoloader) is available, so it must have ZERO dependencies on the rest of
 * the plugin. It is also required by the plugin at runtime for purge/write
 * operations, so both paths share one implementation.
 *
 * Global class on purpose (no namespace) — namespaced autoloading is not
 * available at drop-in time.
 *
 * @package Optimazz
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'Optimazz_Cache_Engine' ) ) {
	return;
}

class Optimazz_Cache_Engine {

	/**
	 * Default config used when no config file has been written yet.
	 *
	 * @return array
	 */
	private static function default_config() {
		return array(
			'enabled'            => false,
			'cache_logged_in'    => false,
			'cache_mobile'       => true,
			'ignored_query_args'   => array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' ),
			'excluded_uris'        => array( '/cart/', '/checkout/', '/my-account/' ),
			'excluded_cookies'     => array(),
			'excluded_user_agents' => array(),
			'vary_cookies'         => array(), // Separate copy per value (currency, language).
			'site_host'            => '',
			'lifespan_hours'       => 0,
			// Multisite: map of "host/path/" => site ID for every site Optimazz
			// caches, and the site the current request belongs to.
			'multisite'            => false,
			'sites'                => array(),
			'site_id'              => 0,
		);
	}

	/**
	 * Root cache directory.
	 *
	 * @return string
	 */
	public static function cache_root() {
		return WP_CONTENT_DIR . '/cache/optimazz/';
	}

	/**
	 * Path to the on-disk config file the drop-in reads (no DB needed).
	 *
	 * @return string
	 */
	public static function config_file() {
		return self::cache_root() . 'config.php';
	}

	/**
	 * Load config from disk, merged over defaults.
	 *
	 * @return array
	 */
	public static function load_config() {
		$config = self::default_config();
		$file   = self::config_file();
		if ( is_readable( $file ) ) {
			$stored = include $file;
			if ( is_array( $stored ) ) {
				$config = array_merge( $config, $stored );
			}
		}
		return $config;
	}

	/**
	 * Config for a request to $host + $uri. On a network this resolves the
	 * site (by host and the longest matching path) and merges that site's own
	 * rules — exclusions and ignored query args — over the network settings.
	 * A request for a host/path that no cached site owns gets enabled=false.
	 *
	 * @param string $host Host header.
	 * @param string $uri  Request URI.
	 * @return array
	 */
	public static function config_for( $host, $uri ) {
		$config = self::load_config();
		if ( empty( $config['multisite'] ) ) {
			return $config;
		}
		$id = self::resolve_site( $config, $host, $uri );
		if ( ! $id ) {
			$config['enabled'] = false;
			return $config;
		}
		$config['site_id'] = $id;
		$file = self::site_rules_file( $id );
		if ( is_readable( $file ) ) {
			$rules = include $file;
			if ( is_array( $rules ) ) {
				foreach ( array( 'ignored_query_args', 'excluded_uris', 'excluded_cookies', 'excluded_user_agents', 'vary_cookies' ) as $key ) {
					if ( isset( $rules[ $key ] ) && is_array( $rules[ $key ] ) ) {
						$config[ $key ] = $rules[ $key ];
					}
				}
			}
		}
		return $config;
	}

	/**
	 * Which network site a host + URI belongs to: the site whose "host/path/"
	 * key is the longest prefix of the request (so /shop/… goes to the /shop/
	 * site, everything else on that host to the main site).
	 *
	 * @param array  $config Config with a 'sites' map.
	 * @param string $host   Host header.
	 * @param string $uri    Request URI.
	 * @return int Site ID, or 0 when no cached site matches.
	 */
	public static function resolve_site( array $config, $host, $uri ) {
		// Host as sent (a port is kept, matching how the cache folder is named
		// and how WordPress stores a site's domain).
		$host = strtolower( (string) $host );
		$path = (string) strtok( (string) $uri, '?' );
		$path = '/' . ltrim( $path, '/' );
		$key  = $host . rtrim( $path, '/' ) . '/';
		$best = 0;
		$len  = 0;
		foreach ( (array) $config['sites'] as $prefix => $id ) {
			$prefix = (string) $prefix;
			if ( strlen( $prefix ) > $len && 0 === strpos( $key, $prefix ) ) {
				$best = (int) $id;
				$len  = strlen( $prefix );
			}
		}
		return $best;
	}

	/**
	 * Host of a parsed URL as a browser sends it in the Host header — with the
	 * port when there is one. Cache folders and the network site map are keyed
	 * on that, so URL-based lookups (purge, preload) must use it too.
	 *
	 * @param array $parts parse_url() result.
	 * @return string
	 */
	public static function url_host( array $parts ) {
		$host = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		return ( '' !== $host && ! empty( $parts['port'] ) ) ? $host . ':' . (int) $parts['port'] : $host;
	}

	/**
	 * File holding one network site's own cache rules.
	 *
	 * @param int $id Site ID.
	 * @return string
	 */
	public static function site_rules_file( $id ) {
		return self::cache_root() . 'sites/' . (int) $id . '.php';
	}

	/**
	 * Write one network site's own cache rules (only changes when they differ).
	 *
	 * @param int   $id    Site ID.
	 * @param array $rules Rules: ignored_query_args, excluded_uris, excluded_cookies, excluded_user_agents, vary_cookies.
	 * @return bool
	 */
	public static function write_site_rules( $id, array $rules ) {
		$file = self::site_rules_file( $id );
		// var_export serialises to a fast include file, not for debugging.
		$code = "<?php\n// Generated by Optimazz. Do not edit.\nreturn " . var_export( $rules, true ) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		if ( is_readable( $file ) && (string) @file_get_contents( $file ) === $code ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
			return true;
		}
		self::mkdir( dirname( $file ) );
		self::protect_dir( self::cache_root() );
		return self::atomic_write( $file, $code );
	}

	/**
	 * Persist config to disk as a returnable PHP array (fast to include).
	 *
	 * @param array $config Config values.
	 * @return bool
	 */
	public static function write_config( array $config ) {
		self::mkdir( self::cache_root() );
		self::protect_dir( self::cache_root() );
		// var_export is used to serialize the config to a fast include file, not for debugging.
		$code = "<?php\n// Generated by Optimazz. Do not edit.\nreturn " . var_export( $config, true ) . ";\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		if ( is_readable( self::config_file() ) && (string) @file_get_contents( self::config_file() ) === $code ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
			return true; // Unchanged: keep the compiled copy (no opcode-cache churn).
		}
		return self::atomic_write( self::config_file(), $code );
	}

	/**
	 * Drop access guards into the cache directory.
	 *
	 * Only the PRIVATE artefacts are denied: the rendered .html pages (which may
	 * be personalized when cache_logged_in is on) and config.php. The generated
	 * .css/.js assets live under this same root and are fetched directly by the
	 * browser, so a blanket "Deny from all" here would 403 them and leave every
	 * page completely unstyled on Apache/LiteSpeed. (Nginx ignores .htaccess, so
	 * that failure only shows up on Apache-family servers.)
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	private static function protect_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		if ( ! file_exists( $dir . 'index.html' ) ) {
			@file_put_contents( $dir . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
		}

		$rules = "# Optimazz cache — deny the private artefacts, allow generated assets.\n"
			. "Options -Indexes\n"
			. "<FilesMatch \"\\.(html|php)(\\.gz|\\.stale|\\.lock)?$\">\n"
			. "\t<IfModule mod_authz_core.c>\n"
			. "\t\tRequire all denied\n"
			. "\t</IfModule>\n"
			. "\t<IfModule !mod_authz_core.c>\n"
			. "\t\tOrder allow,deny\n"
			. "\t\tDeny from all\n"
			. "\t</IfModule>\n"
			. "</FilesMatch>\n";

		// Rewrite whenever the contents differ so sites created by an older
		// version (blanket deny) are repaired on upgrade.
		$current = file_exists( $dir . '.htaccess' )
			? (string) @file_get_contents( $dir . '.htaccess' ) // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			: '';
		if ( $current !== $rules ) {
			@file_put_contents( $dir . '.htaccess', $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Request-time serving (runs in advanced-cache.php, pre-WordPress)
	 * --------------------------------------------------------------------- */

	/**
	 * Entry point called by the drop-in. Serves a fresh cached page and exits,
	 * or starts output buffering so the rendered page gets cached on shutdown.
	 *
	 * @return void
	 */
	public static function serve() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- pre-WP drop-in; only used to pick a site and build a sanitized cache key.
		$config = self::config_for( isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : '', isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/' );

		if ( empty( $config['enabled'] ) ) {
			self::preload_result( 'bypass:disabled' );
			return;
		}
		$reason = self::request_bypass_reason( $config );
		if ( '' !== $reason ) {
			self::preload_result( 'bypass:' . $reason );
			return;
		}

		$file  = self::path_for_request( $config );
		$stale = '';

		// Fresh hit → stream it and stop.
		if ( is_readable( $file ) ) {
			$hour      = defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600;
			$age_limit = (int) $config['lifespan_hours'] * $hour;
			$mtime     = (int) @filemtime( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( $age_limit <= 0 || ( time() - $mtime ) < $age_limit ) {
				self::send( $file, 'HIT' );
				self::maybe_kick_cron( (int) $config['site_id'] );
				exit;
			}
			$stale = $file; // Expired: still good enough to show while it is rebuilt.
		} elseif ( is_readable( $file . '.stale' ) ) {
			$stale = $file . '.stale'; // Its post changed; a rebuild is queued.
		}

		// Old copy available: exactly one request rebuilds the page (the
		// preloader's always does); everyone else gets the old copy at once
		// instead of waiting for WordPress to render it.
		if ( '' !== $stale && empty( $_SERVER['HTTP_X_OPTIMAZZ_PRELOAD'] ) && ! self::claim_rebuild( $file ) ) {
			self::send( $stale, 'STALE' );
			self::maybe_kick_cron( (int) $config['site_id'] ); // Runs the queued rebuild.
			exit;
		}

		// Miss → buffer the render and write it on shutdown.
		$GLOBALS['optimazz_cache_target'] = $file;
		$GLOBALS['optimazz_cache_start']  = time();
		ob_start( array( __CLASS__, 'on_shutdown' ) );
	}

	/**
	 * Stream a cached page, pre-compressed when the browser accepts gzip and
	 * nothing else in PHP is already compressing the output.
	 *
	 * @param string $file   Cached page.
	 * @param string $status HIT or STALE (X-Optimazz-Cache header).
	 * @return void
	 */
	private static function send( $file, $status ) {
		header( 'X-Optimazz-Cache: ' . $status );
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Vary: Accept-Encoding', false );
		// Read in one go: a purge can remove the file at any moment, and a
		// Content-Length sent for a file that is then gone is a blank page.
		$gz = self::gzip_allowed() ? (string) @file_get_contents( $file . '.gz' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
		if ( '' !== $gz ) {
			header( 'Content-Encoding: gzip' );
			header( 'Content-Length: ' . strlen( $gz ) );
			echo $gz; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the cached page, compressed.
			return;
		}
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Whether the pre-compressed copy may be sent: the browser accepts gzip,
	 * and neither zlib.output_compression nor an ob_gzhandler buffer would
	 * compress it a second time. OPTIMAZZ_NO_GZIP turns it off.
	 *
	 * @return bool
	 */
	private static function gzip_allowed() {
		if ( defined( 'OPTIMAZZ_NO_GZIP' ) && OPTIMAZZ_NO_GZIP ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- pre-WP drop-in; only searched for a token.
		$accept = isset( $_SERVER['HTTP_ACCEPT_ENCODING'] ) ? strtolower( (string) $_SERVER['HTTP_ACCEPT_ENCODING'] ) : '';
		if ( ! preg_match( '/\bgzip\b(?!\s*;\s*q\s*=\s*0(?:\.0*)?\s*(?:,|$))/', $accept ) ) {
			return false;
		}
		if ( filter_var( ini_get( 'zlib.output_compression' ), FILTER_VALIDATE_BOOLEAN ) || (int) ini_get( 'zlib.output_compression' ) > 1 ) {
			return false;
		}
		foreach ( (array) ob_list_handlers() as $handler ) {
			if ( false !== stripos( (string) $handler, 'gz' ) || false !== stripos( (string) $handler, 'zlib' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Become the one request that rebuilds a page whose cached copy is old.
	 * A lock older than 30 seconds belongs to a request that died, so it is
	 * taken over.
	 *
	 * @param string $file Cache file being rebuilt.
	 * @return bool True when this request should render and store the page.
	 */
	private static function claim_rebuild( $file ) {
		$lock = $file . '.lock';
		for ( $try = 0; $try < 2; $try++ ) {
			$fh = @fopen( $lock, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors -- atomic create-or-fail.
			if ( $fh ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				$GLOBALS['optimazz_cache_lock'] = $lock;
				return true;
			}
			if ( ! file_exists( $lock ) ) {
				return true; // Can't create files here; just render as before.
			}
			if ( ( time() - (int) @filemtime( $lock ) ) < 30 ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return false;
			}
			@unlink( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink -- stale lock; pre-WP.
		}
		return false;
	}

	/**
	 * Path of the small file that records when the next preload is due.
	 * A .php file, so the cache directory's access rules keep it private.
	 *
	 * @param int $site_id Network site ID (0 on a single site).
	 * @return string
	 */
	private static function cron_due_file( $site_id = 0 ) {
		return self::cache_root() . ( $site_id ? 'cron-due-' . (int) $site_id . '.php' : 'cron-due.php' );
	}

	/**
	 * Record when the next preload run is due and where wp-cron.php lives.
	 * Only rewrites the file when the value actually changes.
	 *
	 * @param int    $timestamp Unix time of the next run (0 = none pending).
	 * @param string $cron_url  Absolute URL of wp-cron.php.
	 * @param int    $site_id   Network site ID (0 on a single site).
	 * @return void
	 */
	public static function write_cron_due( $timestamp, $cron_url, $site_id = 0 ) {
		$data = array(
			'due' => (int) $timestamp,
			'url' => (string) $cron_url,
		);
		$file = self::cron_due_file( $site_id );
		if ( is_readable( $file ) ) {
			$current = include $file;
			if ( $current === $data ) {
				return;
			}
		}
		if ( 0 === $data['due'] && ! file_exists( $file ) ) {
			return;
		}
		self::mkdir( self::cache_root() );
		// var_export serialises to a fast include file, not for debugging.
		self::atomic_write( $file, "<?php\n// Generated by Optimazz. Do not edit.\nreturn " . var_export( $data, true ) . ";\n" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
	}

	/**
	 * On a cache HIT, trigger WP-Cron in the background when a preload is due.
	 *
	 * WordPress runs scheduled tasks only when it loads, and a HIT is served
	 * here without loading it — so on a fully cached site the scheduled
	 * preload would never run. This fires a quick request to wp-cron.php
	 * (which keeps running after we disconnect), at most once a minute,
	 * after the page has been handed to the visitor where the server allows.
	 *
	 * @param int $site_id Network site ID of the request (0 on a single site).
	 * @return void
	 */
	private static function maybe_kick_cron( $site_id = 0 ) {
		$file = self::cron_due_file( $site_id );
		if ( ! is_readable( $file ) ) {
			return;
		}
		$data = include $file;
		if ( ! is_array( $data ) || empty( $data['due'] ) || empty( $data['url'] ) || time() < (int) $data['due'] ) {
			return;
		}
		$lock = self::cache_root() . ( $site_id ? 'cron-' . (int) $site_id . '.lock' : 'cron.lock' );
		if ( file_exists( $lock ) && ( time() - (int) @filemtime( $lock ) ) < 60 ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return;
		}
		@touch( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions

		// Finish the visitor's response first so they never wait on this.
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}

		// Call wp-cron.php WITHOUT a doing_wp_cron key: it then takes its own
		// lock and runs due events. A made-up key is rejected (it must match the
		// lock WordPress stored), so the scheduler would exit without running.
		$url = $data['url'];
		if ( function_exists( 'curl_init' ) ) {
			// Pre-WordPress: wp_remote_* is not available here.
			$ch = curl_init( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			curl_setopt_array( // phpcs:ignore WordPress.WP.AlternativeFunctions
				$ch,
				array(
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_NOSIGNAL       => true,
					CURLOPT_TIMEOUT_MS     => 500, // wp-cron.php ignores the disconnect and keeps running.
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_SSL_VERIFYHOST => 0,
					CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; Optimazz-CacheWarmer/1.0; +https://wordpress.org/plugins/optimazz/)',
				)
			);
			curl_exec( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			curl_close( $ch ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Output-buffer callback: cache the rendered HTML when it is safe to do so.
	 * Runs after WordPress has rendered, so WP conditional tags are available.
	 *
	 * @param string $buffer Rendered page HTML.
	 * @return string The unchanged buffer (so the visitor still gets the page).
	 */
	public static function on_shutdown( $buffer ) {
		$target = isset( $GLOBALS['optimazz_cache_target'] ) ? $GLOBALS['optimazz_cache_target'] : '';

		if ( ! $target ) {
			return $buffer;
		}
		$reason = strlen( $buffer ) < 255 ? 'empty-page' : self::response_bypass_reason( self::load_config() );
		if ( '' !== $reason ) {
			// The page can no longer be cached as it is (now a redirect, a
			// 404, marked uncacheable…): its old copies must not keep being
			// served in its place. A server error (5xx, e.g. maintenance mode)
			// is temporary, so the old copy stays until a render succeeds.
			if ( 0 !== strpos( $reason, 'status-5' ) ) {
				self::remove_copies( $target );
			}
			self::release_rebuild();
			self::preload_result( 'bypass:' . $reason );
			return $buffer;
		}

		// The post changed again while this page was rendering (the block
		// editor saves twice, for one): this copy may hold the older content,
		// and storing it as fresh would hide that for good. Leave the old copy
		// for the next request to rebuild.
		$start = isset( $GLOBALS['optimazz_cache_start'] ) ? (int) $GLOBALS['optimazz_cache_start'] : 0;
		clearstatcache();
		if ( is_file( $target . '.stale' ) && (int) @filemtime( $target . '.stale' ) >= $start ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			self::release_rebuild();
			self::preload_result( 'bypass:changed-while-rendering' );
			return $buffer;
		}

		// Cookie variants are named by a value the visitor chooses: cap how many
		// one page may have, so made-up values can't fill the disk.
		if ( preg_match( '/-c[0-9a-f]{12}\.html$/', $target ) && ! is_file( $target ) && self::variant_count( dirname( $target ) . '/' ) >= self::MAX_VARIANTS ) {
			self::release_rebuild();
			self::preload_result( 'bypass:too-many-variants' );
			return $buffer;
		}

		$html = $buffer . "\n<!-- Optimazz cache: generated " . gmdate( 'Y-m-d H:i:s' ) . ' UTC -->';
		self::mkdir( dirname( $target ) );
		$stored = self::atomic_write( $target, $html );
		if ( $stored ) {
			// Pre-compressed copy, so cache hits skip compressing on every request.
			$gz = function_exists( 'gzencode' ) && ! ( defined( 'OPTIMAZZ_NO_GZIP' ) && OPTIMAZZ_NO_GZIP ) ? gzencode( $html, 6 ) : false;
			if ( false === $gz || ! self::atomic_write( $target . '.gz', $gz ) ) {
				@unlink( $target . '.gz' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink -- never leave an outdated copy; pre-WP.
			}
			@unlink( $target . '.stale' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink -- pre-WP.
		}
		self::release_rebuild();
		self::preload_result( $stored ? 'stored' : 'bypass:write-failed' );

		return $buffer;
	}

	/**
	 * Most cookie variants (see vary_segment()) kept for one page.
	 */
	const MAX_VARIANTS = 20;

	/**
	 * Number of cookie-variant copies of the pages in one folder.
	 *
	 * @param string $dir Folder with trailing slash.
	 * @return int
	 */
	private static function variant_count( $dir ) {
		return count( preg_grep( '/-c[0-9a-f]{12}\.html$/', array_map( 'basename', self::page_files( $dir ) ) ) );
	}

	/**
	 * Release the rebuild lock this request took in claim_rebuild().
	 *
	 * @return void
	 */
	private static function release_rebuild() {
		if ( ! empty( $GLOBALS['optimazz_cache_lock'] ) ) {
			@unlink( $GLOBALS['optimazz_cache_lock'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink -- pre-WP.
			unset( $GLOBALS['optimazz_cache_lock'] );
		}
	}

	/**
	 * Delete every stored copy of one cache file: the page, its gzip and old
	 * (stale) copies.
	 *
	 * @param string $file Cache file path.
	 * @return void
	 */
	private static function remove_copies( $file ) {
		foreach ( array( '', '.gz', '.stale' ) as $suffix ) {
			if ( file_exists( $file . $suffix ) ) {
				@unlink( $file . $suffix ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink -- pre-WP.
			}
		}
	}

	/**
	 * Tell the cache preloader what happened to its request (stored, or why
	 * not), so the admin sees a real reason instead of "warmed" pages that
	 * never reached the cache. Only sent to the preloader's own requests.
	 *
	 * @param string $result 'stored' or 'bypass:<reason>'.
	 * @return void
	 */
	private static function preload_result( $result ) {
		if ( empty( $_SERVER['HTTP_X_OPTIMAZZ_PRELOAD'] ) || headers_sent() ) {
			return;
		}
		header( 'X-Optimazz-Result: ' . preg_replace( '/[^a-z0-9:\-]/', '', strtolower( $result ) ) );
	}

	/**
	 * Pre-WordPress cacheability checks (URL/method/cookies only).
	 *
	 * @param array $config Config.
	 * @return string Why this request is not cached, or '' when it can be.
	 */
	private static function request_bypass_reason( array $config ) {
		// This method runs inside advanced-cache.php, before WordPress (and its
		// sanitizers) are loaded. Superglobals are read raw and only used for
		// comparisons / sanitized cache-key building, never echoed or queried.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput

		// Never serve/cache outside a real HTTP request (CLI, WP-CLI, cron-less
		// php-direct, REST without a method, etc.).
		if ( 'cli' === PHP_SAPI || empty( $_SERVER['REQUEST_METHOD'] ) ) {
			return 'not-http';
		}
		$method = $_SERVER['REQUEST_METHOD'];
		if ( 'GET' !== $method ) {
			return 'not-get';
		}
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return 'ajax-cron';
		}
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return 'donotcachepage';
		}

		// Never cache the admin area, login, cron, or XML-RPC / REST endpoints,
		// no matter what the other settings are. Checked against both the
		// request URI and the running script so a custom wp-admin path or a
		// direct entry-point hit is still excluded.
		$req_path = strtok( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '', '?' );
		$script   = isset( $_SERVER['SCRIPT_NAME'] ) ? $_SERVER['SCRIPT_NAME'] : ( isset( $_SERVER['PHP_SELF'] ) ? $_SERVER['PHP_SELF'] : '' );
		foreach ( array( '/wp-admin/', '/wp-login.php', '/wp-cron.php', '/xmlrpc.php', '/wp-comments-post.php', '/wp-json/' ) as $needle ) {
			if ( false !== strpos( (string) $req_path, $needle ) || false !== strpos( (string) $script, $needle ) ) {
				return 'admin-path';
			}
		}

		// Reject foreign Host headers — only cache the site's own host so a
		// spoofed Host cannot create unbounded cache directories.
		if ( ! empty( $config['site_host'] ) ) {
			$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( $_SERVER['HTTP_HOST'] ) : '';
			$host = preg_replace( '/:\d+$/', '', $host ); // strip :port.
			if ( $host !== strtolower( $config['site_host'] ) ) {
				return 'host-mismatch';
			}
		}

		// Logged-in / commenter cookies. Also bypass on any active WooCommerce
		// shopping session (wp_woocommerce_session_*, woocommerce_cart_hash,
		// woocommerce_items_in_cart) so a guest with a cart is never served a
		// cached cart/checkout — this runs pre-WordPress, before is_checkout()
		// is available, so it is the first line of defence for shoppers.
		foreach ( array_keys( (array) $_COOKIE ) as $cookie ) {
			if ( 0 === strpos( $cookie, 'wp_woocommerce_session_' )
				|| 'woocommerce_cart_hash' === $cookie
				|| 'woocommerce_items_in_cart' === $cookie ) {
				return 'shop-session';
			}
			if ( empty( $config['cache_logged_in'] )
				&& ( 0 === strpos( $cookie, 'wordpress_logged_in_' )
					|| 0 === strpos( $cookie, 'comment_author_' ) ) ) {
				return 'logged-in';
			}
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
		foreach ( (array) $config['excluded_uris'] as $needle ) {
			if ( '' !== $needle && false !== strpos( $uri, $needle ) ) {
				return 'excluded-url';
			}
		}

		// Never cache when a configured cookie is present.
		if ( ! empty( $config['excluded_cookies'] ) ) {
			foreach ( array_keys( (array) $_COOKIE ) as $cookie ) {
				foreach ( (array) $config['excluded_cookies'] as $needle ) {
					if ( '' !== $needle && false !== strpos( $cookie, $needle ) ) {
						return 'excluded-cookie';
					}
				}
			}
		}

		// A "vary" cookie with an absurd value is not a real currency or
		// language; never let it name a cache file.
		foreach ( (array) $config['vary_cookies'] as $name ) {
			if ( isset( $_COOKIE[ $name ] ) && ( ! is_scalar( $_COOKIE[ $name ] ) || strlen( (string) $_COOKIE[ $name ] ) > 64 ) ) {
				return 'vary-cookie-invalid';
			}
		}

		// Never cache for configured user-agent strings.
		if ( ! empty( $config['excluded_user_agents'] ) ) {
			$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '';
			foreach ( (array) $config['excluded_user_agents'] as $needle ) {
				if ( '' !== $needle && false !== stripos( $ua, $needle ) ) {
					return 'excluded-agent';
				}
			}
		}

		return '';
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Post-render cacheability checks (uses WordPress context at shutdown).
	 *
	 * @param array $config Config.
	 * @return string Why this page is not cached, or '' when it can be.
	 */
	private static function response_bypass_reason( array $config = array() ) {
		// http_response_code() returns false on some SAPIs before headers are
		// sent — treat falsey as 200 so caching is not silently disabled.
		$code = function_exists( 'http_response_code' ) ? http_response_code() : 200;
		if ( $code && 200 !== (int) $code ) {
			return 'status-' . (int) $code;
		}
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return 'donotcachepage';
		}

		$checks = array( 'is_404', 'is_search', 'is_feed', 'is_preview', 'post_password_required' );
		// Only treat logged-in as non-cacheable when we are NOT caching them.
		if ( empty( $config['cache_logged_in'] ) ) {
			$checks[] = 'is_user_logged_in';
		}
		// Never cache dynamic WooCommerce pages — cart, checkout and account
		// carry per-user state and nonces. Using the conditional tags (not the
		// URL) makes this work regardless of slug, language or Blocks checkout.
		if ( class_exists( 'WooCommerce' ) ) {
			$checks = array_merge( $checks, array( 'is_cart', 'is_checkout', 'is_account_page', 'is_wc_endpoint_url' ) );
		}
		foreach ( $checks as $fn ) {
			if ( function_exists( $fn ) && call_user_func( $fn ) ) {
				return str_replace( '_', '-', $fn );
			}
		}
		return '';
	}

	/* --------------------------------------------------------------------- *
	 *  Cache key / path
	 * --------------------------------------------------------------------- */

	/**
	 * Compute the cache file path for the current request.
	 *
	 * @param array $config Config.
	 * @return string
	 */
	public static function path_for_request( array $config ) {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- pre-WP drop-in; values feed a sanitized cache key only.
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( $_SERVER['HTTP_HOST'] ) : 'localhost'; // Hosts are case-insensitive; one folder per host.
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
		$scheme = ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) ? 'https' : 'http';
		// Behind a load balancer / Cloudflare / host proxy, HTTPS ends at the
		// proxy and PHP sees plain http. Without this the page is stored under
		// "http-" while the site (and the preloader) look for "https-", so it
		// is never found again. Only affects which cache file is used.
		if ( 'http' === $scheme && (
			( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) )
			|| ( isset( $_SERVER['HTTP_X_FORWARDED_SSL'] ) && 'on' === strtolower( $_SERVER['HTTP_X_FORWARDED_SSL'] ) )
			|| ( isset( $_SERVER['HTTP_CF_VISITOR'] ) && false !== strpos( $_SERVER['HTTP_CF_VISITOR'], '"https"' ) )
		) ) {
			$scheme = 'https';
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput
		$device = self::device( $config );
		return self::path_for( $scheme, $host, $uri, $device, $config, self::vary_segment( $config ) );
	}

	/**
	 * Build a sanitized cache path from URL parts.
	 *
	 * @param string $scheme http|https.
	 * @param string $host   Host header.
	 * @param string $uri    Request URI (path + query).
	 * @param string $device Device bucket.
	 * @param array  $config Config (for ignored query args).
	 * @param string $vary   Cookie-variant segment from vary_segment(), '' for the default copy.
	 * @return string
	 */
	public static function path_for( $scheme, $host, $uri, $device, array $config, $vary = '' ) {
		$parts = explode( '?', $uri, 2 );
		$path  = $parts[0];
		$query = isset( $parts[1] ) ? $parts[1] : '';

		$path = self::sanitize_path( $path );
		$dir  = self::cache_root() . self::sanitize_segment( $host ) . rtrim( $path, '/' ) . '/';

		$query_key = self::query_key( $query, $config );
		$user      = self::user_segment( $config );
		$file      = $scheme . '-' . $device . '-' . $user . ( '' !== $query_key ? '-' . $query_key : '' ) . ( '' !== $vary ? '-' . $vary : '' ) . '.html';

		return $dir . $file;
	}

	/**
	 * Cache-key segment that isolates logged-in users from anonymous visitors.
	 * Always 'anon' unless cache_logged_in is on (in which case logged-in users
	 * get a per-user bucket so personalized pages never cross-serve).
	 *
	 * @param array $config Config.
	 * @return string
	 */
	private static function user_segment( array $config ) {
		if ( empty( $config['cache_logged_in'] ) ) {
			return 'anon';
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- pre-WP drop-in; cookie value is hashed, not output.
		foreach ( (array) $_COOKIE as $name => $value ) {
			if ( 0 === strpos( $name, 'wordpress_logged_in_' ) ) {
				// Hash the WHOLE cookie value. It contains the session token and
				// HMAC, which an attacker cannot guess — so a forged cookie can
				// never land in a real user's cache bucket. Hashing only the
				// username would make the bucket trivially guessable and let an
				// unauthenticated visitor read another user's cached page.
				return 'u' . substr( hash( 'sha256', (string) $value ), 0, 16 );
			}
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput
		return 'anon';
	}

	/**
	 * Cache-key segment for the "vary" cookies (a currency or language
	 * switcher's cookie): visitors with different values get separate copies,
	 * so one visitor's currency is never shown to another. '' when none of
	 * them is set, so the usual copy (and the preloader's) is shared.
	 * Always "c" + 12 hex characters, so it can't be mistaken for a query key
	 * (12 hex characters).
	 *
	 * @param array $config Config.
	 * @return string
	 */
	private static function vary_segment( array $config ) {
		$pairs = array();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- pre-WP drop-in; values are hashed, never output.
		foreach ( (array) $config['vary_cookies'] as $name ) {
			$name = (string) $name;
			if ( '' !== $name && isset( $_COOKIE[ $name ] ) && is_scalar( $_COOKIE[ $name ] ) && '' !== (string) $_COOKIE[ $name ] ) {
				$pairs[ $name ] = (string) $_COOKIE[ $name ];
			}
		}
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput
		if ( ! $pairs ) {
			return '';
		}
		ksort( $pairs );
		return 'c' . substr( md5( http_build_query( $pairs ) ), 0, 12 );
	}

	/**
	 * Normalize query string into a stable key (ignored args stripped).
	 *
	 * @param string $query  Raw query string.
	 * @param array  $config Config.
	 * @return string Empty string when no significant query remains.
	 */
	private static function query_key( $query, array $config ) {
		if ( '' === $query ) {
			return '';
		}
		parse_str( $query, $args );
		foreach ( (array) $config['ignored_query_args'] as $ignored ) {
			unset( $args[ $ignored ] );
		}
		if ( empty( $args ) ) {
			return '';
		}
		ksort( $args );
		return substr( md5( http_build_query( $args ) ), 0, 12 );
	}

	/**
	 * Device bucket for the cache key.
	 *
	 * @param array $config Config.
	 * @return string "mobile" or "desktop".
	 */
	private static function device( array $config ) {
		if ( empty( $config['cache_mobile'] ) ) {
			return 'desktop';
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- pre-WP drop-in; UA matched against a regex only.
		return preg_match( '/Mobile|Android|iPhone|iPod|BlackBerry|IEMobile|Opera Mini/i', $ua ) ? 'mobile' : 'desktop';
	}

	/* --------------------------------------------------------------------- *
	 *  Purge
	 * --------------------------------------------------------------------- */

	/**
	 * Purge all cached variations for a single URL (all devices/schemes/queries).
	 *
	 * @param string $url Full URL.
	 * @return void
	 */
	public static function purge_url( $url ) {
		$dir = self::url_dir( $url );
		if ( '' === $dir ) {
			return;
		}
		// A site's front page has its variants directly in the site's root
		// folder, alongside every other page's SUBdirectory. Recursively deleting
		// that folder would wipe the whole site — so for a front page (the host
		// root, or a network site's own root like /shop/) remove only its own
		// variant files and leave the per-page subdirectories intact.
		if ( self::is_site_root( $dir ) ) {
			foreach ( self::page_files( $dir ) as $file ) {
				wp_delete_file( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			return;
		}
		self::rrmdir( $dir );
	}

	/**
	 * Keep a URL's cached copies as "stale" instead of deleting them: they are
	 * still served while one request (or the preloader) builds the new page,
	 * so nobody waits for a rebuild after a post is updated. Covers the same
	 * pages purge_url() deletes (sub-pages such as /page/2/ included).
	 *
	 * @param string $url Full URL.
	 * @return void
	 */
	public static function mark_stale( $url ) {
		$dir = self::url_dir( $url );
		if ( '' !== $dir ) {
			self::stale_tree( $dir, ! self::is_site_root( $dir ), self::site_roots() );
		}
	}

	/**
	 * Rename a folder's cached pages to .stale and drop their gzip copies.
	 *
	 * @param string   $dir       Folder with trailing slash.
	 * @param bool     $recursive Include sub-folders.
	 * @param string[] $roots     Network sites' root folders (never entered).
	 * @return void
	 */
	private static function stale_tree( $dir, $recursive, array $roots ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( self::page_files( $dir ) as $file ) {
			if ( '.html' === substr( $file, -5 ) ) {
				// touch(): records WHEN it went stale, see on_shutdown().
				if ( @rename( $file, $file . '.stale' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap.
					@touch( $file . '.stale' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
				}
			} elseif ( '.stale' === substr( $file, -6 ) ) {
				@touch( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions -- changed again before the rebuild finished.
			} elseif ( '.gz' === substr( $file, -3 ) ) {
				wp_delete_file( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
		if ( ! $recursive ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $item ) {
			$sub = $dir . $item;
			if ( '.' !== $item && '..' !== $item && is_dir( $sub ) && ! is_link( $sub ) && ! in_array( $sub . '/', $roots, true ) ) {
				self::stale_tree( $sub . '/', true, $roots );
			}
		}
	}

	/**
	 * Cached page files in one folder (not sub-folders): every variant with
	 * its gzip copy, stale copy and rebuild lock. Never the index.html guard.
	 *
	 * @param string $dir Folder with trailing slash.
	 * @return string[]
	 */
	private static function page_files( $dir ) {
		$out = array();
		foreach ( (array) scandir( $dir ) as $item ) { // Not glob(): a [ in the path breaks it.
			if ( preg_match( '/^https?-[^\/]+\.html(?:\.gz|\.stale|\.lock)?$/', (string) $item ) && is_file( $dir . $item ) ) {
				$out[] = $dir . $item;
			}
		}
		return $out;
	}

	/**
	 * Whether a cache folder is a site's root (front page) folder.
	 *
	 * @param string $dir Folder with trailing slash.
	 * @return bool
	 */
	private static function is_site_root( $dir ) {
		return 1 === substr_count( substr( $dir, strlen( self::cache_root() ) ), '/' ) // The host's own folder.
			|| in_array( $dir, self::site_roots(), true );
	}

	/**
	 * Cache folder of a URL.
	 *
	 * @param string $url Full URL.
	 * @return string Folder with trailing slash, or '' for an empty URL.
	 */
	private static function url_dir( $url ) {
		if ( ! $url ) {
			return '';
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$path  = self::sanitize_path( isset( $parts['path'] ) ? $parts['path'] : '/' );
		return self::cache_root() . self::sanitize_segment( self::url_host( (array) $parts ) ) . rtrim( $path, '/' ) . '/';
	}

	/**
	 * Purge the entire cache (keeps the config file).
	 *
	 * @return void
	 */
	public static function purge_all() {
		$root = self::cache_root();
		if ( ! is_dir( $root ) ) {
			return;
		}
		// Preserve, across a page-cache purge:
		//  - config.php and the .htaccess/index.html access guards, and
		//  - the generated ASSET dirs (css/, js/). Those hold combined/minified
		//    files named by a content hash, so they are self-invalidating (a
		//    source change yields a new filename). Cached HTML — ours, a CDN's,
		//    or the server's own cache (e.g. LiteSpeed) — embeds those exact
		//    filenames, so deleting them here makes every such page reference a
		//    404 stylesheet and render UNSTYLED until it regenerates. Purging the
		//    HTML while keeping the hashed assets keeps both sides consistent.
		//    (Stale assets are cleared deliberately when CSS/JS settings change.)
		$keep = array( '.', '..', 'config.php', 'index.html', '.htaccess', 'css', 'js', 'cron-due.php', 'cron.lock', 'sites' );
		foreach ( (array) scandir( $root ) as $item ) {
			if ( in_array( $item, $keep, true ) || preg_match( '/^cron(?:-due)?-\d+\.(?:php|lock)$/', (string) $item ) ) {
				continue;
			}
			$path = $root . $item;
			if ( is_dir( $path ) ) {
				self::rrmdir( $path );
			} else {
				wp_delete_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
	}

	/**
	 * Remove cache folders named after a mixed-case Host header. Since 1.1.0
	 * hosts are lowercased, so such folders are never served or purged again.
	 *
	 * @return void
	 */
	public static function remove_mixed_case_hosts() {
		$root = self::cache_root();
		if ( ! is_dir( $root ) ) {
			return;
		}
		foreach ( (array) scandir( $root ) as $item ) {
			if ( '.' !== $item && '..' !== $item && is_dir( $root . $item ) && strtolower( $item ) !== $item ) {
				self::rrmdir( $root . $item . '/' );
			}
		}
	}

	/**
	 * Cache folders of every network site's root ("<root>/<host>/<path>/").
	 *
	 * @return string[]
	 */
	public static function site_roots() {
		$config = self::load_config();
		$roots  = array();
		foreach ( array_keys( (array) $config['sites'] ) as $key ) {
			$parts   = explode( '/', (string) $key, 2 );
			$path    = isset( $parts[1] ) ? trim( $parts[1], '/' ) : '';
			$roots[] = self::cache_root() . self::sanitize_segment( $parts[0] ) . ( '' !== $path ? '/' . $path : '' ) . '/';
		}
		return $roots;
	}

	/**
	 * Cache folder of a site (host + path), e.g. "<root>/example.com/shop/".
	 *
	 * @param string $host Site host.
	 * @param string $path Site path ('/' or '/shop/').
	 * @return string
	 */
	public static function site_dir( $host, $path ) {
		$path = trim( self::sanitize_path( $path ), '/' );
		return self::cache_root() . self::sanitize_segment( strtolower( (string) $host ) ) . ( '' !== $path ? '/' . $path : '' ) . '/';
	}

	/**
	 * Purge one network site's pages without touching sites nested inside its
	 * folder (the main site "/" contains the folder of a subdirectory site).
	 *
	 * @param string $dir Site cache folder (from site_dir()).
	 * @return void
	 */
	public static function purge_site_dir( $dir ) {
		$dir = rtrim( (string) $dir, '/' ) . '/';
		if ( 0 !== strpos( $dir, self::cache_root() ) || ! is_dir( $dir ) ) {
			return;
		}
		$others = array_values( array_diff( self::site_roots(), array( $dir ) ) );
		self::purge_tree( $dir, $others );
	}

	/**
	 * Delete cached pages under $dir, skipping (and descending towards) the
	 * folders of other sites.
	 *
	 * @param string   $dir    Folder with trailing slash.
	 * @param string[] $others Other sites' root folders.
	 * @return void
	 */
	private static function purge_tree( $dir, array $others ) {
		foreach ( (array) scandir( $dir ) as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . $item;
			if ( ! is_dir( $path ) ) {
				if ( preg_match( '/^https?-.+\.html(?:\.gz|\.stale|\.lock)?$/', $item ) ) {
					wp_delete_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
				continue;
			}
			$sub = $path . '/';
			if ( in_array( $sub, $others, true ) ) {
				continue; // Another site's folder.
			}
			$contains_other = false;
			foreach ( $others as $other ) {
				if ( 0 === strpos( $other, $sub ) ) {
					$contains_other = true;
					break;
				}
			}
			if ( $contains_other ) {
				self::purge_tree( $sub, $others );
			} else {
				self::rrmdir( $sub );
			}
		}
	}

	/* --------------------------------------------------------------------- *
	 *  Filesystem helpers
	 * --------------------------------------------------------------------- */

	/**
	 * Sanitize a single path segment (e.g. host) — no slashes or traversal.
	 *
	 * @param string $segment Segment.
	 * @return string
	 */
	private static function sanitize_segment( $segment ) {
		return preg_replace( '#\.{2,}#', '.', preg_replace( '#[^a-zA-Z0-9_\-.]#', '-', (string) $segment ) );
	}

	/**
	 * Sanitize a URL path for use as cache folders: unsafe characters (NUL
	 * included) become "-", then any run of dots becomes one, so nothing can
	 * rebuild "..".
	 *
	 * @param string $path URL path.
	 * @return string Path with one leading slash and no trailing slash.
	 */
	private static function sanitize_path( $path ) {
		$path = preg_replace( '#\.{2,}#', '.', preg_replace( '#[^a-zA-Z0-9/_\-.]#', '-', (string) $path ) );
		return '/' . trim( $path, '/' );
	}

	/**
	 * Recursively create a directory.
	 *
	 * @param string $dir Path.
	 * @return void
	 */
	private static function mkdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0755, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Write a file atomically (temp + rename) to avoid serving half-written HTML.
	 *
	 * @param string $file     Destination.
	 * @param string $contents Contents.
	 * @return bool
	 */
	private static function atomic_write( $file, $contents ) {
		$tmp = $file . '.' . getmypid() . '.tmp';
		if ( false === @file_put_contents( $tmp, $contents, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			return false;
		}
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.rename_rename -- atomic temp+rename; runs pre-WP in the drop-in.
			wp_delete_file( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false;
		}
		self::forget_compiled( $file );
		return true;
	}

	/**
	 * Make PHP's opcode cache drop its compiled copy of a file we just
	 * rewrote. Config and rules files are PHP includes: without this, a server
	 * that only re-checks file times every few seconds (or never, with
	 * opcache.validate_timestamps=0) keeps running the OLD settings — caching
	 * stays off after being switched on, or a new exclusion is ignored.
	 *
	 * @param string $file Absolute path.
	 * @return void
	 */
	public static function forget_compiled( $file ) {
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- may be restricted by opcache.restrict_api.
		}
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir Path.
	 * @return void
	 */
	private static function rrmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_link( $path ) ) {
				wp_delete_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- never recurse into symlinks.
			} elseif ( is_dir( $path ) ) {
				self::rrmdir( $path );
			} else {
				wp_delete_file( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- recursive cache purge; runs pre-WP in the drop-in.
	}
}
