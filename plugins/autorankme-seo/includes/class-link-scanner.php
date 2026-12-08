<?php
/**
 * Active link scanner — runs inside WP, finds dead URLs proactively.
 *
 * Two modes:
 *   1. scan_sitemap()      — fetches /sitemap.xml (and Yoast/RankMath/AIOSEO
 *                            sitemap indexes), HEAD-checks each URL, returns
 *                            any that 404.
 *   2. scan_internal_links() — walks the most recent N posts, extracts every
 *                              <a href>, resolves relative URLs, and HEAD-
 *                              checks any internal one. Reports broken links
 *                              with the SOURCE post they appear in.
 *
 * Both run on the WP server so they:
 *   - Bypass Cloudflare/uPress (same-host requests)
 *   - Don't burn external API quota
 *   - See exactly what's on the live site (not the cached crawl)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Link_Scanner {

	/**
	 * Scan the site's sitemap(s) and return any URLs that return >= 400.
	 *
	 * @param int $limit          Max URLs to check (safety cap to avoid runaway scans)
	 * @param int $time_budget    Soft time budget in seconds — abort early if exceeded
	 * @return array              [{url, status_code}, ..., 'checked' => N, 'truncated' => bool]
	 */
	public static function scan_sitemap( int $limit = 200, int $time_budget = 50 ): array {
		$urls = self::collect_sitemap_urls( $limit );
		$dead = array();
		$checked = 0;
		$start = microtime( true );

		foreach ( $urls as $url ) {
			$status = self::head_status( $url );
			$checked++;
			if ( $status >= 400 ) {
				$dead[] = array( 'url' => $url, 'status_code' => $status );
			}
			if ( count( $dead ) >= 100 ) break;  // hard cap on dead URLs
			if ( microtime( true ) - $start > $time_budget ) break;  // time budget
		}
		return array(
			'dead'      => $dead,
			'checked'   => $checked,
			'truncated' => $checked < count( $urls ),
			'total'     => count( $urls ),
		);
	}

	/**
	 * Scan internal links inside published posts.
	 *
	 * @param int $post_limit    How many recent posts to walk
	 * @param int $time_budget   Soft time budget in seconds
	 * @return array {
	 *     broken: [{source_post_id, source_url, broken_url, status_code}],
	 *     posts_scanned: int,
	 *     links_checked: int,
	 *     truncated: bool
	 * }
	 */
	public static function scan_internal_links( int $post_limit = 30, int $time_budget = 50 ): array {
		$home = home_url( '/' );
		$home_host = wp_parse_url( $home, PHP_URL_HOST );

		$query = new WP_Query( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $post_limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		) );

		$broken = array();
		$cache_status = array();
		$posts_scanned = 0;
		$links_checked = 0;
		$truncated = false;
		$start = microtime( true );

		while ( $query->have_posts() ) {
			$query->the_post();
			$posts_scanned++;
			$post_id = get_the_ID();
			$source_url = get_permalink();
			$content = get_the_content();

			if ( empty( $content ) ) continue;

			$dom = new DOMDocument();
			libxml_use_internal_errors( true );
			$dom->loadHTML(
				'<?xml encoding="UTF-8"><div>' . apply_filters( 'the_content', $content ) . '</div>',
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

				if ( ! isset( $cache_status[ $absolute ] ) ) {
					$cache_status[ $absolute ] = self::head_status( $absolute );
					$links_checked++;
				}
				$status = $cache_status[ $absolute ];

				if ( $status >= 400 ) {
					$broken[] = array(
						'source_post_id' => $post_id,
						'source_url'     => $source_url,
						'broken_url'     => $absolute,
						'status_code'    => $status,
					);
					if ( count( $broken ) >= 100 ) {
						$truncated = true;
						break 2;
					}
				}
				if ( microtime( true ) - $start > $time_budget ) {
					$truncated = true;
					break 2;
				}
			}
		}
		wp_reset_postdata();
		return array(
			'broken'        => $broken,
			'posts_scanned' => $posts_scanned,
			'links_checked' => $links_checked,
			'truncated'     => $truncated,
		);
	}

	// ── Helpers ──

	/**
	 * Collect URLs from common sitemap locations.
	 */
	private static function collect_sitemap_urls( int $limit ): array {
		$candidates = array(
			home_url( '/sitemap.xml' ),
			home_url( '/sitemap_index.xml' ),
			home_url( '/wp-sitemap.xml' ),
		);
		$urls = array();
		foreach ( $candidates as $sitemap_url ) {
			$xml = self::fetch_xml( $sitemap_url );
			if ( ! $xml ) continue;
			// If it's an index, recurse one level
			if ( isset( $xml->sitemap ) ) {
				foreach ( $xml->sitemap as $entry ) {
					$child = self::fetch_xml( (string) $entry->loc );
					if ( $child && isset( $child->url ) ) {
						foreach ( $child->url as $u ) {
							$urls[] = (string) $u->loc;
							if ( count( $urls ) >= $limit ) break 3;
						}
					}
				}
			}
			if ( isset( $xml->url ) ) {
				foreach ( $xml->url as $u ) {
					$urls[] = (string) $u->loc;
					if ( count( $urls ) >= $limit ) break 2;
				}
			}
			if ( $urls ) break;  // first sitemap that yields anything wins
		}
		return array_unique( $urls );
	}

	private static function fetch_xml( string $url ) {
		$resp = wp_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3 ) );
		if ( is_wp_error( $resp ) || wp_remote_retrieve_response_code( $resp ) !== 200 ) {
			return null;
		}
		$body = wp_remote_retrieve_body( $resp );
		if ( ! $body ) return null;
		libxml_use_internal_errors( true );
		$xml = simplexml_load_string( $body );
		libxml_clear_errors();
		return $xml ?: null;
	}

	private static function head_status( string $url ): int {
		$resp = wp_remote_head(
			$url,
			array(
				'timeout'     => 4,
				'redirection' => 3,
				'user-agent'  => 'AutoRankMeSEO/1.0 (+plugin link scan)',
			)
		);
		if ( is_wp_error( $resp ) ) {
			// On HEAD failure (some servers reject HEAD), try GET as fallback
			$resp = wp_remote_get(
				$url,
				array(
					'timeout'     => 4,
					'redirection' => 3,
					'user-agent'  => 'AutoRankMeSEO/1.0 (+plugin link scan)',
				)
			);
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
		if ( isset( $parts['port'] ) ) $origin .= ':' . $parts['port'];
		if ( $href[0] === '/' ) return $origin . $href;
		// Relative — append to current path
		$path = $parts['path'] ?? '/';
		$path = preg_replace( '#/[^/]*$#', '/', $path );
		return $origin . $path . $href;
	}
}
