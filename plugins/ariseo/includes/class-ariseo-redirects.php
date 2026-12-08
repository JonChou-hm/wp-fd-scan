<?php
/**
 * Redirects, automatic 301s when URLs change, and a privacy-friendly 404 log.
 *
 * Redirects run in PHP only; AriSEO never writes .htaccess. The 404 log keeps
 * the path, a hit count, dates and the referring host — no IP address, no user agent.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Redirect manager.
 */
class AriSEO_Redirects {

	const DB_VERSION  = '1';
	const INDEX       = 'ariseo_redirect_index';
	const DELETED     = 'ariseo_deleted_urls';
	const PRUNE_EVENT = 'ariseo_prune_404';
	const CODES       = array( 301, 302, 307, 308, 410, 451 );
	const MAX_INDEX   = 3000;

	/**
	 * Most rules kept in the autoloaded index.
	 */
	const AUTOLOAD_MAX = 300;

	/**
	 * Most new 404 log rows per hour (hits on known rows are always counted).
	 */
	const MAX_NEW_404_PER_HOUR = 300;
	const MAX_404     = 5000;

	/**
	 * Query parameters that only track campaigns; ignored when matching a redirect.
	 */
	const TRACKING = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'dclid', 'yclid', 'mc_cid', 'mc_eid', '_ga', '_gl' );

	/**
	 * Old URLs captured before a post or term is saved.
	 *
	 * @var array
	 */
	private static $before = array();

	/**
	 * Set when AriSEO itself answered with 410/451, so the request is not logged as a 404.
	 *
	 * @var bool
	 */
	private static $handled = false;

	/**
	 * During bulk imports the lookup index is rebuilt once at the end.
	 *
	 * @var bool
	 */
	private static $bulk = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		self::maybe_install();
		// Front-end work only for the features that are on (Dashboard → Features).
		if ( AriSEO_Options::get( 'redirects_enabled' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		}
		if ( AriSEO_Options::get( 'log_404' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_log_404' ), 99 );
		}
		add_action( 'pre_post_update', array( __CLASS__, 'remember_post' ), 10, 1 );
		add_action( 'post_updated', array( __CLASS__, 'post_updated' ), 10, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'post_removed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'post_removed' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'post_restored' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'post_published' ), 20, 3 );
		add_action( 'edit_terms', array( __CLASS__, 'remember_term' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'term_updated' ), 10, 3 );
		add_action( self::PRUNE_EVENT, array( __CLASS__, 'prune_404' ) );
		// The daily clean-up only runs while there is a 404 log to clean.
		$scheduled = wp_next_scheduled( self::PRUNE_EVENT );
		if ( AriSEO_Options::get( 'log_404' ) ) {
			if ( ! $scheduled ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_EVENT );
			}
		} elseif ( $scheduled ) {
			wp_clear_scheduled_hook( self::PRUNE_EVENT );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Storage                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Redirects table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ariseo_redirects';
	}

	/**
	 * 404 log table name.
	 *
	 * @return string
	 */
	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'ariseo_404';
	}

	/**
	 * Create or upgrade the tables when the schema version changes.
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION === get_option( 'ariseo_db_version' ) || get_transient( 'ariseo_db_retry' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		$log     = self::log_table();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(255) NOT NULL,
				match_type varchar(10) NOT NULL DEFAULT 'exact',
				target text NOT NULL,
				target_path varchar(255) NOT NULL DEFAULT '',
				code smallint(4) unsigned NOT NULL DEFAULT 301,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime NULL DEFAULT NULL,
				created datetime NOT NULL,
				origin varchar(40) NOT NULL DEFAULT 'manual',
				note varchar(255) NOT NULL DEFAULT '',
				enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				KEY source (source(191)),
				KEY target_path (target_path(191))
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				path varchar(255) NOT NULL,
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				referrer varchar(191) NOT NULL DEFAULT '',
				first_seen datetime NOT NULL,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY path (path(191)),
				KEY last_seen (last_seen)
			) {$charset};"
		);
		if ( '' === $wpdb->last_error && self::table_exists( $table ) && self::table_exists( $log ) ) {
			update_option( 'ariseo_db_version', self::DB_VERSION, true );
		} else {
			// Do not retry the schema change on every request.
			set_transient( 'ariseo_db_retry', 1, HOUR_IN_SECONDS );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Paths                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Normalise a URL or path to the form redirects are stored in: "/path" relative
	 * to the site, lower case, decoded, no query string, no trailing slash.
	 *
	 * @param string $url URL or path.
	 * @return string Empty string for URLs on another host.
	 */
	public static function normalize( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( false === $parts ) {
			return '';
		}
		if ( ! empty( $parts['host'] ) && ! self::same_host( $parts['host'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
		$path = '/' . ltrim( $path, '/' );

		// Sites in a sub-folder: store paths relative to the site.
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$base = '/' . trim( $base, '/' );
		if ( '/' !== $base && ( $path === $base || 0 === strpos( $path, $base . '/' ) ) ) {
			$path = substr( $path, strlen( $base ) );
			$path = '' === $path ? '/' : $path;
		}

		$path = function_exists( 'mb_strtolower' ) ? mb_strtolower( $path ) : strtolower( $path );
		$path = preg_replace( '#/+#', '/', $path );
		return '/' === $path ? '/' : untrailingslashit( $path );
	}

	/**
	 * Whether two host names are the same site, with or without "www.".
	 *
	 * @param string $a Host.
	 * @param string $b Host.
	 * @return bool
	 */
	public static function same_host( $a, $b ) {
		$strip = function ( $host ) {
			$host = strtolower( trim( (string) $host, ". \t" ) );
			return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		};
		return '' !== $strip( $a ) && $strip( $a ) === $strip( $b );
	}

	/**
	 * Normalise a query string for matching: parameter names in lower case, sorted,
	 * campaign tracking parameters and empty names dropped.
	 *
	 * @param string $query Query string, with or without the "?".
	 * @return string Empty when nothing is left.
	 */
	public static function normalize_query( $query ) {
		$query = ltrim( trim( (string) $query ), '?' );
		if ( '' === $query ) {
			return '';
		}
		$pairs = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$bits = explode( '=', $pair, 2 );
			$name = strtolower( rawurldecode( str_replace( '+', ' ', $bits[0] ) ) );
			$val  = isset( $bits[1] ) ? rawurldecode( str_replace( '+', ' ', $bits[1] ) ) : '';
			if ( '' === trim( $name ) || in_array( $name, self::TRACKING, true ) ) {
				continue;
			}
			$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $val );
		}
		sort( $pairs, SORT_STRING );
		return implode( '&', array_unique( $pairs ) );
	}

	/**
	 * The stored form of a source: the normalised path, plus "?query" when it has one.
	 *
	 * @param string $url URL or path.
	 * @return string Empty string for URLs on another host.
	 */
	public static function source_key( $url ) {
		$path = self::normalize( $url );
		if ( '' === $path ) {
			return '';
		}
		$query = self::normalize_query( (string) wp_parse_url( trim( (string) $url ), PHP_URL_QUERY ) );
		return '' === $query ? $path : $path . '?' . $query;
	}

	/**
	 * Full URL for a stored target.
	 *
	 * @param string $target Target as stored (path or URL).
	 * @return string
	 */
	public static function target_url( $target ) {
		$target = trim( (string) $target );
		if ( '' === $target ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $target ) ) {
			return $target;
		}
		return home_url( '/' . ltrim( $target, '/' ) );
	}

	/**
	 * Path of a post's or term's live URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function path_of( $url ) {
		return $url ? self::normalize( $url ) : '';
	}

	/* ------------------------------------------------------------------ */
	/* Lookup and redirect                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Small autoloaded index of enabled sources, so most requests need no query.
	 *
	 * @return array exact => [ path => id ], prefix => [ path => id ], big => bool.
	 */
	public static function index() {
		$index = get_option( self::INDEX );
		if ( is_array( $index ) && isset( $index['exact'], $index['prefix'] ) ) {
			return $index;
		}
		return self::rebuild_index();
	}

	/**
	 * Rebuild the lookup index after a change.
	 *
	 * @return array
	 */
	public static function rebuild_index() {
		global $wpdb;
		$table = self::table();
		$index = array(
			'exact'  => array(),
			'prefix' => array(),
			'big'    => false,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; the index itself is the cache.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE enabled = 1", $table ) );
		if ( '' !== $wpdb->last_error ) {
			// Table missing or unreadable: keep redirects off rather than guess.
			return $index;
		}
		if ( $count > self::MAX_INDEX ) {
			$index['big'] = true;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, match_type FROM %i WHERE enabled = 1", $table ), ARRAY_A );
			if ( '' !== $wpdb->last_error ) {
				return $index;
			}
			foreach ( (array) $rows as $row ) {
				$bucket                                 = 'prefix' === $row['match_type'] ? 'prefix' : 'exact';
				$index[ $bucket ][ (string) $row['source'] ] = (int) $row['id'];
			}
		}
		// Loaded on every request when small; a long list is read only when a page is not found
		// in WordPress's own cache, so big sites do not carry it on every admin and front-end load.
		$size = count( $index['exact'] ) + count( $index['prefix'] );
		update_option( self::INDEX, $index, $size <= self::AUTOLOAD_MAX );
		return $index;
	}

	/**
	 * Find the redirect for a path. A rule written for the exact query string wins;
	 * otherwise the rules for the path alone apply.
	 *
	 * @param string $path  Normalised path.
	 * @param string $query Normalised query string (see normalize_query()).
	 * @return array|null Row.
	 */
	public static function find( $path, $query = '' ) {
		global $wpdb;
		$table = self::table();
		$index = self::index();
		$id    = 0;

		if ( '' !== $query ) {
			$key = $path . '?' . $query;
			if ( empty( $index['big'] ) ) {
				$row = null;
				if ( isset( $index['exact'][ $key ] ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
					$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND enabled = 1", $table, (int) $index['exact'][ $key ] ), ARRAY_A );
				}
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE source = %s AND match_type = 'exact' AND enabled = 1 LIMIT 1", $table, $key ), ARRAY_A );
			}
			if ( $row ) {
				return $row;
			}
		}

		if ( empty( $index['big'] ) ) {
			if ( isset( $index['exact'][ $path ] ) ) {
				$id = (int) $index['exact'][ $path ];
			} else {
				$best = '';
				foreach ( $index['prefix'] as $prefix => $prefix_id ) {
					$prefix = (string) $prefix;
					if ( ( $path === $prefix || 0 === strpos( $path, rtrim( $prefix, '/' ) . '/' ) ) && strlen( $prefix ) > strlen( $best ) ) {
						$best = $prefix;
						$id   = (int) $prefix_id;
					}
				}
			}
			if ( ! $id ) {
				return null;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND enabled = 1", $table, $id ), ARRAY_A );
			return $row ? $row : null;
		}

		return self::find_db( $path );
	}

	/**
	 * Find the redirect for a path straight from the database
	 * (exact match first, then the longest matching prefix).
	 *
	 * @param string $path Normalised path.
	 * @return array|null Row.
	 */
	public static function find_db( $path ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE source = %s AND match_type = 'exact' AND enabled = 1 LIMIT 1", $table, $path ), ARRAY_A );
		if ( $row ) {
			return $row;
		}
		$candidates = array();
		$parts      = explode( '/', trim( $path, '/' ) );
		while ( $parts && '' !== $parts[0] ) {
			$candidates[] = '/' . implode( '/', $parts );
			array_pop( $parts );
		}
		if ( ! $candidates ) {
			return null;
		}
		$in = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE match_type = 'prefix' AND enabled = 1 AND source IN ($in) ORDER BY LENGTH(source) DESC LIMIT 1", array_merge( array( $table ), $candidates ) ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Redirect the current request when a rule matches.
	 */
	public static function maybe_redirect() {
		if ( ! AriSEO_Options::get( 'redirects_enabled' ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = self::normalize( $uri );
		if ( '' === $path ) {
			return;
		}
		$query = self::normalize_query( (string) wp_parse_url( $uri, PHP_URL_QUERY ) );
		$row   = self::find( $path, $query );
		if ( ! $row ) {
			return;
		}
		$by_query = false !== strpos( (string) $row['source'], '?' );
		self::count_hit( (int) $row['id'] );
		$code = (int) $row['code'];

		if ( 410 === $code || 451 === $code ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( $code );
			nocache_headers();
			self::$handled = true;
			return;
		}

		$target = self::target_url( $row['target'] );
		if ( '' === $target || ( $by_query ? self::source_key( $target ) === $row['source'] : self::normalize( $target ) === $path ) ) {
			return; // Never redirect a URL to itself.
		}
		// Keep the visitor's query (campaign tags, filters) unless the rule was written for it.
		$raw_query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		if ( ! $by_query && '' !== $raw_query && false === strpos( $target, '?' ) ) {
			$target .= '?' . $raw_query;
		}
		$code = in_array( $code, array( 301, 302, 307, 308 ), true ) ? $code : 301;
		// The target was entered by a site administrator and may point to another site.
		wp_redirect( $target, $code, 'AriSEO' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- admin-defined target.
		exit;
	}

	/**
	 * Count a hit.
	 *
	 * @param int $id Redirect ID.
	 */
	private static function count_hit( $id ) {
		global $wpdb;
		$table = self::table();
		// A lost hit count must never block the visitor's redirect, so a failure here is
		// deliberately not acted on; the redirect itself does not depend on this write.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; a counter is not cached.
		$ok = $wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d", $table, current_time( 'mysql', true ), $id ) );
		if ( false === $ok && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'AriSEO: could not count a hit for redirect ' . (int) $id . ': ' . $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug mode only.
		}
	}

	/* ------------------------------------------------------------------ */
	/* Create, update, delete                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Add (or replace) a redirect. Chains are flattened so visitors never hop twice.
	 *
	 * @param string $source     Source path or URL on this site.
	 * @param string $target     Target path or URL (empty for 410/451).
	 * @param int    $code       HTTP status.
	 * @param string $match_type exact|prefix.
	 * @param string $origin     manual|auto|import:{plugin}.
	 * @param string $note       Note.
	 * @return int|WP_Error Redirect ID.
	 */
	public static function add( $source, $target, $code = 301, $match_type = 'exact', $origin = 'manual', $note = '' ) {
		global $wpdb;
		$table      = self::table();
		$raw_source = trim( (string) $source );
		$source     = self::normalize( $raw_source );
		$code       = in_array( (int) $code, self::CODES, true ) ? (int) $code : 301;
		$match_type = 'prefix' === $match_type ? 'prefix' : 'exact';
		$target     = self::clean_target( $target );

		// An address with a ? part (/?p=12) matches only that exact query, never the bare path.
		$query = self::normalize_query( (string) wp_parse_url( $raw_source, PHP_URL_QUERY ) );
		if ( '' !== $query && '' !== $source ) {
			if ( 'prefix' === $match_type ) {
				return new WP_Error( 'ariseo_source_query', __( 'A rule for everything under a path cannot include a ? part. Use an exact match for addresses such as /?p=12.', 'ariseo' ) );
			}
			$source .= '?' . $query;
		} elseif ( '' === $source || '/' === $source ) {
			return new WP_Error( 'ariseo_source', __( 'Enter the old address as a path on this site, for example /old-page/. The home page itself cannot be redirected.', 'ariseo' ) );
		}
		$gone = in_array( $code, array( 410, 451 ), true );
		if ( ! $gone && '' === $target ) {
			return new WP_Error( 'ariseo_target', __( 'Enter where visitors should go.', 'ariseo' ) );
		}
		if ( $gone ) {
			$target = '';
		}

		// Follow existing redirects from the target, so A→B plus B→C becomes A→C.
		$hops = 0;
		while ( ! $gone && $hops < 5 ) {
			$target_path = self::normalize( self::target_url( $target ) );
			if ( '' === $target_path ) {
				break; // External target.
			}
			if ( $target_path === $source ) {
				return new WP_Error( 'ariseo_loop', __( 'That redirect would send the page to itself.', 'ariseo' ) );
			}
			$next = self::find_db( $target_path );
			if ( ! $next || in_array( (int) $next['code'], array( 410, 451 ), true ) || '' === $next['target'] ) {
				break;
			}
			if ( (string) $next['target_path'] === $source && 'exact' === $next['match_type'] ) {
				// The target used to redirect here (a slug changed and then changed back):
				// the newer redirect wins and the old one goes.
				if ( ! self::delete( (int) $next['id'] ) ) {
					return new WP_Error( 'ariseo_db', __( 'The redirect could not be saved. Please try again.', 'ariseo' ) );
				}
				break;
			}
			$target = $next['target'];
			++$hops;
		}

		$target_path = '' === $target ? '' : self::normalize( self::target_url( $target ) );
		$data        = array(
			'source'      => $source,
			'match_type'  => $match_type,
			'target'      => $target,
			'target_path' => $target_path,
			'code'        => $code,
			'origin'      => substr( sanitize_key( str_replace( ':', '-', $origin ) ), 0, 40 ),
			'note'        => substr( sanitize_text_field( $note ), 0, 255 ),
			'enabled'     => 1,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source = %s AND match_type = %s LIMIT 1", $table, $source, $match_type ) );
		if ( $existing ) {
			$ok = false !== $wpdb->update( $table, $data, array( 'id' => $existing ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$id = $existing;
		} else {
			$data['created'] = current_time( 'mysql', true );
			$ok              = false !== $wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			$id              = (int) $wpdb->insert_id;
		}
		if ( ! $ok || ! $id ) {
			return new WP_Error( 'ariseo_db', __( 'The redirect could not be saved. Please try again.', 'ariseo' ) );
		}

		// Point older redirects that led to this source straight at the new target.
		$tidy = true;
		if ( ! $gone ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
			$tidy = false !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET target = %s, target_path = %s WHERE target_path = %s AND id <> %d", $table, $target, $target_path, $source, $id ) );
		}
		// A live page at the new target must not keep redirecting away.
		$tidy = self::delete_by_source( $target_path, $id ) && $tidy;

		if ( ! self::$bulk ) {
			self::rebuild_index();
		}
		self::forget_deleted( $source );
		if ( ! $tidy ) {
			// The redirect itself is saved; older rules still work but may take an extra hop.
			return new WP_Error( 'ariseo_db_partial', __( 'The redirect was saved, but older redirects that point to it could not be updated. Save it again to retry.', 'ariseo' ), array( 'id' => $id ) );
		}
		return $id;
	}

	/**
	 * Clean a target: keep full URLs, turn same-site URLs into paths.
	 *
	 * @param string $target Raw target.
	 * @return string
	 */
	private static function clean_target( $target ) {
		$target = trim( (string) $target );
		if ( '' === $target ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $target ) ) {
			$path = self::normalize( $target );
			if ( '' === $path ) {
				return esc_url_raw( $target, array( 'http', 'https' ) );
			}
			$query = (string) wp_parse_url( $target, PHP_URL_QUERY );
			$path  = (string) wp_parse_url( $target, PHP_URL_PATH );
			$base  = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			if ( '' !== $base && 0 === strpos( $path, $base ) ) {
				$path = substr( $path, strlen( $base ) );
			}
			$target = '/' . ltrim( $path, '/' ) . ( '' !== $query ? '?' . $query : '' );
		}
		$target = '/' . ltrim( $target, '/' );
		return esc_url_raw( $target ) ? substr( sanitize_text_field( $target ), 0, 2000 ) : '';
	}

	/**
	 * Remove an exact redirect for a path (used when a page goes live at that address).
	 *
	 * @param string $path   Path.
	 * @param int    $except Keep this ID.
	 * @return bool False when the database refused the delete.
	 */
	private static function delete_by_source( $path, $except = 0 ) {
		if ( '' === $path ) {
			return true;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source = %s AND match_type = 'exact' AND id <> %d", $table, $path, (int) $except ) );
	}

	/**
	 * Delete a redirect.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$ok = false !== $wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		if ( ! self::$bulk ) {
			self::rebuild_index();
		}
		return $ok;
	}

	/**
	 * Switch a redirect on or off.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public static function toggle( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$ok = false !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET enabled = 1 - enabled WHERE id = %d", $table, (int) $id ) );
		self::rebuild_index();
		return $ok;
	}

	/**
	 * One redirect.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $table, (int) $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * A page of redirects for the admin list.
	 *
	 * @param int    $page   Page.
	 * @param string $search Search text.
	 * @param int    $per    Per page.
	 * @return array rows, total.
	 */
	public static function query( $page = 1, $search = '', $per = 50 ) {
		global $wpdb;
		$table  = self::table();
		$search = trim( (string) $search );
		$offset = max( 0, ( (int) $page - 1 ) * $per );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- admin list of a custom table.
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ( source LIKE %s OR target LIKE %s OR note LIKE %s )', $table, $like, $like, $like ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ( source LIKE %s OR target LIKE %s OR note LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d', $table, $like, $like, $like, $per, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
			'error' => $wpdb->last_error,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Automatic redirects                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Whether a post type is one AriSEO watches.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function watched( $post_type ) {
		$types = AriSEO_Options::post_types();
		return isset( $types[ $post_type ] ) && 'attachment' !== $post_type;
	}

	/**
	 * Remember a published post's address (and its children's) before it is saved.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remember_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! self::watched( $post->post_type ) || ! AriSEO_Options::get( 'auto_redirect' ) ) {
			return;
		}
		$urls = array( $post->ID => self::path_of( get_permalink( $post ) ) );
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$children = get_pages(
				array(
					'child_of'    => $post->ID,
					'post_type'   => $post->post_type,
					'post_status' => 'publish',
					'number'      => 200,
				)
			);
			foreach ( (array) $children as $child ) {
				$urls[ $child->ID ] = self::path_of( get_permalink( $child ) );
			}
		}
		self::$before[ 'post_' . $post->ID ] = $urls;
	}

	/**
	 * Add 301s when a published post's address changed.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $after   After.
	 * @param WP_Post $before  Before.
	 */
	public static function post_updated( $post_id, $after, $before ) {
		$key = 'post_' . $post_id;
		if ( empty( self::$before[ $key ] ) ) {
			return;
		}
		$urls = self::$before[ $key ];
		unset( self::$before[ $key ] );
		if ( 'publish' !== $after->post_status ) {
			return;
		}
		// A parent page with many children: rebuild the lookup index once, not once per child.
		$many       = count( $urls ) > 1;
		self::$bulk = $many;
		foreach ( $urls as $id => $old ) {
			clean_post_cache( $id );
			$link = get_permalink( $id );
			$new  = self::path_of( $link );
			if ( '' !== $old && '' !== $new && $old !== $new && '/' !== $old ) {
				// Store the real permalink so the visitor lands on it in one hop (trailing slash kept).
				self::add( $old, $link, 301, 'exact', 'auto' );
			}
		}
		if ( $many ) {
			self::$bulk = false;
			self::rebuild_index();
		}
	}

	/**
	 * A post went live: an exact redirect away from its address would hide it, so drop it.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function post_published( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! self::watched( $post->post_type ) ) {
			return;
		}
		$path = self::path_of( get_permalink( $post ) );
		if ( '' !== $path && '/' !== $path ) {
			global $wpdb;
			$table = self::table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source = %s AND match_type = 'exact'", $table, $path ) );
			if ( $deleted ) {
				self::rebuild_index();
			}
		}
	}

	/**
	 * Remember a published post's address when it is trashed or deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function post_removed( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! self::watched( $post->post_type ) ) {
			return;
		}
		$path = self::path_of( get_permalink( $post ) );
		if ( '' === $path || '/' === $path || self::find( $path ) ) {
			return;
		}
		$list          = get_option( self::DELETED, array() );
		$list          = is_array( $list ) ? $list : array();
		$list[ $path ] = array(
			'title' => wp_strip_all_tags( $post->post_title ),
			'time'  => time(),
			'post'  => (int) $post->ID,
		);
		update_option( self::DELETED, array_slice( $list, -50, 50, true ), false );
	}

	/**
	 * A restored post is live again: forget its removal.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function post_restored( $post_id ) {
		$list = get_option( self::DELETED, array() );
		if ( ! is_array( $list ) ) {
			return;
		}
		foreach ( $list as $path => $item ) {
			if ( isset( $item['post'] ) && (int) $item['post'] === (int) $post_id ) {
				unset( $list[ $path ] );
			}
		}
		update_option( self::DELETED, $list, false );
	}

	/**
	 * Forget a removed URL once it has a redirect.
	 *
	 * @param string $path Path.
	 */
	public static function forget_deleted( $path ) {
		$list = get_option( self::DELETED, array() );
		if ( is_array( $list ) && isset( $list[ $path ] ) ) {
			unset( $list[ $path ] );
			update_option( self::DELETED, $list, false );
		}
	}

	/**
	 * Remember a term's address before it is edited.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function remember_term( $term_id, $taxonomy ) {
		$taxes = AriSEO_Options::taxonomies();
		if ( ! isset( $taxes[ $taxonomy ] ) || ! AriSEO_Options::get( 'auto_redirect' ) ) {
			return;
		}
		$link = get_term_link( (int) $term_id, $taxonomy );
		if ( ! is_wp_error( $link ) ) {
			self::$before[ 'term_' . $term_id ] = self::path_of( $link );
		}
	}

	/**
	 * Add a 301 when a term's address changed.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function term_updated( $term_id, $tt_id, $taxonomy ) {
		$key = 'term_' . $term_id;
		if ( empty( self::$before[ $key ] ) ) {
			return;
		}
		$old = self::$before[ $key ];
		unset( self::$before[ $key ] );
		clean_term_cache( $term_id, $taxonomy );
		$link = get_term_link( (int) $term_id, $taxonomy );
		$new  = is_wp_error( $link ) ? '' : self::path_of( $link );
		if ( '' !== $new && $old !== $new ) {
			self::add( $old, $link, 301, 'exact', 'auto' );
		}
	}

	/* ------------------------------------------------------------------ */
	/* 404 log                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Requests that are scanner noise, not lost visitors.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_noise( $path ) {
		$noise = '#(^/wp-(login|admin|content/plugins|includes)|xmlrpc|\.(php\d?|env|git|svn|bak|old|sql|ini|log|cgi|asp|aspx|jsp|ya?ml|DS_Store)$|/\.well-known/|/(cgi-bin|phpmyadmin|vendor|node_modules)(/|$)|\.(map|ico)$)#i';
		/**
		 * Whether a 404 path should be left out of the log.
		 *
		 * @param bool   $noise Noise.
		 * @param string $path  Path.
		 */
		return (bool) apply_filters( 'ariseo_404_is_noise', (bool) preg_match( $noise, $path ), $path );
	}

	/**
	 * Log a 404 (path, count, dates and referring host only).
	 */
	public static function maybe_log_404() {
		if ( self::$handled || ! is_404() || ! AriSEO_Options::get( 'log_404' ) || is_admin() ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = self::normalize( $uri );
		if ( '' === $path || strlen( $path ) > 255 || self::is_noise( $path ) ) {
			return;
		}
		$referrer = '';
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$host     = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST );
			$referrer = $host ? substr( strtolower( (string) $host ), 0, 191 ) : '';
		}
		self::record_404( $path, $referrer );
	}

	/**
	 * Add one hit for a 404 path.
	 *
	 * @param string $path     Path.
	 * @param string $referrer Referring host.
	 * @return bool
	 */
	public static function record_404( $path, $referrer = '' ) {
		global $wpdb;
		// "/" is the home page: a 404 there is a junk query (/?p=abc, a spam search), never a page to redirect.
		if ( '/' === $path || '' === $path ) {
			return false;
		}
		$log = self::log_table();
		$now = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; a counter is not cached.
		// Count on the oldest row for the path. Two first visits at the same moment can both insert;
		// the daily clean-up merges such twins and the list adds them up until then.
		$row = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE path = %s ORDER BY id ASC LIMIT 1", $log, $path ) );
		if ( '' !== $wpdb->last_error ) {
			return false;
		}
		$updated = 0;
		if ( $row ) {
			if ( '' !== $referrer ) {
				$updated = $wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_seen = %s, referrer = %s WHERE id = %d", $log, $now, $referrer, $row ) );
			} else {
				$updated = $wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_seen = %s WHERE id = %d", $log, $now, $row ) );
			}
		}
		// phpcs:enable
		if ( false === $updated ) {
			return false;
		}
		if ( 0 === (int) $updated ) {
			// A scanner can ask for thousands of made-up addresses; stop adding new rows for the hour.
			if ( self::new_404_rows_last_hour() >= self::MAX_NEW_404_PER_HOUR ) {
				return false;
			}
			return false !== $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
				$log,
				array(
					'path'       => $path,
					'hits'       => 1,
					'referrer'   => $referrer,
					'first_seen' => $now,
					'last_seen'  => $now,
				)
			);
		}
		return true;
	}

	/**
	 * New 404 log rows in the last hour.
	 *
	 * @return int
	 */
	public static function new_404_rows_last_hour() {
		global $wpdb;
		$log = self::log_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; only runs before inserting a new row.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE first_seen > %s", $log, gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
	}

	/**
	 * Most-hit 404s for the admin list.
	 *
	 * @param int $limit Rows.
	 * @return array rows, total, error.
	 */
	public static function top_404( $limit = 100 ) {
		global $wpdb;
		$log = self::log_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin list of a custom table.
		// One line per address, even before the daily clean-up has merged rows recorded at the same moment.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT MIN(id) AS id, path, SUM(hits) AS hits, MAX(referrer) AS referrer, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen FROM %i GROUP BY path ORDER BY hits DESC, last_seen DESC LIMIT %d", $log, $limit ), ARRAY_A );
		$error = $wpdb->last_error;
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT path) FROM %i", $log ) );
		// phpcs:enable
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
			'error' => '' !== $error ? $error : $wpdb->last_error,
		);
	}

	/**
	 * Delete one 404 row, or all of them.
	 *
	 * @param int $id Row ID, or 0 for all.
	 * @return bool
	 */
	public static function clear_404( $id = 0 ) {
		global $wpdb;
		$log = self::log_table();
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
			$path = $wpdb->get_var( $wpdb->prepare( "SELECT path FROM %i WHERE id = %d", $log, (int) $id ) );
			if ( null === $path ) {
				return '' === $wpdb->last_error;
			}
			return false !== $wpdb->delete( $log, array( 'path' => (string) $path ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		}
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id > 0", $log ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
	}

	/**
	 * Daily clean-up: drop old 404 rows and keep the table small.
	 *
	 * @return bool False when a delete failed (a retry is scheduled).
	 */
	public static function prune_404() {
		$ok = true;
		global $wpdb;
		$log  = self::log_table();
		$days = max( 1, (int) AriSEO_Options::get( 'log_404_days' ) );
		$cut  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table maintenance.
		$ok    = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE last_seen < %s", $log, $cut ) );
		// Merge rows for the same address into the oldest one.
		$twins = $wpdb->get_results( $wpdb->prepare( "SELECT path, MIN(id) AS keep_id, SUM(hits) AS hits, MIN(first_seen) AS first_seen, MAX(last_seen) AS last_seen FROM %i GROUP BY path HAVING COUNT(*) > 1 LIMIT 500", $log ), ARRAY_A );
		foreach ( (array) $twins as $twin ) {
			$ok = false !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = %d, first_seen = %s, last_seen = %s WHERE id = %d", $log, (int) $twin['hits'], $twin['first_seen'], $twin['last_seen'], (int) $twin['keep_id'] ) ) && $ok;
			$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE path = %s AND id <> %d", $log, $twin['path'], (int) $twin['keep_id'] ) ) && $ok;
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $log ) );
		if ( $count > self::MAX_404 ) {
			$keep_from = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i ORDER BY last_seen DESC LIMIT 1 OFFSET %d", $log, self::MAX_404 - 1 ) );
			$stamp     = (string) $wpdb->get_var( $wpdb->prepare( "SELECT last_seen FROM %i WHERE id = %d", $log, $keep_from ) );
			if ( '' !== $stamp ) {
				$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE last_seen < %s", $log, $stamp ) ) && $ok;
			}
		}
		// phpcs:enable
		if ( ! $ok ) {
			// Try again in an hour instead of waiting a full day, unless a run is already due by then
			// (WordPress refuses a second event for the same hook within 10 minutes of another).
			$next = wp_next_scheduled( self::PRUNE_EVENT );
			if ( ! $next || $next > time() + HOUR_IN_SECONDS + 10 * MINUTE_IN_SECONDS ) {
				wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::PRUNE_EVENT );
			}
		}
		return $ok;
	}

	/* ------------------------------------------------------------------ */
	/* Import from other plugins                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Redirect sources found in other plugins.
	 *
	 * @return array id => [ label, count ].
	 */
	public static function import_sources() {
		$out = array();
		foreach ( array(
			'rankmath'    => 'Rank Math',
			'redirection' => 'Redirection',
			'slimseo'     => 'Slim SEO',
			'seopress'    => 'SEOPress',
			'tsf'         => 'The SEO Framework',
			'smartcrawl'  => 'SmartCrawl',
		) as $id => $label ) {
			$rows = self::read_source( $id );
			if ( is_wp_error( $rows ) ) {
				continue;
			}
			if ( $rows ) {
				$out[ $id ] = array(
					'label' => $label,
					'count' => count( $rows ),
				);
			}
		}
		return $out;
	}

	/**
	 * Read another plugin's redirects as [ source, target, code, match ].
	 *
	 * @param string $id Source id.
	 * @return array|WP_Error
	 */
	public static function read_source( $id ) {
		global $wpdb;
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-off admin import from other plugins' tables.
		switch ( $id ) {
			case 'rankmath':
				$table = $wpdb->prefix . 'rank_math_redirections';
				if ( ! self::table_exists( $table ) ) {
					return array();
				}
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to, header_code FROM %i WHERE status = 'active' LIMIT 5000", $table ), ARRAY_A );
				if ( '' !== $wpdb->last_error ) {
					return new WP_Error( 'ariseo_read', $wpdb->last_error );
				}
				foreach ( (array) $rows as $row ) {
					$sources = maybe_unserialize( $row['sources'] );
					foreach ( is_array( $sources ) ? $sources : array() as $src ) {
						$cmp = isset( $src['comparison'] ) ? $src['comparison'] : 'exact';
						if ( empty( $src['pattern'] ) || ! in_array( $cmp, array( 'exact', 'start' ), true ) ) {
							continue;
						}
						$out[] = array( $src['pattern'], $row['url_to'], (int) $row['header_code'], 'start' === $cmp ? 'prefix' : 'exact' );
					}
				}
				break;
			case 'redirection':
				$table = $wpdb->prefix . 'redirection_items';
				if ( ! self::table_exists( $table ) ) {
					return array();
				}
				// URL redirects, plus "error" rules that answer 410 Gone.
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT url, action_data, action_code, action_type FROM %i WHERE status = 'enabled' AND regex = 0 AND match_type = 'url' AND ( action_type = 'url' OR ( action_type = 'error' AND action_code = 410 ) ) LIMIT 5000", $table ), ARRAY_A );
				if ( '' !== $wpdb->last_error ) {
					return new WP_Error( 'ariseo_read', $wpdb->last_error );
				}
				foreach ( (array) $rows as $row ) {
					$out[] = array( $row['url'], 'error' === $row['action_type'] ? '' : (string) $row['action_data'], (int) $row['action_code'], 'exact' );
				}
				break;
			case 'smartcrawl':
				$table = $wpdb->prefix . 'smartcrawl_redirects';
				if ( ! self::table_exists( $table ) ) {
					return array();
				}
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT source, path, destination, type, options FROM %i LIMIT 5000", $table ), ARRAY_A );
				if ( '' !== $wpdb->last_error ) {
					return new WP_Error( 'ariseo_read', $wpdb->last_error );
				}
				foreach ( (array) $rows as $row ) {
					if ( 'regex' === $row['path'] || false !== strpos( (string) $row['options'], 'regex' ) ) {
						continue;
					}
					// SmartCrawl stores the destination as JSON: a URL string, or { "id": post ID }.
					$dest = json_decode( (string) $row['destination'], true );
					if ( null === $dest ) {
						$dest = (string) $row['destination'];
					}
					if ( is_array( $dest ) ) {
						$dest = ! empty( $dest['id'] ) ? (string) get_permalink( (int) $dest['id'] ) : '';
					}
					$code  = (int) $row['type'];
					$out[] = array( $row['source'], (string) $dest, $code ? $code : 301, 'exact' );
				}
				break;
			case 'slimseo':
				$list = get_option( 'ss_redirects', array() );
				foreach ( is_array( $list ) ? $list : array() as $r ) {
					if ( ! is_array( $r ) || empty( $r['enable'] ) || empty( $r['from'] ) ) {
						continue;
					}
					$cond = isset( $r['condition'] ) ? $r['condition'] : 'exact-match';
					if ( ! in_array( $cond, array( 'exact-match', 'start-with' ), true ) ) {
						continue;
					}
					$out[] = array( $r['from'], isset( $r['to'] ) ? $r['to'] : '', isset( $r['type'] ) ? (int) $r['type'] : 301, 'start-with' === $cond ? 'prefix' : 'exact' );
				}
				break;
			case 'seopress':
			case 'tsf':
				// Per-post redirects: the post's own address is the source.
				$keys = 'seopress' === $id ? array( '_seopress_redirections_value' ) : array( 'redirect' );
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 5000", $keys[0] ), ARRAY_A );
				if ( '' !== $wpdb->last_error ) {
					return new WP_Error( 'ariseo_read', $wpdb->last_error );
				}
				foreach ( (array) $rows as $row ) {
					$pid = (int) $row['post_id'];
					if ( 'seopress' === $id && 'yes' !== get_post_meta( $pid, '_seopress_redirections_enabled', true ) ) {
						continue;
					}
					$code  = 'seopress' === $id ? (int) get_post_meta( $pid, '_seopress_redirections_type', true ) : 301;
					$link  = get_permalink( $pid );
					if ( $link ) {
						$out[] = array( $link, $row['meta_value'], $code ? $code : 301, 'exact' );
					}
				}
				break;
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * Import another plugin's redirects.
	 *
	 * @param string $id Source id.
	 * @return array|WP_Error added, skipped.
	 */
	public static function import( $id ) {
		$rows = self::read_source( $id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$added      = 0;
		$skipped    = 0;
		self::$bulk = true;
		foreach ( $rows as $r ) {
			$result = self::add( $r[0], $r[1], $r[2], $r[3], 'import-' . $id );
			if ( is_wp_error( $result ) && 'ariseo_db_partial' !== $result->get_error_code() ) {
				++$skipped;
			} else {
				++$added;
			}
		}
		self::$bulk = false;
		self::rebuild_index();
		return array(
			'added'   => $added,
			'skipped' => $skipped,
		);
	}

	/**
	 * Whether a database table exists.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* CSV                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * All redirects as CSV text (source,target,code,match,note).
	 *
	 * @return string
	 */
	public static function export_csv() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- export of a custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT source, target, code, match_type, note FROM %i ORDER BY id ASC", $table ), ARRAY_A );
		$out  = "source,target,code,match,note\n";
		foreach ( (array) $rows as $row ) {
			$out .= implode( ',', array_map( array( __CLASS__, 'csv_cell' ), $row ) ) . "\n";
		}
		return $out;
	}

	/**
	 * Escape one CSV cell (also neutralises spreadsheet formulas).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function csv_cell( $value ) {
		$value = (string) $value;
		if ( preg_match( '/^[=+\-@]/', $value ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * Import CSV text: source,target[,code[,match]] per line; a header row is skipped.
	 *
	 * @param string $csv CSV text.
	 * @return array added, skipped.
	 */
	public static function import_csv( $csv ) {
		$added      = 0;
		$skipped    = 0;
		self::$bulk = true;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $csv ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cells = str_getcsv( $line, ',', '"', '' );
			if ( isset( $cells[0] ) && 'source' === strtolower( trim( $cells[0] ) ) ) {
				continue;
			}
			$source = isset( $cells[0] ) ? ltrim( trim( $cells[0] ), "'" ) : '';
			$target = isset( $cells[1] ) ? ltrim( trim( $cells[1] ), "'" ) : '';
			$code   = isset( $cells[2] ) && is_numeric( trim( $cells[2] ) ) ? (int) $cells[2] : 301;
			$match  = isset( $cells[3] ) && 'prefix' === trim( $cells[3] ) ? 'prefix' : 'exact';
			$result = self::add( $source, $target, $code, $match, 'import-csv' );
			if ( is_wp_error( $result ) && 'ariseo_db_partial' !== $result->get_error_code() ) {
				++$skipped;
			} else {
				++$added;
			}
		}
		self::$bulk = false;
		self::rebuild_index();
		return array(
			'added'   => $added,
			'skipped' => $skipped,
		);
	}
}
