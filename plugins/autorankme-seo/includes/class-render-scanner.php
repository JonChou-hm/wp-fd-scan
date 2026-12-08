<?php
/**
 * Render-Time Scanner — fetches each published page via internal HTTP
 * and extracts exactly what Google sees: rendered title, meta, schema,
 * images, links, headings, word count.
 *
 * Phase 6A: Chunked background scanner (like Phase 4's 404 scanner).
 * Processes ~15 pages per tick via wp-cron. State persists in wp_options.
 *
 * Key difference from external crawlers: runs INSIDE WordPress, so it
 * bypasses Cloudflare, sees rendered page-builder output, and captures
 * the exact HTML that search engines index.
 *
 * After scanning, pushes per-page audit data to the SaaS backend for
 * comparison against expected state (did our fixes stick?).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Render_Scanner {

	const STATE_KEY     = 'autorankme_render_scan_state';
	const RESULTS_KEY   = 'autorankme_render_scan_results';
	const LOCK_KEY      = 'autorankme_render_scan_lock';
	const PAGES_PER_TICK = 3;   // Conservative: 3 pages per tick for shared hosting safety
	const TICK_BUDGET    = 15;  // seconds max per tick (down from 20)
	const PAGE_DELAY     = 750000; // 750ms between page fetches (up from 500ms)
	const LOCK_TTL       = 30; // Lock expires after 30s (stale lock protection)

	/**
	 * Start a new render scan.
	 */
	public static function start(): array {
		$posts = get_posts( array(
			'post_type'      => array( 'post', 'page' ),
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		$state = array(
			'phase'      => 'scanning',
			'post_ids'   => $posts,
			'cursor'     => 0,
			'total'      => count( $posts ),
			'scanned'    => 0,
			'issues'     => 0,
			'started_at' => time(),
			'updated_at' => time(),
		);

		update_option( self::STATE_KEY, $state, false );
		delete_option( self::RESULTS_KEY );
		delete_option( self::LOCK_KEY );

		// Run first tick immediately
		self::tick();

		return self::status();
	}

	/**
	 * Acquire a tick lock to prevent overlapping ticks.
	 * Returns true if lock acquired, false if another tick is running.
	 */
	private static function acquire_lock(): bool {
		$lock = get_option( self::LOCK_KEY, 0 );
		$now = time();

		// If lock exists and hasn't expired, another tick is running
		if ( $lock && ( $now - $lock ) < self::LOCK_TTL ) {
			return false;
		}

		// Acquire lock
		update_option( self::LOCK_KEY, $now, false );
		return true;
	}

	/**
	 * Release the tick lock.
	 */
	private static function release_lock(): void {
		delete_option( self::LOCK_KEY );
	}

	/**
	 * Process one chunk of pages.
	 */
	public static function tick(): void {
		$state = get_option( self::STATE_KEY );
		if ( ! $state || $state['phase'] !== 'scanning' ) return;

		// Prevent overlapping ticks
		if ( ! self::acquire_lock() ) return;

		try {
			$start_time = time();
			$results = get_option( self::RESULTS_KEY, array() );
			$post_ids = $state['post_ids'];
			$cursor = $state['cursor'];
			$processed = 0;

			while ( $cursor < count( $post_ids ) && $processed < self::PAGES_PER_TICK ) {
				if ( ( time() - $start_time ) > self::TICK_BUDGET ) break;

				$post_id = $post_ids[ $cursor ];
				$audit = self::audit_page( $post_id );

				if ( $audit ) {
					$results[] = $audit;
					if ( ! empty( $audit['issues'] ) ) {
						$state['issues'] += count( $audit['issues'] );
					}
				}

				$cursor++;
				$processed++;
				$state['scanned']++;

				// Delay between page fetches to prevent PHP-FPM worker exhaustion
				if ( $processed < self::PAGES_PER_TICK ) {
					usleep( self::PAGE_DELAY );
				}
			}

			$state['cursor'] = $cursor;
			$state['updated_at'] = time();

			if ( $cursor >= count( $post_ids ) ) {
				$state['phase'] = 'done';
				// Flush results to backend
				self::flush_to_backend( $results );
			}

			update_option( self::STATE_KEY, $state, false );
			update_option( self::RESULTS_KEY, $results, false );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Get current scan status.
	 */
	public static function status(): array {
		$state = get_option( self::STATE_KEY, array(
			'phase' => 'idle', 'total' => 0, 'scanned' => 0, 'issues' => 0,
		) );

		$progress = $state['total'] > 0
			? round( $state['scanned'] / $state['total'], 2 )
			: 0;

		return array(
			'phase'      => $state['phase'] ?? 'idle',
			'progress'   => $progress,
			'total'      => $state['total'] ?? 0,
			'scanned'    => $state['scanned'] ?? 0,
			'issues'     => $state['issues'] ?? 0,
			'started_at' => $state['started_at'] ?? null,
			'updated_at' => $state['updated_at'] ?? null,
		);
	}

	/**
	 * Get scan results.
	 */
	public static function results(): array {
		return get_option( self::RESULTS_KEY, array() );
	}

	/**
	 * Cancel the scan.
	 */
	public static function cancel(): array {
		delete_option( self::STATE_KEY );
		delete_option( self::RESULTS_KEY );
		delete_option( self::LOCK_KEY );
		return array( 'phase' => 'idle' );
	}

	/**
	 * Audit a single page by fetching its rendered HTML.
	 *
	 * @param int $post_id
	 * @return array|null Audit data or null on failure
	 */
	private static function audit_page( int $post_id ): ?array {
		$url = get_permalink( $post_id );
		if ( ! $url ) return null;

		$response = wp_remote_get( $url, array(
			'timeout'    => 15,
			'user-agent' => 'AutoRankMe-RenderScanner/1.0 (internal)',
			'sslverify'  => false, // Internal request, skip SSL
		) );

		if ( is_wp_error( $response ) ) {
			return array(
				'post_id' => $post_id,
				'url'     => $url,
				'error'   => $response->get_error_message(),
				'issues'  => array( array( 'type' => 'fetch_failed', 'severity' => 'critical' ) ),
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		if ( $status_code !== 200 ) {
			return array(
				'post_id'     => $post_id,
				'url'         => $url,
				'status_code' => $status_code,
				'issues'      => array( array( 'type' => 'non_200', 'severity' => 'critical', 'detail' => "HTTP $status_code" ) ),
			);
		}

		$html = wp_remote_retrieve_body( $response );
		if ( empty( $html ) ) return null;

		return self::extract_audit( $post_id, $url, $html );
	}

	/**
	 * Extract all SEO-relevant data from rendered HTML.
	 */
	private static function extract_audit( int $post_id, string $url, string $html ): array {
		$issues = array();

		// Title
		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
			$title = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
		}
		if ( empty( $title ) ) {
			$issues[] = array( 'type' => 'missing_title', 'severity' => 'critical' );
		} elseif ( mb_strlen( $title ) > 60 ) {
			$issues[] = array( 'type' => 'title_too_long', 'severity' => 'warning', 'detail' => mb_strlen( $title ) . ' chars' );
		}

		// Meta description
		$meta_desc = '';
		if ( preg_match( '/<meta\s+name=["\']description["\']\s+content=["\']([^"\']*)["\'][^>]*>/i', $html, $m ) ) {
			$meta_desc = trim( $m[1] );
		}
		if ( empty( $meta_desc ) ) {
			$issues[] = array( 'type' => 'missing_meta_desc', 'severity' => 'warning' );
		} elseif ( mb_strlen( $meta_desc ) > 160 ) {
			$issues[] = array( 'type' => 'meta_desc_too_long', 'severity' => 'info', 'detail' => mb_strlen( $meta_desc ) . ' chars' );
		}

		// Canonical
		$canonical = '';
		if ( preg_match( '/<link\s+rel=["\']canonical["\']\s+href=["\']([^"\']+)["\'][^>]*>/i', $html, $m ) ) {
			$canonical = trim( $m[1] );
		}
		if ( empty( $canonical ) ) {
			$issues[] = array( 'type' => 'missing_canonical', 'severity' => 'warning' );
		}

		// Headings
		$h1_count = preg_match_all( '/<h1\b[^>]*>/i', $html );
		$h2s = array();
		if ( preg_match_all( '/<h2[^>]*>(.*?)<\/h2>/is', $html, $h2_matches ) ) {
			$h2s = array_map( function( $h ) { return trim( wp_strip_all_tags( $h ) ); }, $h2_matches[1] );
		}
		if ( $h1_count === 0 ) {
			$issues[] = array( 'type' => 'missing_h1', 'severity' => 'warning' );
		} elseif ( $h1_count > 1 ) {
			$issues[] = array( 'type' => 'multiple_h1', 'severity' => 'warning', 'detail' => "$h1_count H1 tags" );
		}

		// Schema JSON-LD
		$schemas = array();
		if ( preg_match_all( '/<script\s+type=["\']application\/ld\+json["\']\s*>(.*?)<\/script>/is', $html, $schema_matches ) ) {
			foreach ( $schema_matches[1] as $blob ) {
				$decoded = json_decode( trim( $blob ), true );
				if ( is_array( $decoded ) ) {
					if ( isset( $decoded['@graph'] ) ) {
						foreach ( $decoded['@graph'] as $item ) {
							$schemas[] = $item['@type'] ?? 'Unknown';
						}
					} elseif ( isset( $decoded['@type'] ) ) {
						$schemas[] = $decoded['@type'];
					}
				}
			}
		}
		$has_autorankme_schema = strpos( $html, '<!-- AutoRankMe Schema -->' ) !== false;
		if ( empty( $schemas ) ) {
			$issues[] = array( 'type' => 'missing_schema', 'severity' => 'warning' );
		}

		// Images without alt text — only count images that are in post_content
		// (skip theme/widget/sidebar-injected images we can't fix)
		$images_total = 0;
		$images_no_alt = 0;
		$missing_alt_urls = array();
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$raw_content = get_post( $post_id )->post_content ?? '';

		if ( preg_match_all( '/<img\s[^>]+>/i', $html, $img_matches ) ) {
			foreach ( $img_matches[0] as $img_tag ) {
				// Skip tiny/tracking images
				if ( preg_match( '/width=["\']1["\']|height=["\']1["\']/i', $img_tag ) ) continue;

				// Extract src
				if ( ! preg_match( '/src=["\']([^"\']+)["\']/i', $img_tag, $src_match ) ) continue;
				$img_src = $src_match[1];

				// Skip external images (different domain)
				$img_host = wp_parse_url( $img_src, PHP_URL_HOST );
				if ( $img_host && $img_host !== $site_host && strpos( $img_host, $site_host ) === false ) {
					continue;
				}

				// Skip images NOT in post_content (theme/widget injected — can't fix)
				$filename = basename( wp_parse_url( $img_src, PHP_URL_PATH ) ?? '' );
				$filename_no_ext = pathinfo( $filename, PATHINFO_FILENAME );
				if ( $filename_no_ext && stripos( $raw_content, $filename_no_ext ) === false ) {
					continue;
				}

				$images_total++;

				// Check for missing or empty alt
				if ( ! preg_match( '/\balt\s*=\s*["\'][^"\']+["\']/i', $img_tag ) ) {
					$images_no_alt++;
					$missing_alt_urls[] = $img_src;
				}
			}
		}
		if ( $images_no_alt > 0 ) {
			$issues[] = array( 'type' => 'images_missing_alt', 'severity' => 'warning', 'detail' => "$images_no_alt of $images_total" );
		}

		// Internal links count
		$site_url = home_url();
		$internal_links = 0;
		if ( preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>/i', $html, $link_matches ) ) {
			foreach ( $link_matches[1] as $href ) {
				if ( strpos( $href, $site_url ) === 0 ) {
					$internal_links++;
				}
			}
		}

		// Word count (stripped body content)
		$body = '';
		if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $html, $body_match ) ) {
			$body = $body_match[1];
		}
		$text = wp_strip_all_tags( $body );
		$word_count = str_word_count( $text );

		// OG tags
		$has_og_image = (bool) preg_match( '/<meta\s+property=["\']og:image["\']\s+content=["\'][^"\']+["\']/i', $html );
		$has_og_title = (bool) preg_match( '/<meta\s+property=["\']og:title["\']\s+content=["\'][^"\']+["\']/i', $html );
		if ( ! $has_og_image ) {
			$issues[] = array( 'type' => 'missing_og_image', 'severity' => 'info' );
		}

		// Loading performance hints
		$has_lazy_loading = (bool) preg_match( '/loading=["\']lazy["\']/i', $html );
		$has_fetchpriority = (bool) preg_match( '/fetchpriority=["\']high["\']/i', $html );

		return array(
			'post_id'              => $post_id,
			'url'                  => $url,
			'title'                => $title,
			'title_length'         => mb_strlen( $title ),
			'meta_description'     => mb_substr( $meta_desc, 0, 200 ),
			'meta_desc_length'     => mb_strlen( $meta_desc ),
			'canonical'            => $canonical,
			'h1_count'             => $h1_count,
			'h2s'                  => array_slice( $h2s, 0, 10 ),
			'schema_types'         => $schemas,
			'has_autorankme_schema' => $has_autorankme_schema,
			'images_total'         => $images_total,
			'images_no_alt'        => $images_no_alt,
			'missing_alt_urls'     => array_slice( $missing_alt_urls, 0, 20 ),
			'internal_links'       => $internal_links,
			'word_count'           => $word_count,
			'has_og_image'         => $has_og_image,
			'has_og_title'         => $has_og_title,
			'has_lazy_loading'     => $has_lazy_loading,
			'has_fetchpriority'    => $has_fetchpriority,
			'issues'               => $issues,
			'scanned_at'           => gmdate( 'c' ),
		);
	}

	/**
	 * Push scan results to the SaaS backend.
	 */
	private static function flush_to_backend( array $results ): void {
		if ( empty( $results ) ) return;

		$client = new Autorankme_API_Client();
		$site_id = Autorankme_Plugin::get_site_id();
		if ( ! $site_id ) return;

		$client->post( "/api/sites/{$site_id}/render-audit", array(
			'pages'      => $results,
			'total'      => count( $results ),
			'scanned_at' => gmdate( 'c' ),
			'plugin_version' => AUTORANKME_VERSION,
		) );
	}
}
