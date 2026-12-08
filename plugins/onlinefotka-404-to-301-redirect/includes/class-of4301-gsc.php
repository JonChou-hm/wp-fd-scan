<?php
defined( 'ABSPATH' ) || exit;

/**
 * Google Search Console integration.
 * Uses OAuth2 Authorization Code flow.
 */
class OF4301_GSC {

	const TOKEN_OPTION = 'of4301_gsc_tokens';
	const AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL    = 'https://oauth2.googleapis.com/token';
	const SC_API_BASE  = 'https://searchconsole.googleapis.com/webmasters/v3';
	const SCOPE        = 'https://www.googleapis.com/auth/webmasters.readonly';

	// ── OAuth2 flow ────────────────────────────────────────────────────────────

	public static function get_auth_url(): string {
		return add_query_arg( [
			'client_id'     => get_option( 'of4301_gsc_client_id', '' ),
			'redirect_uri'  => self::callback_url(),
			'response_type' => 'code',
			'scope'         => self::SCOPE,
			'access_type'   => 'offline',
			'prompt'        => 'consent',
			'state'         => wp_create_nonce( 'of4301_gsc_state' ),
		], self::AUTH_URL );
	}

	public static function callback_url(): string {
		return admin_url( 'admin.php?page=of4301-gsc' );
	}

	public static function handle_callback(): void {
		if ( empty( $_GET['code'] ) || empty( $_GET['page'] ) || sanitize_key( $_GET['page'] ) !== 'of4301-gsc' ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'onlinefotka-404-to-301-redirect' ) );
		}
		if ( ! isset( $_GET['state'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['state'] ) ), 'of4301_gsc_state' ) ) {
			set_transient( 'of4301_gsc_error', __( 'Security check failed. Please try connecting again.', 'onlinefotka-404-to-301-redirect' ), 60 );
			return;
		}
		if ( isset( $_GET['error'] ) ) {
			set_transient( 'of4301_gsc_error', sanitize_text_field( $_GET['error'] ), 60 );
			return;
		}
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		self::exchange_code( $code );
	}

	private static function exchange_code( string $code ): void {
		$response = wp_remote_post( self::TOKEN_URL, [
			'body' => [
				'code'          => $code,
				'client_id'     => get_option( 'of4301_gsc_client_id', '' ),
				'client_secret' => get_option( 'of4301_gsc_client_secret', '' ),
				'redirect_uri'  => self::callback_url(),
				'grant_type'    => 'authorization_code',
			],
			'timeout' => 15,
		] );

		if ( is_wp_error( $response ) ) {
			set_transient( 'of4301_gsc_error', $response->get_error_message(), 60 );
			return;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			set_transient( 'of4301_gsc_error', $body['error_description'] ?? 'Unknown error', 60 );
			return;
		}
		update_option( self::TOKEN_OPTION, [
			'access_token'  => $body['access_token'],
			'refresh_token' => $body['refresh_token'] ?? '',
			'expires_at'    => time() + (int) ( $body['expires_in'] ?? 3600 ),
		] );
		set_transient( 'of4301_gsc_connected', 1, 60 );
	}

	public static function is_connected(): bool {
		$tokens = get_option( self::TOKEN_OPTION, [] );
		return ! empty( $tokens['access_token'] );
	}

	public static function disconnect(): void {
		delete_option( self::TOKEN_OPTION );
	}

	// ── Token management ───────────────────────────────────────────────────────

	private static function get_access_token(): string {
		$tokens = get_option( self::TOKEN_OPTION, [] );
		if ( empty( $tokens['access_token'] ) ) {
			return '';
		}
		if ( ! empty( $tokens['refresh_token'] ) && time() > ( $tokens['expires_at'] - 60 ) ) {
			$tokens = self::refresh_token( $tokens['refresh_token'] );
			if ( ! $tokens ) {
				return '';
			}
		}
		return $tokens['access_token'] ?? '';
	}

	private static function refresh_token( string $refresh_token ): ?array {
		$response = wp_remote_post( self::TOKEN_URL, [
			'body' => [
				'client_id'     => get_option( 'of4301_gsc_client_id', '' ),
				'client_secret' => get_option( 'of4301_gsc_client_secret', '' ),
				'refresh_token' => $refresh_token,
				'grant_type'    => 'refresh_token',
			],
			'timeout' => 15,
		] );
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			return null;
		}
		$tokens = [
			'access_token'  => $body['access_token'],
			'refresh_token' => $refresh_token,
			'expires_at'    => time() + (int) ( $body['expires_in'] ?? 3600 ),
		];
		update_option( self::TOKEN_OPTION, $tokens );
		return $tokens;
	}

	// ── Site list (for auto-detect) ────────────────────────────────────────────

	/**
	 * List all verified sites/properties for the connected Google account.
	 * Used to help user pick the correct Site URL.
	 */
	public static function list_sites(): array {
		$token = self::get_access_token();
		if ( ! $token ) {
			return [ '__error' => 'No access token — please reconnect.' ];
		}
		$response = wp_remote_get( self::SC_API_BASE . '/sites', [
			'headers' => [ 'Authorization' => 'Bearer ' . $token ],
			'timeout' => 15,
		] );
		if ( is_wp_error( $response ) ) {
			return [ '__error' => $response->get_error_message() ];
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code !== 200 ) {
			$msg = $body['error']['message'] ?? ( 'HTTP ' . $code );
			return [ '__error' => $msg ];
		}
		return $body['siteEntry'] ?? [];
	}

	// ── Fetch 404 URLs ─────────────────────────────────────────────────────────

	/**
	 * Main method: fetch 404 URLs from GSC.
	 * Strategy:
	 *  1. Validate site URL format.
	 *  2. Try Search Analytics API — get all pages with traffic, batch-check HTTP status.
	 *  3. Return URLs that currently return 404.
	 *
	 * Note: The old urlCrawlErrorsSamples API was deprecated by Google in 2022
	 * and no longer returns data. We use Search Analytics + HTTP HEAD checks instead.
	 *
	 * @param int $days  Look-back period in days (max 90 for most properties).
	 * @param int $limit Max URLs to return.
	 */
	public static function get_not_found_urls( int $days = 90, int $limit = 200 ): array {
		// Extend time limit for this operation.
		@set_time_limit( 120 );

		$token    = self::get_access_token();
		$site_url = trim( get_option( 'of4301_gsc_site_url', '' ), ' /' );

		if ( ! $token || ! $site_url ) {
			return [];
		}

		// Reject obviously wrong values (Google Console UI URLs, not site URLs).
		if (
			strpos( $site_url, 'search.google.com' ) !== false ||
			strpos( $site_url, 'console.cloud.google.com' ) !== false
		) {
			return [ '__error' => __( 'Invalid site URL. Please enter your website URL (e.g. https://karperis.sk/), not the Google Search Console link.', 'onlinefotka-404-to-301-redirect' ) ];
		}

		$base_url = rtrim( $site_url, '/' );

		// ── Source 1: Search Analytics — use full 16-month range + 5000 rows.
		// Pages that used to rank but are now 404 will still appear here.
		$site_url_slash = $base_url . '/';
		$host           = wp_parse_url( $site_url_slash, PHP_URL_HOST );
		$domain_prop    = $host ? 'sc-domain:' . $host : '';
		$analytics_days = 480; // 16 months — maximum GSC retains data

		$candidates = self::collect_analytics_urls( $token, $site_url_slash, $analytics_days );
		if ( empty( $candidates ) && $domain_prop ) {
			$candidates = self::collect_analytics_urls( $token, $domain_prop, $analytics_days );
		}

		// ── Source 2: sitemap URLs.
		$sitemap_urls = self::collect_sitemap_urls( $base_url, 1000 );
		foreach ( $sitemap_urls as $u ) {
			$candidates[ $u ] = $candidates[ $u ] ?? [ 'clicks' => 0, 'impressions' => 0 ];
		}

		if ( empty( $candidates ) ) {
			return [];
		}

		// ── HEAD-check all candidates in parallel (10 at a time via curl_multi).
		// X-OF4301-Skip bypasses our own redirect plugin so we get the real HTTP status.
		$urls_to_check = array_keys( $candidates );
		$url_chunks    = array_chunk( $urls_to_check, 10 );
		$found_urls    = [];
		$deadline      = microtime( true ) + 55.0; // 55-second wall clock limit

		foreach ( $url_chunks as $chunk ) {
			if ( count( $found_urls ) >= $limit || microtime( true ) >= $deadline ) {
				break;
			}
			$codes = self::head_check_parallel( $chunk );
			foreach ( $codes as $url => $code ) {
				if ( $code === 404 || $code === 410 ) {
					$found_urls[] = [
						'url'         => $url,
						'status'      => $code,
						'clicks'      => (int) ( $candidates[ $url ]['clicks'] ?? 0 ),
						'impressions' => (int) ( $candidates[ $url ]['impressions'] ?? 0 ),
					];
				}
			}
		}

		return $found_urls;
	}

	/**
	 * Check multiple URLs in parallel using curl_multi.
	 * Returns url => http_code map.
	 */
	private static function head_check_parallel( array $urls ): array {
		if ( ! function_exists( 'curl_multi_init' ) ) {
			// Fallback: sequential with wp_remote_head.
			$out = [];
			foreach ( $urls as $url ) {
				if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
					continue;
				}
				$r = wp_remote_head( $url, [
					'timeout'     => 3,
					'redirection' => 0,
					'sslverify'   => false,
					'headers'     => [ 'X-OF4301-Skip' => '1' ],
				] );
				if ( ! is_wp_error( $r ) ) {
					$out[ $url ] = (int) wp_remote_retrieve_response_code( $r );
				}
			}
			return $out;
		}

		$mh      = curl_multi_init();
		$handles = [];

		foreach ( $urls as $url ) {
			if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
				continue;
			}
			$ch = curl_init( $url );
			curl_setopt_array( $ch, [
				CURLOPT_NOBODY         => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 4,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_SSL_VERIFYHOST => false,
				CURLOPT_HTTPHEADER     => [ 'X-OF4301-Skip: 1' ],
				CURLOPT_USERAGENT      => 'WordPress GSC-check',
			] );
			curl_multi_add_handle( $mh, $ch );
			$handles[ $url ] = $ch;
		}

		$running = null;
		do {
			$status = curl_multi_exec( $mh, $running );
			if ( $running ) {
				curl_multi_select( $mh, 0.5 );
			}
		} while ( $running && $status === CURLM_OK );

		$out = [];
		foreach ( $handles as $url => $ch ) {
			$out[ $url ] = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			curl_multi_remove_handle( $mh, $ch );
			curl_close( $ch );
		}
		curl_multi_close( $mh );

		return $out;
	}

	/**
	 * Return url => ['clicks', 'impressions'] map from Search Analytics.
	 * Uses 16-month range and 5000-row limit to capture historically indexed pages.
	 */
	private static function collect_analytics_urls( string $token, string $site_url, int $days ): array {
		$endpoint = self::SC_API_BASE . '/sites/' . rawurlencode( $site_url ) . '/searchAnalytics/query';
		$response = wp_remote_post( $endpoint, [
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			],
			'body'    => wp_json_encode( [
				'startDate'  => gmdate( 'Y-m-d', strtotime( "-{$days} days" ) ),
				'endDate'    => gmdate( 'Y-m-d' ),
				'dimensions' => [ 'page' ],
				'rowLimit'   => 5000,
				'dataState'  => 'all',
			] ),
			'timeout' => 25,
		] );
		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return [];
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$map  = [];
		foreach ( $body['rows'] ?? [] as $row ) {
			$url = $row['keys'][0] ?? '';
			if ( $url ) {
				$map[ $url ] = [
					'clicks'      => (int) ( $row['clicks'] ?? 0 ),
					'impressions' => (int) ( $row['impressions'] ?? 0 ),
				];
			}
		}
		return $map;
	}

	/**
	 * Collect URLs from the site's XML sitemap (index + child sitemaps).
	 * Returns a flat array of absolute URLs.
	 */
	private static function collect_sitemap_urls( string $base_url, int $max = 800 ): array {
		$urls    = [];
		$indexes = [
			$base_url . '/sitemap.xml',
			$base_url . '/wp-sitemap.xml',
			$base_url . '/sitemap_index.xml',
		];

		$found_index = '';
		foreach ( $indexes as $idx ) {
			$r = wp_remote_get( $idx, [ 'timeout' => 8, 'sslverify' => false ] );
			if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) === 200 ) {
				$found_index = wp_remote_retrieve_body( $r );
				break;
			}
		}

		if ( ! $found_index ) {
			return [];
		}

		// Suppress libxml errors.
		$prev = libxml_use_internal_errors( true );
		$xml  = simplexml_load_string( $found_index );
		libxml_use_internal_errors( $prev );

		if ( ! $xml ) {
			return [];
		}

		// Sitemap index: contains <sitemap><loc>…</loc></sitemap>.
		if ( isset( $xml->sitemap ) ) {
			foreach ( $xml->sitemap as $s ) {
				if ( count( $urls ) >= $max ) {
					break;
				}
				$child_url = (string) $s->loc;
				if ( ! $child_url ) {
					continue;
				}
				$cr = wp_remote_get( $child_url, [ 'timeout' => 8, 'sslverify' => false ] );
				if ( is_wp_error( $cr ) || (int) wp_remote_retrieve_response_code( $cr ) !== 200 ) {
					continue;
				}
				$prev2  = libxml_use_internal_errors( true );
				$child  = simplexml_load_string( wp_remote_retrieve_body( $cr ) );
				libxml_use_internal_errors( $prev2 );
				if ( $child && isset( $child->url ) ) {
					foreach ( $child->url as $u ) {
						$urls[] = (string) $u->loc;
						if ( count( $urls ) >= $max ) {
							break 2;
						}
					}
				}
			}
		} elseif ( isset( $xml->url ) ) {
			// Regular sitemap: <url><loc>…</loc></url>.
			foreach ( $xml->url as $u ) {
				$urls[] = (string) $u->loc;
				if ( count( $urls ) >= $max ) {
					break;
				}
			}
		}

		return array_filter( $urls );
	}

	// ── Helpers ────────────────────────────────────────────────────────────────

	public static function is_configured(): bool {
		return (bool) get_option( 'of4301_gsc_client_id' )
			&& (bool) get_option( 'of4301_gsc_client_secret' );
	}
}
