<?php
/**
 * Background scanner — chunked, persistent, resumable.
 *
 * Designed to scale to sites with thousands of pages WITHOUT touching the
 * AutoRankMe SaaS backend during the scan. The scan runs entirely inside
 * the user's own WordPress install via wp-cron, processes a small chunk
 * (~30s of work) every minute, and pushes any newly found dead URLs to
 * the SaaS backend in batches.
 *
 * State machine:
 *
 *   idle ──start()──▶ collecting_sitemap ──▶ checking_sitemap ──▶ checking_internal ──▶ done
 *                                                                                          │
 *                                                                                          ▼
 *                                                                                       (back to idle)
 *
 * Each transition saves state to wp_options so the scan survives WP
 * process restarts, deploys, and PHP timeouts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Background_Scanner {

	const STATE_OPTION   = 'autorankme_scan_state';
	const RESULTS_OPTION = 'autorankme_scan_results';
	const CHUNK_SIZE     = 40;          // URLs / links per chunk
	const TIME_BUDGET    = 25;          // seconds per chunk run

	public static function init() {
		add_action( 'autorankme_process_jobs', array( __CLASS__, 'tick' ) );
	}

	/**
	 * Start (or restart) a scan. Called by REST endpoint or admin button.
	 */
	public static function start( array $opts = array() ): array {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-link-scanner.php';

		// Pull live data from third-party integrations FIRST so they appear
		// immediately even before our own scan touches a single URL.
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-integrations.php';
		$third_party = Autorankme_Integrations::fetch_all();

		// Collect sitemap URLs (one-time at scan start)
		$sitemap_urls = self::collect_sitemap_urls( $opts['sitemap_limit'] ?? 5000 );

		// Collect post IDs we want to walk for internal links
		$post_query = new WP_Query( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $opts['post_limit'] ?? 500,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		) );
		$post_ids = $post_query->posts;

		$state = array(
			'scan_id'         => wp_generate_uuid4(),
			'phase'           => 'checking_sitemap',
			'started_at'      => time(),
			'updated_at'      => time(),
			'sitemap_urls'    => $sitemap_urls,
			'sitemap_cursor'  => 0,
			'post_ids'        => $post_ids,
			'post_cursor'     => 0,
			'totals'          => array(
				'sitemap'      => count( $sitemap_urls ),
				'posts'        => count( $post_ids ),
				'urls_checked' => 0,
				'links_checked' => 0,
				'dead_found'   => 0,
				'pushed'       => 0,
			),
			'cache_status'    => array(),  // url => status (dedupe HEADs)
		);

		update_option( self::STATE_OPTION, $state, false );

		// Pre-load third-party data into the results buffer so it gets
		// flushed on the next tick
		if ( $third_party ) {
			$buffer = get_option( self::RESULTS_OPTION, array() );
			if ( ! is_array( $buffer ) ) $buffer = array();
			foreach ( $third_party as $row ) {
				$buffer[] = $row;
			}
			update_option( self::RESULTS_OPTION, $buffer, false );
		}

		// Kick the first chunk immediately so the user sees activity
		self::tick();

		return self::status();
	}

	/**
	 * One chunk of work. Called by wp-cron every minute.
	 */
	public static function tick() {
		$state = get_option( self::STATE_OPTION );
		if ( ! $state || empty( $state['phase'] ) ) return;
		if ( in_array( $state['phase'], array( 'done', 'idle' ), true ) ) return;

		@set_time_limit( self::TIME_BUDGET + 15 );
		$start = microtime( true );

		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-link-scanner.php';

		$buffer = get_option( self::RESULTS_OPTION, array() );
		if ( ! is_array( $buffer ) ) $buffer = array();

		$processed = 0;

		// Phase: checking sitemap URLs
		if ( $state['phase'] === 'checking_sitemap' ) {
			$urls = $state['sitemap_urls'] ?? array();
			$cursor = (int) ( $state['sitemap_cursor'] ?? 0 );

			while ( $cursor < count( $urls ) && $processed < self::CHUNK_SIZE ) {
				if ( microtime( true ) - $start > self::TIME_BUDGET ) break;

				$url = $urls[ $cursor ];
				$status = self::head_status( $url );
				$state['cache_status'][ $url ] = $status;
				$state['totals']['urls_checked']++;

				if ( $status >= 400 ) {
					$buffer[] = array(
						'url'         => $url,
						'hits'        => 0,
						'first_seen'  => time(),
						'last_seen'   => time(),
						'status_code' => $status,
						'referrer'    => 'sitemap.xml',
						'source'      => 'autorankme',
					);
					$state['totals']['dead_found']++;
				}

				$cursor++;
				$processed++;
			}
			$state['sitemap_cursor'] = $cursor;

			if ( $cursor >= count( $urls ) ) {
				$state['phase'] = 'checking_internal';
			}
		}

		// Phase: checking internal links inside posts
		elseif ( $state['phase'] === 'checking_internal' ) {
			$post_ids = $state['post_ids'] ?? array();
			$cursor = (int) ( $state['post_cursor'] ?? 0 );
			$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
			$cache = $state['cache_status'] ?? array();

			while ( $cursor < count( $post_ids ) && $processed < self::CHUNK_SIZE ) {
				if ( microtime( true ) - $start > self::TIME_BUDGET ) break;

				$post = get_post( $post_ids[ $cursor ] );
				$cursor++;
				if ( ! $post || empty( $post->post_content ) ) continue;

				$source_url = get_permalink( $post );
				$content = apply_filters( 'the_content', $post->post_content );
				$dom = new DOMDocument();
				libxml_use_internal_errors( true );
				$dom->loadHTML(
					'<?xml encoding="UTF-8"><div>' . $content . '</div>',
					LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
				);
				libxml_clear_errors();

				foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
					$href = $a->getAttribute( 'href' );
					if ( ! $href || $href[0] === '#' ) continue;
					if ( strpos( $href, 'mailto:' ) === 0 || strpos( $href, 'tel:' ) === 0 ) continue;

					$absolute = self::resolve_url( $href, $source_url );
					if ( ! $absolute ) continue;
					$host = wp_parse_url( $absolute, PHP_URL_HOST );
					if ( $host !== $home_host ) continue;

					if ( ! isset( $cache[ $absolute ] ) ) {
						$cache[ $absolute ] = self::head_status( $absolute );
						$state['totals']['links_checked']++;
					}
					$status = $cache[ $absolute ];

					if ( $status >= 400 ) {
						$buffer[] = array(
							'url'         => $absolute,
							'hits'        => 0,
							'first_seen'  => time(),
							'last_seen'   => time(),
							'status_code' => $status,
							'referrer'    => $source_url,
							'source'      => 'autorankme',
						);
						$state['totals']['dead_found']++;
					}
				}

				$processed++;
				if ( microtime( true ) - $start > self::TIME_BUDGET ) break;
			}
			$state['cache_status'] = $cache;
			$state['post_cursor'] = $cursor;

			if ( $cursor >= count( $post_ids ) ) {
				$state['phase'] = 'done';
			}
		}

		$state['updated_at'] = time();
		update_option( self::STATE_OPTION, $state, false );
		update_option( self::RESULTS_OPTION, $buffer, false );

		// Flush buffer to backend if we have new dead URLs
		if ( count( $buffer ) > 0 ) {
			self::flush();
		}
	}

	/**
	 * Push the buffered dead URLs to AutoRankMe SaaS in one batch.
	 */
	public static function flush() {
		$buffer = get_option( self::RESULTS_OPTION, array() );
		if ( ! is_array( $buffer ) || empty( $buffer ) ) return;

		$site_id = Autorankme_Plugin::get_site_id();
		if ( ! $site_id ) return;

		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-api-client.php';
		$payload = array( 'hits' => $buffer );
		$resp = Autorankme_API_Client::post( "/api/sites/{$site_id}/four-oh-fours", $payload );

		if ( ! is_wp_error( $resp ) ) {
			delete_option( self::RESULTS_OPTION );
			$state = get_option( self::STATE_OPTION );
			if ( $state ) {
				$state['totals']['pushed'] = ( $state['totals']['pushed'] ?? 0 ) + count( $buffer );
				update_option( self::STATE_OPTION, $state, false );
			}
		}
	}

	/**
	 * Return current scan progress for the REST status endpoint.
	 */
	public static function status(): array {
		$state = get_option( self::STATE_OPTION );
		if ( ! $state ) {
			return array(
				'phase'    => 'idle',
				'totals'   => null,
				'sources'  => Autorankme_Integrations::detect_sources(),
			);
		}

		$totals = $state['totals'] ?? array();
		$sitemap_total = max( 1, $totals['sitemap'] ?? 1 );
		$post_total    = max( 1, $totals['posts'] ?? 1 );

		$progress = 0.0;
		if ( $state['phase'] === 'checking_sitemap' ) {
			$progress = ( $state['sitemap_cursor'] / $sitemap_total ) * 0.5;
		} elseif ( $state['phase'] === 'checking_internal' ) {
			$progress = 0.5 + ( $state['post_cursor'] / $post_total ) * 0.5;
		} elseif ( $state['phase'] === 'done' ) {
			$progress = 1.0;
		}

		return array(
			'phase'           => $state['phase'],
			'progress'        => round( $progress, 3 ),
			'totals'          => $totals,
			'started_at'      => $state['started_at'] ?? null,
			'updated_at'      => $state['updated_at'] ?? null,
			'sitemap_cursor'  => $state['sitemap_cursor'] ?? 0,
			'post_cursor'     => $state['post_cursor'] ?? 0,
			'sources'         => Autorankme_Integrations::detect_sources(),
		);
	}

	public static function cancel() {
		delete_option( self::STATE_OPTION );
		delete_option( self::RESULTS_OPTION );
		return array( 'phase' => 'idle' );
	}

	// ── Helpers (mirror class-link-scanner.php) ──

	private static function collect_sitemap_urls( int $limit ): array {
		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-link-scanner.php';
		$rc = new ReflectionClass( 'Autorankme_Link_Scanner' );
		$m  = $rc->getMethod( 'collect_sitemap_urls' );
		$m->setAccessible( true );
		return $m->invoke( null, $limit );
	}

	private static function head_status( string $url ): int {
		$resp = wp_remote_head( $url, array(
			'timeout' => 4, 'redirection' => 3,
			'user-agent' => 'AutoRankMeSEO/1.0 (+plugin background scan)',
		) );
		if ( is_wp_error( $resp ) ) {
			$resp = wp_remote_get( $url, array(
				'timeout' => 4, 'redirection' => 3,
				'user-agent' => 'AutoRankMeSEO/1.0 (+plugin background scan)',
			) );
			if ( is_wp_error( $resp ) ) return 0;
		}
		return (int) wp_remote_retrieve_response_code( $resp );
	}

	private static function resolve_url( string $href, string $base ): string {
		if ( preg_match( '#^https?://#i', $href ) ) return $href;
		if ( strpos( $href, '//' ) === 0 ) {
			$scheme = wp_parse_url( $base, PHP_URL_SCHEME );
			return $scheme . ':' . $href;
		}
		$parts = wp_parse_url( $base );
		$origin = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' );
		if ( $href[0] === '/' ) return $origin . $href;
		$path = $parts['path'] ?? '/';
		$path = preg_replace( '#/[^/]*$#', '/', $path );
		return $origin . $path . $href;
	}
}

Autorankme_Background_Scanner::init();
