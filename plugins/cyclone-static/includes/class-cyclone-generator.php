<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fetches WordPress pages via HTTP and writes static HTML files to disk.
 */
class Cyclone_Generator {

	/**
	 * Generate the static file for a URL.
	 * Returns an array: { success, url, bytes, error, http_code }
	 */
	public static function generate( string $url ): array {
		$result = [
			'success'   => false,
			'url'       => $url,
			'bytes'     => 0,
			'error'     => '',
			'http_code' => 0,
		];

		if ( strpos( $url, home_url() ) !== 0 ) {
			$result['error'] = __( 'URL is not under home_url()', 'cyclone-static' );
			Cyclone_Stats::log( $url, false, $result['error'] );
			return $result;
		}

		$fetch           = self::fetch_html( $url );
		$result['http_code'] = $fetch['http_code'];

		if ( ! $fetch['success'] ) {
			$result['error'] = $fetch['error'];
			Cyclone_Stats::log( $url, false, $result['error'] );
			return $result;
		}

		$path = self::get_file_path( $url );
		if ( empty( $path ) ) {
			$result['error'] = __( 'Could not compute a safe file path for this URL', 'cyclone-static' );
			Cyclone_Stats::log( $url, false, $result['error'] );
			return $result;
		}

		$bytes = self::write_file( $path, $fetch['html'] );
		if ( $bytes === false ) {
			/* translators: %s: directory path that is not writable */
			$result['error'] = sprintf( __( 'Could not write file. Check that %s is writable.', 'cyclone-static' ), dirname( $path ) );
			Cyclone_Stats::log( $url, false, $result['error'] );
			return $result;
		}

		$result['success'] = true;
		$result['bytes']   = $bytes;
		/* translators: %d: number of bytes written */
		Cyclone_Stats::log( $url, true, sprintf( __( 'Cached (%d bytes)', 'cyclone-static' ), $bytes ) );
		return $result;
	}

	/**
	 * Fetch the rendered HTML for a URL.
	 * Tries the site URL first, then falls back to 127.0.0.1 with a Host header.
	 */
	public static function fetch_html( string $url ): array {
		$result = [ 'success' => false, 'html' => '', 'error' => '', 'http_code' => 0 ];

		$args = [
			'timeout'    => 30,
			'sslverify'  => false,
			'user-agent' => 'CycloneStatic/1.0 (+' . home_url() . ')',
			'headers'    => [ 'X-Cyclone-Internal' => '1' ],
			'cookies'    => [],
		];

		$custom = (array) Cyclone_Options::get( 'custom_headers', [] );
		if ( ! empty( $custom ) ) {
			$args['headers'] = array_merge( $args['headers'], $custom );
		}

		$loopback_base = Cyclone_Options::get( 'loopback_url', '' );
		$fetch_url     = ! empty( $loopback_base )
			? str_replace( rtrim( home_url(), '/' ), rtrim( $loopback_base, '/' ), $url )
			: $url;

		// When fetching via a loopback address Apache can't determine the vhost from
		// the IP alone; supply Host so the request reaches the correct WordPress site.
		if ( ! empty( $loopback_base ) ) {
			$args['headers']['Host'] = wp_parse_url( home_url(), PHP_URL_HOST ) ?? '';
		}

		$response = wp_remote_get( $fetch_url, $args );

		// On connection error try loopback IP
		if ( is_wp_error( $response ) ) {
			$parsed = wp_parse_url( $url );
			$scheme = Cyclone_Options::get( 'force_http_loopback', false ) ? 'http' : ( $parsed['scheme'] ?? 'https' );
			$local  = $scheme . '://127.0.0.1' . ( $parsed['path'] ?? '/' );
			if ( ! empty( $parsed['query'] ) ) {
				$local .= '?' . $parsed['query'];
			}
			$args['headers']['Host'] = $parsed['host'];
			$response                = wp_remote_get( $local, $args );
		}

		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message from WordPress HTTP API */
			$result['error'] = sprintf( __( 'HTTP fetch failed: %s', 'cyclone-static' ), $response->get_error_message() );
			return $result;
		}

		$code            = wp_remote_retrieve_response_code( $response );
		$result['http_code'] = $code;

		if ( $code !== 200 ) {
			/* translators: %d: HTTP response code */
			$result['error'] = sprintf( __( 'HTTP %d response', 'cyclone-static' ), $code );
			return $result;
		}

		$html = wp_remote_retrieve_body( $response );

		if ( strlen( $html ) < 500 ) {
			/* translators: %d: response size in bytes */
			$result['error'] = sprintf( __( 'Response too small (%d bytes) — may be an error page', 'cyclone-static' ), strlen( $html ) );
			return $result;
		}

		$result['success'] = true;
		$result['html']    = $html;
		return $result;
	}

	/**
	 * Map a public URL to an absolute filesystem path for its cache file.
	 * Pure path computation — does NOT create directories or touch the filesystem.
	 * Directory creation happens only in write_file().
	 */
	public static function get_file_path( string $url ): string {
		$home_path = rtrim( wp_parse_url( home_url(), PHP_URL_PATH ) ?? '', '/' );
		$url_path  = rtrim( wp_parse_url( $url, PHP_URL_PATH ) ?? '', '/' );

		// Strip WP home path prefix (for subdirectory installs)
		if ( $home_path !== '' && str_starts_with( $url_path, $home_path ) ) {
			$relative = substr( $url_path, strlen( $home_path ) );
		} else {
			$relative = $url_path;
		}

		$relative = ltrim( $relative, '/' );

		// Guard against path traversal
		if ( str_contains( $relative, '..' ) ) {
			return '';
		}

		$cache_dir = Cyclone_Options::get_cache_dir();
		$path      = $cache_dir . ( $relative !== '' ? '/' . $relative : '' ) . '/index.html';

		// Security: verify path stays inside cache dir (only when the dir exists)
		$real_cache = realpath( $cache_dir );
		if ( $real_cache ) {
			$resolved = $real_cache . '/' . ( $relative !== '' ? $relative . '/' : '' ) . 'index.html';
			if ( ! str_starts_with( $resolved, $real_cache ) ) {
				return '';
			}
		}

		return $path;
	}

	/**
	 * Write HTML to disk. Creates parent directories as needed.
	 * Also writes a pre-compressed .gz sibling so Apache can serve it directly
	 * with zero server-side CPU cost — decompression happens in the browser.
	 * Returns bytes written (uncompressed) or false on failure.
	 */
	public static function write_file( string $path, string $html ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$html .= "\n<!-- Generated by Cyclone Static on " . gmdate( 'Y-m-d H:i:s' ) . " UTC -->\n";

		$bytes = file_put_contents( $path, $html, LOCK_EX );
		if ( $bytes === false ) {
			return false;
		}

		// Pre-compress: gzip (universally supported)
		$gz = gzencode( $html, 6 );
		if ( $gz !== false ) {
			file_put_contents( $path . '.gz', $gz, LOCK_EX );
		}

		// Pre-compress: Brotli (better ratio; requires php-brotli extension)
		if ( function_exists( 'brotli_compress' ) ) {
			$br = brotli_compress( $html, 6, BROTLI_TEXT );
			if ( $br !== false ) {
				file_put_contents( $path . '.br', $br, LOCK_EX );
			}
		}

		return $bytes;
	}

	/**
	 * Delete the static file for a URL and clean up empty parent directories.
	 */
	public static function delete_file( string $url ): bool {
		$path = self::get_file_path( $url );
		if ( empty( $path ) || ! file_exists( $path ) ) {
			return false;
		}

		wp_delete_file( $path );
		if ( file_exists( $path . '.gz' ) ) {
			wp_delete_file( $path . '.gz' );
		}
		if ( file_exists( $path . '.br' ) ) {
			wp_delete_file( $path . '.br' );
		}
		Cyclone_Stats::bust_stats_cache();

		$dir       = dirname( $path );
		$cache_dir = Cyclone_Options::get_cache_dir();
		if ( $dir !== $cache_dir && is_dir( $dir ) ) {
			$remaining = array_diff( (array) scandir( $dir ), [ '.', '..' ] );
			if ( empty( $remaining ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing our own cache subdirectory; WP_Filesystem unavailable in cron context
				rmdir( $dir );
			}
		}

		return true;
	}

	/**
	 * Queue all discoverable URLs for generation.
	 * Uses chunked DB queries to stay memory-efficient on large sites (4000+ posts).
	 * Returns the total number of URLs enqueued.
	 */
	public static function generate_all(): int {
		$count = 0;

		// Home page — highest priority
		Cyclone_Queue::enqueue( home_url( '/' ), null, 1 );
		$count++;

		// Posts and pages in chunks to avoid loading 4000+ objects at once
		$chunk  = 100;
		$offset = 0;

		do {
			$posts = get_posts( [
				'post_type'              => [ 'post', 'page' ],
				'post_status'            => 'publish',
				'numberposts'            => $chunk,
				'offset'                 => $offset,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			] );

			foreach ( $posts as $post ) {
				$url = get_permalink( $post ); // post object → no extra DB query
				if ( $url ) {
					Cyclone_Queue::enqueue( $url, $post->ID, 5 );
					$count++;
				}
			}

			$offset += $chunk;
		} while ( count( $posts ) === $chunk );

		// Category archives (if enabled)
		if ( Cyclone_Options::get( 'include_categories', false ) ) {
			foreach ( get_categories( [ 'hide_empty' => true, 'number' => 0 ] ) as $cat ) {
				$link = get_category_link( $cat->term_id );
				if ( $link && ! is_wp_error( $link ) ) {
					Cyclone_Queue::enqueue( $link, null, 7 );
					$count++;
				}
			}
		}

		// Tag archives (if enabled)
		if ( Cyclone_Options::get( 'include_tags', false ) ) {
			foreach ( get_tags( [ 'hide_empty' => true, 'number' => 0 ] ) as $tag ) {
				$link = get_tag_link( $tag->term_id );
				if ( $link && ! is_wp_error( $link ) ) {
					Cyclone_Queue::enqueue( $link, null, 8 );
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * Discover ALL URLs from the Yoast SEO or WordPress native sitemap.
	 * This catches pagination pages, author archives, and anything else
	 * that get_posts() wouldn't find. Enqueues discovered URLs and returns count.
	 *
	 * Fetches sub-sitemaps one at a time; caller should be prepared for this
	 * to take a while on large sites (use via admin AJAX with adequate timeout).
	 */
	public static function discover_from_sitemap(): array {
		$result = [ 'enqueued' => 0, 'sitemaps_read' => 0, 'errors' => [] ];

		$index_urls = [
			home_url( '/sitemap_index.xml' ),  // Yoast SEO
			home_url( '/wp-sitemap.xml' ),     // WordPress native
		];

		$sub_sitemaps = [];
		$found_index  = false;

		foreach ( $index_urls as $index_url ) {
			$xml = self::fetch_xml( $index_url );
			if ( ! $xml ) {
				continue;
			}
			$found_index = true;

			// Sitemap index format: <sitemapindex><sitemap><loc>...</loc></sitemap>...
			foreach ( $xml->sitemap as $sitemap ) {
				$sub_sitemaps[] = (string) $sitemap->loc;
			}
			// Some sitemaps are flat (all URLs in one file)
			foreach ( $xml->url as $url_entry ) {
				$loc = (string) $url_entry->loc;
				if ( $loc && strpos( $loc, home_url() ) === 0 ) {
					Cyclone_Queue::enqueue( $loc, null, 6 );
					$result['enqueued']++;
				}
			}

			if ( ! empty( $sub_sitemaps ) || $result['enqueued'] > 0 ) {
				break; // Found a working sitemap index
			}
		}

		if ( ! $found_index ) {
			$result['errors'][] = __( 'No sitemap index found at /sitemap_index.xml or /wp-sitemap.xml.', 'cyclone-static' );
			return $result;
		}

		// Fetch each sub-sitemap and enqueue URLs
		foreach ( $sub_sitemaps as $sub_url ) {
			$xml = self::fetch_xml( $sub_url );
			if ( ! $xml ) {
				/* translators: %s: URL of the sub-sitemap that failed to load */
			$result['errors'][] = sprintf( __( 'Could not fetch sub-sitemap: %s', 'cyclone-static' ), $sub_url );
				continue;
			}

			$result['sitemaps_read']++;

			foreach ( $xml->url as $url_entry ) {
				$loc = (string) $url_entry->loc;
				if ( $loc && strpos( $loc, home_url() ) === 0 ) {
					Cyclone_Queue::enqueue( $loc, null, 6 );
					$result['enqueued']++;
				}
			}
		}

		return $result;
	}

	private static function fetch_xml( string $url ) {
		$response = wp_remote_get( $url, [ 'timeout' => 15 ] );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return null;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( empty( $body ) ) {
			return null;
		}
		libxml_use_internal_errors( true );
		$xml = simplexml_load_string( $body );
		libxml_clear_errors();
		return $xml ?: null;
	}

	/**
	 * Delete all static files in the cache directory.
	 */
	public static function delete_all(): void {
		$cache_dir = Cyclone_Options::get_cache_dir();
		if ( is_dir( $cache_dir ) ) {
			self::rrmdir( $cache_dir, false );
		}
		Cyclone_Stats::bust_stats_cache();
	}

	private static function rrmdir( string $dir, bool $remove_self = true ): void {
		foreach ( array_diff( (array) scandir( $dir ), [ '.', '..' ] ) as $item ) {
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				self::rrmdir( $path, true );
			} elseif ( $item !== '.htaccess' ) {
				wp_delete_file( $path );
			}
		}
		if ( $remove_self ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing our own cache subdirectory; WP_Filesystem unavailable in cron context
			@rmdir( $dir );
		}
	}
}
