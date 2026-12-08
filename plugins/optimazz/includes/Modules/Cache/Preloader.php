<?php
/**
 * Cache preloader — warms the page cache so visitors never hit a cold MISS.
 *
 * Collects front-end URLs (home + published pages/posts) and fetches any that
 * are not already freshly cached via loopback requests, which populate the
 * cache exactly as a real anonymous visit would.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache;

defined( 'ABSPATH' ) || exit;

class Preloader {

	const HOOK = 'optimazz_preload_cache';

	/**
	 * Option holding where an automatic preload stopped (chunked runs).
	 */
	const CURSOR = 'optimazz_preload_cursor';

	/**
	 * Transient caching the URL list during a run, so each step / chunk does
	 * not re-query every post and term.
	 */
	const URLS_CACHE = 'optimazz_preload_urls';

	/**
	 * Transient set while an automatic chunk is running, so two chunks never
	 * run at once (a chunk's own warm-up requests can make WordPress start
	 * the next scheduled chunk while this one is still going).
	 */
	const LOCK = 'optimazz_preload_lock';

	/**
	 * Pages to rebuild in the background after their post changed (their old
	 * copies are served as stale until then), and the cron hook that does it.
	 */
	const REBUILD      = 'optimazz_rebuild_urls';
	const REBUILD_HOOK = 'optimazz_rebuild_stale';

	/**
	 * Max pages warmed per automatic chunk; the next chunk continues from there
	 * (keeps each cron run light on large sites while still covering them all).
	 *
	 * @return int
	 */
	private static function batch_limit() {
		/**
		 * Filter how many URLs the preloader warms per run.
		 *
		 * @param int $limit Default 50.
		 */
		return (int) apply_filters( 'optimazz_preload_batch', 50 );
	}

	/**
	 * All front-end URLs to warm, sitemap-style and most-important first:
	 * home → static front / blog page → every public post type (pages, posts,
	 * then custom types), newest first → busiest public taxonomy archives
	 * (categories, tags, product categories …). This covers the whole site the
	 * way a visitor and a sitemap would, not just pages and posts.
	 *
	 * @param bool $fresh Rebuild the list instead of reusing the one cached
	 *                    for the current run.
	 * @return string[]
	 */
	public static function collect_all_urls( $fresh = true ) {
		if ( ! $fresh ) {
			$cached = get_transient( self::URLS_CACHE );
			if ( is_array( $cached ) && $cached ) {
				return $cached;
			}
		}
		$urls = self::build_urls();
		set_transient( self::URLS_CACHE, $urls, HOUR_IN_SECONDS );
		return $urls;
	}

	/**
	 * Post types worth warming: public, viewable types that visitors reach.
	 * Skips page-builder template libraries and other internal types (they are
	 * "public" for previews but excluded from search — visitors never land on
	 * them), so the preload does not waste time on pages nobody opens.
	 *
	 * @return string[]
	 */
	private static function post_types() {
		$skip = array( 'attachment', 'elementor_library', 'e-landing-page', 'e-floating-buttons', 'fl-builder-template', 'et_pb_layout', 'ct_template', 'bricks_template', 'oxy_user_library', 'wp_block', 'jet-engine', 'jet-theme-core', 'ae_global_templates', 'brizy_template', 'kadence_element', 'gp_elements', 'astra-advanced-hook', 'thrive_template' );
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( in_array( $type->name, $skip, true ) || ! empty( $type->exclude_from_search ) || ! is_post_type_viewable( $type ) ) {
				continue;
			}
			$types[] = $type->name;
		}
		// Prioritise page > post > other custom types.
		$ordered = array_values( array_intersect( array( 'page', 'post' ), $types ) );
		/**
		 * Filter which post types the preloader warms.
		 *
		 * @param string[] $types Post type names, most important first.
		 */
		return (array) apply_filters( 'optimazz_preload_post_types', array_values( array_unique( array_merge( $ordered, $types ) ) ) );
	}

	/**
	 * What the preload list is made of, e.g. "10 pages, 25 posts, 40 products,
	 * 12 category pages" — so a total much larger than the Pages count makes sense.
	 *
	 * @return string
	 */
	public static function breakdown() {
		$counts = get_transient( self::URLS_CACHE . '_breakdown' );
		if ( ! is_array( $counts ) ) {
			return '';
		}
		$parts = array();
		if ( ! empty( $counts['__home'] ) ) {
			$parts[] = __( 'the home page', 'optimazz' );
		}
		foreach ( $counts as $group => $n ) {
			if ( ! $n || '__terms' === $group || '__home' === $group ) {
				continue;
			}
			$obj     = get_post_type_object( $group );
			$parts[] = $n . ' ' . ( $obj ? strtolower( 1 === $n ? $obj->labels->singular_name : $obj->labels->name ) : $group );
		}
		if ( ! empty( $counts['__terms'] ) ) {
			/* translators: %d: number of category / tag archive pages. */
			$parts[] = sprintf( _n( '%d category or tag page', '%d category and tag pages', $counts['__terms'], 'optimazz' ), $counts['__terms'] );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Build the URL list (see collect_all_urls()).
	 *
	 * @return string[]
	 */
	private static function build_urls() {
		/**
		 * Cap on how many URLs the preload will warm in total.
		 *
		 * @param int $max Default 300.
		 */
		$max    = max( 1, (int) apply_filters( 'optimazz_preload_max', 300 ) );
		$urls   = array( home_url( '/' ) );
		$groups = array( '__home' => array( home_url( '/' ) ) ); // Source of each URL, for breakdown().

		// A static front page and/or posts page first, when configured.
		foreach ( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) as $pid ) {
			if ( $pid > 0 ) {
				$link = get_permalink( $pid );
				if ( $link ) {
					$urls[] = $link;
				}
			}
		}

		// Public post types visitors reach, page > post > other custom types.
		foreach ( self::post_types() as $pt ) {
			if ( count( $urls ) >= $max ) {
				break;
			}
			$ids = get_posts(
				array(
					'post_type'      => $pt,
					'post_status'    => 'publish',
					'posts_per_page' => $max,
					'fields'         => 'ids',
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$link = get_permalink( $id );
				if ( $link ) {
					$urls[]               = $link;
					$groups[ $pt ][] = $link;
				}
			}
		}

		// Busiest public taxonomy term archives (skip the internal post_format).
		if ( count( $urls ) < $max ) {
			$taxes = get_taxonomies( array( 'public' => true ), 'names' );
			unset( $taxes['post_format'] );
			if ( ! empty( $taxes ) ) {
				$terms = get_terms(
					array(
						'taxonomy'   => array_values( $taxes ),
						'hide_empty' => true,
						'number'     => $max,
						'orderby'    => 'count',
						'order'      => 'DESC',
					)
				);
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$link = get_term_link( $term );
						if ( ! is_wp_error( $link ) ) {
							$urls[]                = $link;
							$groups['__terms'][] = $link;
						}
					}
				}
			}
		}

		/**
		 * Filter the full list of URLs to preload.
		 *
		 * @param string[] $urls URLs.
		 */
		$urls = apply_filters( 'optimazz_preload_urls', $urls );
		$urls = array_values( array_unique( array_filter( $urls ) ) );
		$urls = array_values( array_filter( $urls, array( __CLASS__, 'is_cacheable_url' ) ) );
		$urls = array_slice( $urls, 0, $max );

		// How many of the FINAL list came from each source (for breakdown()).
		// Each URL counts once, under the first source that listed it (the home
		// page may also be the static front Page).
		$owner = array();
		foreach ( $groups as $group => $links ) {
			foreach ( $links as $link ) {
				if ( ! isset( $owner[ $link ] ) ) {
					$owner[ $link ] = $group;
				}
			}
		}
		$counts = array();
		foreach ( $urls as $url ) {
			if ( isset( $owner[ $url ] ) ) {
				$counts[ $owner[ $url ] ] = ( isset( $counts[ $owner[ $url ] ] ) ? $counts[ $owner[ $url ] ] : 0 ) + 1;
			}
		}
		set_transient( self::URLS_CACHE . '_breakdown', $counts, HOUR_IN_SECONDS );
		return $urls;
	}

	/**
	 * Leave out pages that are never cached anyway — WooCommerce cart,
	 * checkout and account pages, and anything matching the "Never cache these
	 * URLs" setting — so the preload neither wastes time on them nor reports
	 * them as "not cached".
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_cacheable_url( $url ) {
		static $never = null;
		if ( null === $never ) {
			$never = array();
			if ( function_exists( 'wc_get_page_id' ) ) {
				foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
					$id = (int) wc_get_page_id( $page );
					if ( $id > 0 ) {
						$never[] = untrailingslashit( (string) get_permalink( $id ) );
					}
				}
			}
			$cache = ( new \Optimazz\Core\Settings() )->for_module( 'cache' );
			$rules = isset( $cache['excluded_uris'] ) ? array_filter( (array) $cache['excluded_uris'] ) : array();
			$never = array( 'pages' => array_filter( $never ), 'rules' => $rules );
		}
		if ( in_array( untrailingslashit( $url ), $never['pages'], true ) ) {
			return false;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH ) . ( wp_parse_url( $url, PHP_URL_QUERY ) ? '?' . wp_parse_url( $url, PHP_URL_QUERY ) : '' );
		foreach ( $never['rules'] as $rule ) {
			if ( false !== strpos( $path, (string) $rule ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Warm one batch of URLs, for the interactive preload with live progress.
	 *
	 * Warms up to $limit pages but stops starting new ones once a few seconds
	 * have passed, so each admin request stays short (a request that runs too
	 * long is killed by PHP / the proxy and the browser gets a broken, non-JSON
	 * reply) while fast sites still move several pages per step.
	 *
	 * @param int $offset Start index into the URL list.
	 * @param int $limit  Max URLs to warm this batch.
	 * @return array{processed:int,warmed:int,cached:int,missed:int,diagnosis:string,total:int,done:bool}
	 */
	public static function warm_batch( $offset, $limit ) {
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
		$config = self::engine_config();
		// A new manual run (offset 0) rebuilds the list; later steps reuse it.
		$urls  = self::collect_all_urls( 0 === (int) $offset );
		$total = count( $urls );

		if ( empty( $config['enabled'] ) ) {
			return array(
				'processed' => 0,
				'warmed'    => 0,
				'total'     => $total,
				'done'      => true,
			);
		}

		$devices   = self::devices( $config );
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$slice     = array_slice( $urls, max( 0, (int) $offset ), max( 1, (int) $limit ) );
		$started   = microtime( true );
		$processed = 0;
		$warmed    = 0;
		$cached    = 0; // Pages fully in the cache (every device copy).
		$missed    = 0; // Pages the cache refused (see $diagnosis).
		$diagnosis = '';
		$blocked   = false;

		foreach ( $slice as $url ) {
			// Time budget: never START another page after ~5s in this request.
			if ( $processed > 0 && ( microtime( true ) - $started ) > 5 ) {
				break;
			}
			++$processed;
			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $site_host ) {
				continue;
			}
			$page    = self::warm_page( $url, $config, $devices );
			$warmed += $page['warmed'];
			if ( $page['blocked'] ) {
				$blocked = true;
				break;
			}
			if ( $page['ok'] ) {
				++$cached;
			} else {
				++$missed;
				$diagnosis = $page['diagnosis'];
			}
		}

		$result = array(
			'processed' => $processed,
			'warmed'    => $warmed,
			'cached'    => $cached,
			'missed'    => $missed,
			'diagnosis' => $diagnosis,
			'total'     => $total,
			'blocked'   => $blocked,
			'done'      => $blocked || ( $offset + $processed ) >= $total || 0 === $processed,
		);
		// First step: say what is being warmed, so "121 pages" is not a mystery.
		if ( 0 === (int) $offset ) {
			$result['breakdown'] = self::breakdown();
		}
		return $result;
	}

	/**
	 * Engine config for this site: on a network, the network settings merged
	 * with this site's own rules (ignored query args decide the cache key).
	 *
	 * @return array
	 */
	private static function engine_config() {
		$home = (array) wp_parse_url( home_url( '/' ) );
		return \Optimazz_Cache_Engine::config_for( \Optimazz_Cache_Engine::url_host( $home ), isset( $home['path'] ) ? $home['path'] : '/' );
	}

	/**
	 * Device copies to warm: desktop, plus mobile when a separate mobile cache is on.
	 *
	 * @param array $config Engine config.
	 * @return string[]
	 */
	private static function devices( array $config ) {
		return ! empty( $config['cache_mobile'] ) ? array( 'desktop', 'mobile' ) : array( 'desktop' );
	}

	/**
	 * Automatic (scheduled / after-change) preload of the WHOLE site.
	 *
	 * Runs in chunks: each run warms pages for a limited time (and at most
	 * optimazz_preload_batch pages), remembers where it stopped, and schedules
	 * the next chunk shortly after — so every page gets warmed, as with a
	 * manual preload, without one long job hitting the PHP time limit or
	 * loading the server.
	 *
	 * @return int Copies warmed in this chunk.
	 */
	public static function run() {
		$lock = get_transient( self::LOCK );
		if ( $lock && ( time() - (int) $lock ) < 180 ) {
			return 0; // Another chunk is running; it schedules the next one.
		}
		set_transient( self::LOCK, time(), 180 );
		try {
			return self::run_chunk();
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * One chunk of the automatic preload (see run()).
	 *
	 * @return int Copies warmed in this chunk.
	 */
	private static function run_chunk() {
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
		$config = self::engine_config();
		if ( empty( $config['enabled'] ) ) {
			delete_option( self::CURSOR );
			return 0;
		}

		wp_cache_delete( self::CURSOR, 'options' ); // Always read the latest position.
		$cursor = get_option( self::CURSOR );
		$fresh  = ! is_array( $cursor );
		if ( $fresh ) {
			$cursor = array(
				'offset' => 0,
				'warmed' => 0,
			);
		}
		// A new run rebuilds the URL list; continuation chunks reuse it.
		$urls  = self::collect_all_urls( $fresh );
		$total = count( $urls );

		// Same-origin only — the URL list is filterable, so this prevents the
		// preloader being turned into an SSRF vector.
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$devices   = self::devices( $config );

		// Background job: allow more time where the host permits it.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,Squiz.PHP.DiscouragedFunctions.Discouraged -- background cron job; some hosts disable it; the budget below still applies.
		}
		$limit  = (int) ini_get( 'max_execution_time' );
		$budget = $limit > 0 ? max( 10, min( 60, $limit - 10 ) ) : 60;

		$started = microtime( true );
		$done    = 0;
		$warmed  = 0;
		$offset  = (int) $cursor['offset'];
		while ( $offset < $total && $done < self::batch_limit() && ( microtime( true ) - $started ) < $budget ) {
			$url = $urls[ $offset ];
			++$offset;
			++$done;
			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $site_host ) {
				continue;
			}
			$page    = self::warm_page( $url, $config, $devices );
			$warmed += $page['warmed'];
			// The server / a firewall is blocking us — stop the whole run so we
			// do not keep hammering and make the block worse.
			if ( $page['blocked'] ) {
				delete_option( self::CURSOR );
				self::record_run( $cursor['warmed'] + $warmed, true );
				return $warmed;
			}
			if ( $page['warmed'] ) {
				self::pause(); // Gentle pacing so the burst never looks like an attack.
			}
		}

		if ( $offset < $total ) {
			// More to do: remember the position and continue shortly.
			update_option(
				self::CURSOR,
				array(
					'offset' => $offset,
					'warmed' => $cursor['warmed'] + $warmed,
				),
				false
			);
			if ( ! wp_next_scheduled( self::HOOK . '_once' ) ) {
				wp_schedule_single_event( time() + 15, self::HOOK . '_once' );
			}
			self::sync_due();
			return $warmed;
		}

		delete_option( self::CURSOR );
		self::record_run( $cursor['warmed'] + $warmed, false );
		return $warmed;
	}

	/**
	 * Whether a URL already has a fresh cache entry for the given device.
	 *
	 * @param string $url    URL.
	 * @param array  $config Engine config.
	 * @param string $device 'desktop' or 'mobile'.
	 * @return bool
	 */
	private static function is_cached( $url, array $config, $device = 'desktop' ) {
		$parts  = wp_parse_url( $url );
		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : 'https';
		$host   = \Optimazz_Cache_Engine::url_host( (array) $parts );
		$uri    = ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		$file   = \Optimazz_Cache_Engine::path_for( $scheme, $host, $uri, $device, $config );

		if ( ! is_readable( $file ) ) {
			return false;
		}
		$hours = (int) $config['lifespan_hours'];
		if ( $hours <= 0 ) {
			return true;
		}
		return ( time() - (int) filemtime( $file ) ) < ( $hours * HOUR_IN_SECONDS );
	}

	/**
	 * User-agent for a warm-up request.
	 *
	 * Identifies the warmer clearly so hosts / firewalls can allow-list it,
	 * and marks it as a bot so it is not counted as a real visitor. The name
	 * must NOT contain words that common WordPress firewalls blacklist in
	 * user-agents: the Perishable Press 5G/6G/7G/8G rules used by All-In-One
	 * Security and many hosts block any UA containing "loader", which is why
	 * the old "Optimazz-Preloader" name got every warm-up request rejected
	 * with 403. "CacheWarmer" matches none of those lists; the standard
	 * "Mozilla/5.0 (compatible; …; +url)" shape is how well-behaved crawlers
	 * identify themselves.
	 *
	 * @param string $device 'desktop' or 'mobile'.
	 * @return string
	 */
	private static function user_agent( $device ) {
		$ua = 'mobile' === $device
			? 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile (compatible; Optimazz-CacheWarmer/1.0; +https://wordpress.org/plugins/optimazz/)'
			: 'Mozilla/5.0 (compatible; Optimazz-CacheWarmer/1.0; +https://wordpress.org/plugins/optimazz/)';
		/**
		 * Filter the user-agent used by the cache preloader.
		 *
		 * @param string $ua     User-agent string.
		 * @param string $device 'desktop' or 'mobile'.
		 */
		return (string) apply_filters( 'optimazz_preload_user_agent', $ua, $device );
	}

	/**
	 * Fire one warm-up request and report what the cache did with it.
	 *
	 * @param string $url    URL.
	 * @param string $device 'desktop' or 'mobile'.
	 * @return array{code:int,result:string,server_cache:string}
	 */
	private static function warm_request( $url, $device = 'desktop' ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'blocking'    => true,
				'sslverify'   => false,
				'redirection' => 2,
				'user-agent'  => self::user_agent( $device ),
				'headers'     => array( 'X-Optimazz-Preload' => '1' ),
			)
		);
		return self::interpret( $res );
	}

	/**
	 * Read a warm-up response.
	 *
	 * @param array|\WP_Error $res Response in wp_remote_get() shape.
	 * @return array{code:int,result:string,server_cache:string}
	 *               result: 'stored', 'hit', 'bypass:<reason>' from the cache
	 *               engine, or '' when the engine never saw the request.
	 */
	private static function interpret( $res ) {
		if ( is_wp_error( $res ) ) {
			return array(
				'code'         => 0,
				'result'       => '',
				'server_cache' => '',
			);
		}
		$result = strtolower( (string) wp_remote_retrieve_header( $res, 'x-optimazz-result' ) );
		if ( '' === $result && 'HIT' === strtoupper( (string) wp_remote_retrieve_header( $res, 'x-optimazz-cache' ) ) ) {
			$result = 'hit';
		}
		return array(
			'code'         => (int) wp_remote_retrieve_response_code( $res ),
			'result'       => $result,
			'server_cache' => '' === $result ? self::server_cache_name( $res ) : '',
		);
	}

	/**
	 * Warm several device variants of one URL at the same time (desktop and
	 * mobile in parallel), which roughly halves the time per page. Falls back
	 * to one-by-one when parallel requests are unavailable or turned off.
	 *
	 * @param string   $url     URL.
	 * @param string[] $devices Device variants to warm.
	 * @return array<string,array{code:int,result:string,server_cache:string}> Keyed by device.
	 */
	private static function warm_requests( $url, array $devices ) {
		$class = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : ( class_exists( '\Requests' ) ? '\Requests' : '' );
		/**
		 * Whether to warm desktop and mobile copies in parallel.
		 *
		 * @param bool $parallel Default true.
		 */
		$parallel = count( $devices ) > 1 && '' !== $class && apply_filters( 'optimazz_preload_parallel', true );

		$out = array();
		if ( $parallel ) {
			$requests = array();
			foreach ( $devices as $device ) {
				$requests[ $device ] = array(
					'url'     => $url,
					'type'    => 'GET',
					'headers' => array( 'X-Optimazz-Preload' => '1' ),
					'options' => array(
						'useragent'        => self::user_agent( $device ),
						'timeout'          => 8,
						'connect_timeout'  => 8,
						'verify'           => false,
						'verifyname'       => false,
						'follow_redirects' => true,
						'redirects'        => 2,
					),
				);
			}
			try {
				$responses = $class::request_multiple( $requests );
				foreach ( $devices as $device ) {
					$r = isset( $responses[ $device ] ) ? $responses[ $device ] : null;
					$out[ $device ] = ( is_object( $r ) && isset( $r->status_code ) )
						? self::interpret(
							array(
								'headers'  => $r->headers,
								'response' => array( 'code' => (int) $r->status_code ),
							)
						)
						: self::interpret( new \WP_Error( 'optimazz_preload', 'request failed' ) );
				}
				return $out;
			} catch ( \Throwable $e ) {
				$out = array(); // Fall through to one-by-one.
			}
		}
		foreach ( $devices as $device ) {
			$out[ $device ] = self::warm_request( $url, $device );
		}
		return $out;
	}

	/**
	 * Warm every not-yet-cached device copy of one page.
	 *
	 * @param string   $url     URL.
	 * @param array    $config  Engine config.
	 * @param string[] $devices Device variants.
	 * @return array{warmed:int,ok:bool,blocked:bool,diagnosis:string}
	 *               ok = every copy is now in the cache.
	 */
	private static function warm_page( $url, array $config, array $devices ) {
		$todo = array();
		foreach ( $devices as $device ) {
			if ( ! self::is_cached( $url, $config, $device ) ) {
				$todo[] = $device;
			}
		}
		$out = array(
			'warmed'    => count( $todo ),
			'ok'        => true,
			'blocked'   => false,
			'diagnosis' => '',
		);
		if ( ! $todo ) {
			return $out;
		}
		foreach ( self::warm_requests( $url, $todo ) as $device => $res ) {
			// Firewall / rate-limit block: the caller stops the whole run so we
			// never keep hammering a server that is already blocking us.
			if ( self::is_blocked( $res['code'] ) ) {
				$out['blocked'] = true;
				$out['ok']      = false;
				return $out;
			}
			if ( ! in_array( $res['result'], array( 'stored', 'hit' ), true ) && ! self::is_cached( $url, $config, $device ) ) {
				$out['ok']        = false;
				$out['diagnosis'] = self::diagnose( $res );
			}
		}
		return $out;
	}

	/**
	 * Name of a server / CDN cache that answered the request before WordPress
	 * ran (so the Optimazz engine never saw it), from its response headers.
	 *
	 * @param array $res wp_remote_get() response.
	 * @return string '' when none detected.
	 */
	private static function server_cache_name( $res ) {
		$caches = array(
			'x-litespeed-cache' => 'LiteSpeed Cache',
			'cf-cache-status'   => 'Cloudflare',
			'x-sucuri-cache'    => 'Sucuri',
			'x-kinsta-cache'    => 'Kinsta',
			'x-proxy-cache'     => __( 'your host\'s server cache', 'optimazz' ),
			'x-nginx-cache'     => 'Nginx',
			'x-fastcgi-cache'   => 'FastCGI cache',
			'x-varnish-cache'   => 'Varnish',
			'x-cache'           => __( 'a server or CDN cache', 'optimazz' ),
		);
		foreach ( $caches as $header => $name ) {
			if ( false !== stripos( (string) wp_remote_retrieve_header( $res, $header ), 'hit' ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * Plain-language reason a warmed page did not end up in the cache, with
	 * what to do about it.
	 *
	 * @param array{code:int,result:string,server_cache:string} $res Result of warm_request().
	 * @return string
	 */
	private static function diagnose( array $res ) {
		if ( 0 === $res['code'] ) {
			return __( 'The site could not load its own pages (the loopback request failed or timed out). Some hosts block a server from requesting its own website — ask your host to allow it.', 'optimazz' );
		}

		// The cache engine never saw the request.
		if ( '' === $res['result'] ) {
			$owner = Dropin::conflict_owner();
			if ( null !== $owner ) {
				return sprintf(
					/* translators: %s: name of another caching plugin. */
					__( '%s controls page caching (advanced-cache.php), so Optimazz cannot save pages. Deactivate it, or use "Take over caching" in Cache health.', 'optimazz' ),
					'' !== $owner['name'] ? $owner['name'] : __( 'Another plugin', 'optimazz' )
				);
			}
			if ( ! Dropin::is_ours() ) {
				return __( 'The cache file advanced-cache.php is missing. Turn Page Cache off and on again to reinstall it, and make sure the wp-content folder is writable.', 'optimazz' );
			}
			if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
				return __( 'WP_CACHE is not enabled in wp-config.php, so WordPress never loads the cache. Make wp-config.php writable and save the Cache settings, or add define( \'WP_CACHE\', true ); yourself.', 'optimazz' );
			}
			if ( '' !== $res['server_cache'] ) {
				return sprintf(
					/* translators: %s: name of a server or CDN cache, e.g. "Cloudflare". */
					__( '%s answered from its own cache before WordPress ran, so Optimazz never saw these requests. Purge that cache, or turn it off for HTML pages if you want Optimazz to cache them.', 'optimazz' ),
					$res['server_cache']
				);
			}
			return __( 'The Optimazz cache engine did not run for these requests. Usually a server-level cache or proxy (for example LiteSpeed, Varnish or a host cache) answers before WordPress loads. Check Cache health, or ask your host.', 'optimazz' );
		}

		$reason = 0 === strpos( $res['result'], 'bypass:' ) ? substr( $res['result'], 7 ) : $res['result'];
		if ( 0 === strpos( $reason, 'status-' ) ) {
			return sprintf(
				/* translators: %s: HTTP status code, e.g. 404. */
				__( 'Pages answered with HTTP %s instead of 200, and only normal pages are cached. Check that these URLs open correctly.', 'optimazz' ),
				substr( $reason, 7 )
			);
		}
		$messages = array(
			'disabled'        => __( 'Page Cache is switched off.', 'optimazz' ),
			'donotcachepage'  => __( 'Another plugin or the theme marks these pages "do not cache" (DONOTCACHEPAGE), so they are skipped. Membership, security or form plugins often do this.', 'optimazz' ),
			'host-mismatch'   => __( 'The web address used to reach the site does not match the WordPress Site Address (for example www vs non-www). Check Settings → General.', 'optimazz' ),
			'write-failed'    => __( 'Cache files could not be written. Make the wp-content/cache folder writable (permissions 755).', 'optimazz' ),
			'excluded-url'    => __( 'These pages match your "Never cache these URLs" setting.', 'optimazz' ),
			'excluded-cookie' => __( 'A cookie on the request matches your "Never cache when these cookies are set" setting.', 'optimazz' ),
			'excluded-agent'  => __( 'The preloader\'s user-agent matches your "Never cache for these user agents" setting.', 'optimazz' ),
			'empty-page'      => __( 'The pages came back empty or almost empty, so there was nothing to cache.', 'optimazz' ),
			'is-user-logged-in' => __( 'WordPress treated the request as logged in, so it was not cached.', 'optimazz' ),
			'is-404'          => __( 'These URLs show a "not found" (404) page, which is never cached.', 'optimazz' ),
		);
		if ( isset( $messages[ $reason ] ) ) {
			return $messages[ $reason ];
		}
		/* translators: %s: internal reason code. */
		return sprintf( __( 'The cache skipped these pages (reason: %s).', 'optimazz' ), $reason );
	}

	/**
	 * Whether a status code means the server (or a firewall / WAF / security
	 * plugin) is blocking or rate-limiting us. When we see this we must STOP
	 * warming rather than keep hammering a server that is already saying no.
	 *
	 * @param int $code HTTP status code.
	 * @return bool
	 */
	private static function is_blocked( $code ) {
		return in_array( (int) $code, array( 403, 429, 503 ), true );
	}

	/**
	 * Brief pause between loopback requests so a warm never looks like an
	 * attack to a rate-limiter. Filterable; 0 disables the pause.
	 *
	 * @return void
	 */
	private static function pause() {
		$ms = (int) apply_filters( 'optimazz_preload_delay_ms', 200 );
		if ( $ms > 0 ) {
			usleep( min( $ms, 2000 ) * 1000 ); // Cap at 2s so it can never wedge cron.
		}
	}

	/**
	 * Ensure the recurring preload event is scheduled (or cleared).
	 *
	 * @param bool $enabled Whether preloading is on.
	 * @return void
	 */
	public static function schedule( $enabled, $interval = 'twicedaily' ) {
		if ( ! in_array( $interval, array( 'hourly', 'twicedaily', 'daily' ), true ) ) {
			$interval = 'twicedaily';
		}
		$next = wp_next_scheduled( self::HOOK );
		if ( $enabled ) {
			// (Re)schedule when missing or when the chosen interval changed.
			if ( $next && wp_get_schedule( self::HOOK ) !== $interval ) {
				wp_clear_scheduled_hook( self::HOOK );
				$next = false;
			}
			if ( ! $next ) {
				wp_schedule_event( time() + 60, $interval, self::HOOK );
			}
		} elseif ( $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
		self::sync_due();
	}

	/**
	 * Queue a one-off preload run shortly from now (e.g. after a full purge).
	 *
	 * @return void
	 */
	public static function queue_soon() {
		// The cache was just cleared: restart any half-finished run from the top.
		delete_option( self::CURSOR );
		if ( ! wp_next_scheduled( self::HOOK . '_once' ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK . '_once' );
		}
		self::sync_due();
	}

	/**
	 * Rebuild these pages in the background now (their cached copies were
	 * just marked stale). Runs on the next WordPress load or cache hit.
	 *
	 * @param string[] $urls Absolute URLs.
	 * @return void
	 */
	public static function queue_rebuild( array $urls ) {
		$pending = array_values( array_unique( array_merge( (array) get_option( self::REBUILD, array() ), $urls ) ) );
		update_option( self::REBUILD, array_slice( $pending, 0, 200 ), false );
		if ( ! wp_next_scheduled( self::REBUILD_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::REBUILD_HOOK ); // +1: on_shutdown() rejects a render from the second the page went stale.
		}
		self::sync_due();
	}

	/**
	 * Cron handler for queue_rebuild(): warm the queued pages, for about 20
	 * seconds per run; whatever is left is queued again. A page nobody
	 * rebuilds still gets a fresh copy from its next visitor.
	 *
	 * @return void
	 */
	public static function rebuild() {
		$urls = array_values( (array) get_option( self::REBUILD, array() ) );
		delete_option( self::REBUILD );
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
		$config = self::engine_config();
		if ( empty( $config['enabled'] ) ) {
			$urls = array();
		}
		$devices = self::devices( $config );
		$start   = time();
		foreach ( $urls as $i => $url ) {
			if ( time() - $start >= 20 ) {
				self::queue_rebuild( array_slice( $urls, $i ) );
				return;
			}
			if ( is_string( $url ) && self::is_cacheable_url( $url ) ) {
				$res = self::warm_page( $url, $config, $devices );
				if ( $res['blocked'] ) {
					break; // A firewall is blocking us; visitors rebuild the rest.
				}
			}
		}
		self::sync_due(); // Or the engine keeps seeing this finished run as overdue.
	}

	/**
	 * Earliest pending preload run (recurring or one-off), or 0.
	 *
	 * @return int Unix timestamp.
	 */
	public static function next_due() {
		$times = array_filter( array( (int) wp_next_scheduled( self::HOOK ), (int) wp_next_scheduled( self::HOOK . '_once' ), (int) wp_next_scheduled( self::REBUILD_HOOK ) ) );
		return $times ? min( $times ) : 0;
	}

	/**
	 * Tell the cache engine when the next preload is due.
	 *
	 * WP-Cron only runs when WordPress itself loads — but cache HITs are served
	 * by advanced-cache.php without loading WordPress, so on a fully cached site
	 * scheduled preloads would never run. The engine reads this small file on
	 * each HIT and, once a run is overdue, triggers wp-cron.php in the
	 * background (see Optimazz_Cache_Engine::maybe_kick_cron()).
	 *
	 * @return void
	 */
	public static function sync_due() {
		if ( ! class_exists( '\Optimazz_Cache_Engine' ) ) {
			require_once OPTIMAZZ_DIR . 'includes/Modules/Cache/engine.php';
		}
		\Optimazz_Cache_Engine::write_cron_due( self::next_due(), site_url( 'wp-cron.php' ), is_multisite() ? get_current_blog_id() : 0 );
	}

	/**
	 * Record the outcome of an automatic run (shown on the dashboard).
	 *
	 * @param int  $warmed  Pages warmed.
	 * @param bool $blocked Whether a firewall stopped the run.
	 * @return void
	 */
	private static function record_run( $warmed, $blocked ) {
		update_option(
			'optimazz_last_preload',
			array(
				'time'    => time(),
				'warmed'  => (int) $warmed,
				'blocked' => (bool) $blocked,
			),
			false
		);
		self::sync_due();
	}
}
