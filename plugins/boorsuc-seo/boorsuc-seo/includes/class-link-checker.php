<?php
/**
 * HTTP checks for links found in post content.
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

class Link_Checker {

	private const CACHE_GROUP = 'boorsuc_seo_links';

	private const CACHE_TTL = DAY_IN_SECONDS;

	/** Seconds to wait for each remote URL (dead hosts often hit the full timeout). */
	private const HTTP_TIMEOUT = 5;

	/**
	 * Request-lifetime results so the same URL is not re-fetched (or re-read from
	 * transients) while auditing many posts in one batch.
	 *
	 * @var array<string, array{ok: bool, status: int, message: string}>
	 */
	private static array $memory_cache = array();

	/** @var string|null Lowercased home host for same-site skips. */
	private static ?string $home_host = null;

	/**
	 * Extract http(s) URLs from HTML content.
	 *
	 * @param string $content Post content.
	 * @return string[]
	 */
	public static function extract_urls( string $content ): array {
		if ( '' === trim( $content ) ) {
			return array();
		}

		$urls = array();

		if ( preg_match_all( '/\bhttps?:\/\/[^\s"\'<>]+/i', $content, $matches ) ) {
			foreach ( $matches[0] as $url ) {
				$url = esc_url_raw( rtrim( $url, '.,);]>' ) );
				if ( '' !== $url ) {
					$urls[] = $url;
				}
			}
		}

		if ( preg_match_all( '/href=["\']([^"\']+)["\']/i', $content, $href_matches ) ) {
			foreach ( $href_matches[1] as $href ) {
				$href = trim( $href );
				if ( str_starts_with( $href, '#' ) || str_starts_with( $href, 'mailto:' ) || str_starts_with( $href, 'tel:' ) ) {
					continue;
				}
				if ( str_starts_with( $href, '/' ) ) {
					$href = home_url( $href );
				}
				if ( preg_match( '#^https?://#i', $href ) ) {
					$url = esc_url_raw( $href );
					if ( '' !== $url ) {
						$urls[] = $url;
					}
				}
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * @param string $url URL to check.
	 * @return array{ok: bool, status: int, message: string, inconclusive?: bool}
	 */
	public static function check_url( string $url ): array {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'message' => __( 'Empty URL', 'boorsuc-seo' ),
			);
		}

		// v3: soft WAF/temporary statuses after GET are inconclusive (not broken).
		$cache_key = 'link_v3_' . md5( $url );

		if ( isset( self::$memory_cache[ $cache_key ] ) ) {
			return self::$memory_cache[ $cache_key ];
		}

		$cached = get_transient( self::CACHE_GROUP . '_' . $cache_key );
		if ( is_array( $cached ) && isset( $cached['ok'], $cached['status'], $cached['message'] ) ) {
			self::$memory_cache[ $cache_key ] = array(
				'ok'            => (bool) $cached['ok'],
				'status'        => (int) $cached['status'],
				'message'       => (string) $cached['message'],
				'inconclusive'  => ! empty( $cached['inconclusive'] ),
			);
			return self::$memory_cache[ $cache_key ];
		}

		$result = self::probe_url( $url );

		// http:// often hits stricter filters; https:// may work (HSTS sites like gov.ro).
		if ( ( ! $result['ok'] || ! empty( $result['inconclusive'] ) ) && self::is_http_url( $url ) ) {
			$https = self::upgrade_to_https( $url );
			if ( '' !== $https && $https !== $url ) {
				$https_result = self::probe_url( $https );
				if ( $https_result['ok'] && empty( $https_result['inconclusive'] ) ) {
					$result = $https_result;
				}
			}
		}

		self::$memory_cache[ $cache_key ] = $result;
		set_transient( self::CACHE_GROUP . '_' . $cache_key, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * @return array{ok: bool, status: int, message: string, inconclusive?: bool}
	 */
	private static function probe_url( string $url ): array {
		$timeout  = self::http_timeout();
		$args     = self::request_args( $timeout );
		$response = wp_remote_head( $url, $args );

		$code         = 0;
		$ok           = false;
		$inconclusive = false;

		if ( is_wp_error( $response ) ) {
			$get = self::request_get( $url, $timeout );
			if ( null === $get ) {
				return array(
					'ok'           => false,
					'status'       => 0,
					'message'      => $response->get_error_message(),
					'inconclusive' => true, // network/TLS errors are often environment-specific
				);
			}
			$code = $get['code'];
			$ok   = $get['ok'];
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$ok   = self::is_success_status( $code );

			if ( ! $ok && self::should_retry_with_get( $code ) ) {
				$get = self::request_get( $url, $timeout );
				if ( null !== $get ) {
					$code = $get['code'];
					$ok   = $get['ok'];
				}
			}
		}

		if ( ! $ok && self::is_soft_block_status( $code ) ) {
			// WAF / bot filters often return these to server-side checkers while browsers work.
			$ok           = true;
			$inconclusive = true;
		}

		return array(
			'ok'           => $ok,
			'status'       => $code,
			'message'      => ( $ok && ! $inconclusive )
				? __( 'OK', 'boorsuc-seo' )
				: ( $inconclusive
					? sprintf(
						/* translators: %d: HTTP status code */
						__( 'HTTP %d (temporary/WAF — not marked broken)', 'boorsuc-seo' ),
						$code
					)
					: sprintf(
						/* translators: %d: HTTP status code */
						__( 'HTTP %d', 'boorsuc-seo' ),
						$code
					) ),
			'inconclusive' => $inconclusive,
		);
	}

	/**
	 * @return array{code: int, ok: bool}|null Null when the GET request itself failed.
	 */
	private static function request_get( string $url, int $timeout ): ?array {
		$args                        = self::request_args( $timeout );
		$args['redirection']         = 5;
		$args['limit_response_size'] = 4096;

		$response = wp_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return array(
			'code' => $code,
			'ok'   => self::is_success_status( $code ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function request_args( int $timeout ): array {
		return array(
			'timeout'     => $timeout,
			'redirection' => 3,
			'sslverify'   => true,
			'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
			'headers'     => array(
				'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				'Accept-Language' => 'ro-RO,ro;q=0.9,en-US;q=0.8,en;q=0.7',
			),
		);
	}

	private static function is_success_status( int $code ): bool {
		return $code >= 200 && $code < 400;
	}

	/**
	 * Statuses where HEAD is often wrong and GET should decide.
	 */
	private static function should_retry_with_get( int $code ): bool {
		return in_array( $code, array( 403, 405, 429, 500, 501, 502, 503, 520, 521, 522, 523, 524 ), true );
	}

	/**
	 * After a real GET, these usually mean bot/WAF/rate-limit — not a dead page.
	 */
	private static function is_soft_block_status( int $code ): bool {
		return in_array( $code, array( 403, 429, 503 ), true );
	}

	private static function is_http_url( string $url ): bool {
		return 0 === stripos( $url, 'http://' );
	}

	private static function upgrade_to_https( string $url ): string {
		if ( ! self::is_http_url( $url ) ) {
			return '';
		}

		return esc_url_raw( 'https://' . substr( $url, 7 ) );
	}

	/**
	 * @param string $content   Post content.
	 * @param int    $max_links Max external URLs to verify per post.
	 * @return array<int, array<string, mixed>>
	 */
	public static function find_broken_links( string $content, int $max_links ): array {
		$broken    = array();
		$max_links = max( 1, $max_links );
		$external  = array();

		foreach ( self::extract_urls( $content ) as $url ) {
			if ( self::is_same_site_url( $url ) ) {
				continue;
			}
			$external[] = $url;
			if ( count( $external ) >= $max_links ) {
				break;
			}
		}

		foreach ( $external as $url ) {
			$check = self::check_url( $url );
			if ( ! empty( $check['ok'] ) || ! empty( $check['inconclusive'] ) ) {
				continue;
			}
			$broken[] = array(
				'url'     => $url,
				'status'  => $check['status'],
				'message' => $check['message'],
			);
		}

		return $broken;
	}

	/**
	 * Broken images under wp-content/uploads (same site), including missing attachments.
	 *
	 * @param string $content Post content.
	 * @return array<int, array<string, mixed>>
	 */
	public static function find_broken_upload_images( string $content ): array {
		if ( '' === trim( $content ) ) {
			return array();
		}

		$broken = array();
		$seen   = array();

		if ( ! preg_match_all( '/<img\b[^>]*>/i', $content, $img_tags ) ) {
			return array();
		}

		foreach ( $img_tags[0] as $tag ) {
			if ( ! preg_match( '/\bsrc=["\']([^"\']+)["\']/i', $tag, $src_match ) ) {
				continue;
			}

			$src = esc_url_raw( trim( (string) $src_match[1] ) );
			if ( '' === $src || ! self::is_local_uploads_url( $src ) ) {
				continue;
			}

			if ( isset( $seen[ $src ] ) ) {
				continue;
			}

			$id      = 0;
			$message = '';
			$status  = 0;

			if ( preg_match( '/wp-image-(\d+)/i', $tag, $id_match ) ) {
				$id = (int) $id_match[1];
			}

			if ( $id > 0 && ! get_post( $id ) ) {
				$message = __( 'Attachment missing from Media Library', 'boorsuc-seo' );
			} else {
				$check   = self::check_url( $src );
				$status  = (int) ( $check['status'] ?? 0 );
				$message = (string) ( $check['message'] ?? '' );
				if ( ! empty( $check['ok'] ) ) {
					continue;
				}
			}

			$seen[ $src ] = true;
			$broken[]     = array(
				'url'     => $src,
				'status'  => $status,
				'message' => $message,
				'kind'    => 'upload_image',
			);
		}

		return $broken;
	}

	/**
	 * Clear request-lifetime cache (optional; useful in long-lived workers/tests).
	 */
	public static function clear_memory_cache(): void {
		self::$memory_cache = array();
		self::$home_host    = null;
	}

	/**
	 * @return int Seconds.
	 */
	private static function http_timeout(): int {
		/**
		 * Filter remote link-check timeout in seconds.
		 *
		 * @param int $timeout Seconds (clamped 2–15).
		 */
		$timeout = (int) apply_filters( 'boorsuc_seo_link_check_timeout', self::HTTP_TIMEOUT );

		return max( 2, min( 15, $timeout ) );
	}

	private static function home_host(): string {
		if ( null !== self::$home_host ) {
			return self::$home_host;
		}

		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		self::$home_host = is_string( $host ) ? strtolower( $host ) : '';

		return self::$home_host;
	}

	private static function is_same_site_url( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = self::home_host();

		return (bool) ( $host && $home && strtolower( (string) $host ) === $home );
	}

	private static function is_local_uploads_url( string $url ): bool {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return false;
		}

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( false === stripos( $path, '/wp-content/uploads/' ) ) {
			return false;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = self::home_host();
		if ( $host && $home && strtolower( (string) $host ) !== $home ) {
			return false;
		}

		return true;
	}
}
