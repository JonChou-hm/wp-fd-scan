<?php
/**
 * Bing Webmaster Tools.
 *
 * Bing is the one search engine with an open API for a site's own data, and
 * it is what ChatGPT's search and Copilot are built on, so a page that is
 * missing from Bing is missing from those answers too.
 *
 * Authenticated with the site owner's Bing API key, which stays in this
 * WordPress install (never sent to the StudioMeta backend) and is never
 * printed back after saving.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_Bing {

	const API       = 'https://ssl.bing.com/webmaster/api.svc/json/';
	/** The same API reached with an OAuth bearer token instead of an API key. */
	const API_OAUTH = 'https://www.bing.com/webmaster/api.svc/json/';
	const OPTION    = 'smseo_bing';

	/** @return array{mode:string,key:string,site:string,verified:bool,sitemap_at:int,sitemap:string} */
	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $s ) ? $s : array(),
			array( 'mode' => 'key', 'key' => '', 'site' => '', 'verified' => false, 'sitemap_at' => 0, 'sitemap' => '' )
		);
	}

	public static function connected() {
		$s = self::settings();
		if ( 'oauth' === $s['mode'] ) {
			return '' !== $s['site'];
		}
		return '' !== $s['key'] && '' !== $s['site'];
	}

	// ── One-click connect (Microsoft sign-in) ────────────────────────────

	/**
	 * Whether the service can connect Bing with a sign-in, and whether it has.
	 *
	 * @return array{available:bool,connected:bool}
	 */
	public static function oauth_status() {
		if ( ! SMSEO_License::is_connected() ) {
			return array( 'available' => false, 'connected' => false );
		}
		$r = SMSEO_Plugin::get_instance()->api->get( '/oauth/bing/status' );
		if ( ! $r['ok'] ) {
			return array( 'available' => false, 'connected' => false );
		}
		return array(
			'available' => ! empty( $r['data']['available'] ),
			'connected' => ! empty( $r['data']['connected'] ),
		);
	}

	/**
	 * A short-lived access token from the service, cached until just before it
	 * expires. The refresh token and the client secret stay on the service.
	 *
	 * @return string|null
	 */
	private static function oauth_token() {
		$cached = get_transient( 'smseo_bing_token' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$r = SMSEO_Plugin::get_instance()->api->get( '/oauth/bing/token' );
		if ( ! $r['ok'] || empty( $r['data']['access_token'] ) ) {
			return null;
		}
		$ttl = max( 60, (int) ( $r['data']['expires_in'] ?? 3600 ) - 120 );
		set_transient( 'smseo_bing_token', (string) $r['data']['access_token'], $ttl );
		return (string) $r['data']['access_token'];
	}

	/**
	 * What to authenticate with: the stored API key, or a bearer token.
	 *
	 * @return string|array|null
	 */
	private static function credential() {
		$s = self::settings();
		if ( 'oauth' === $s['mode'] ) {
			$token = self::oauth_token();
			return $token ? array( 'bearer' => $token ) : null;
		}
		return $s['key'];
	}

	/**
	 * After the owner signed in: find this site in their Bing account and keep it.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function connect_oauth() {
		delete_transient( 'smseo_bing_token' );
		$token = self::oauth_token();
		if ( ! $token ) {
			return array( 'ok' => false, 'message' => __( 'Bing is not connected yet. Finish signing in with Microsoft in the other tab, then try again.', 'studiometa-seo-audit-fix' ) );
		}
		$sites = self::call( 'GetUserSites', array( 'bearer' => $token ) );
		if ( ! $sites['ok'] ) {
			return array( 'ok' => false, 'message' => $sites['message'] );
		}
		$home  = self::host( home_url() );
		$match = null;
		foreach ( (array) $sites['data'] as $site ) {
			if ( isset( $site['Url'] ) && self::host( $site['Url'] ) === $home ) {
				$match = $site;
				break;
			}
		}
		if ( ! $match ) {
			return array(
				'ok'      => false,
				'message' => __( 'Signed in, but this site is not in that Bing Webmaster Tools account yet. Add it there first (Import from Google Search Console is the quickest way), then press Connect Bing again.', 'studiometa-seo-audit-fix' ),
			);
		}
		update_option(
			self::OPTION,
			array(
				'mode'       => 'oauth',
				'key'        => '',
				'site'       => (string) $match['Url'],
				'verified'   => ! empty( $match['IsVerified'] ),
				'sitemap_at' => 0,
				'sitemap'    => '',
			),
			false
		);
		delete_transient( 'smseo_bing_stats' );
		return array( 'ok' => true, 'message' => '' );
	}

	/**
	 * @return array{ok:bool,data:mixed,message:string}
	 */
	private static function call( $method, $credential, array $query = array(), $body = null ) {
		$headers = array( 'Content-Type' => 'application/json; charset=utf-8' );
		if ( is_array( $credential ) && ! empty( $credential['bearer'] ) ) {
			$headers['Authorization'] = 'Bearer ' . $credential['bearer'];
			$url                      = add_query_arg( array_map( 'rawurlencode', $query ), self::API_OAUTH . $method );
		} else {
			$url = add_query_arg( array_merge( array( 'apikey' => rawurlencode( (string) $credential ) ), array_map( 'rawurlencode', $query ) ), self::API . $method );
		}
		$args = array(
			'timeout' => 15,
			'headers' => $headers,
		);
		$response = null === $body
			? wp_remote_get( $url, $args )
			: wp_remote_post( $url, $args + array( 'body' => wp_json_encode( $body ) ) );

		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'data' => null, 'message' => __( 'Could not reach Bing. Try again in a moment.', 'studiometa-seo-audit-fix' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$json   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status ) {
			$msg = isset( $json['Message'] ) ? (string) $json['Message'] : '';
			// Bing answers a bad key with "ERROR!!! InvalidApiKey"; say it plainly.
			if ( 401 === $status || preg_match( '/api\s*key/i', $msg ) ) {
				$msg = __( 'Bing did not accept this API key.', 'studiometa-seo-audit-fix' );
			}
			return array( 'ok' => false, 'data' => null, 'message' => $msg ? $msg : sprintf( 'Bing returned HTTP %d.', $status ) );
		}
		return array( 'ok' => true, 'data' => is_array( $json ) && array_key_exists( 'd', $json ) ? $json['d'] : $json, 'message' => '' );
	}

	private static function host( $url ) {
		return strtolower( preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	}

	/**
	 * Check a key, find this site in the account behind it, and store both.
	 *
	 * @return array{ok:bool,message:string}
	 */
	public static function connect( $key ) {
		$key = trim( (string) $key );
		if ( ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $key ) ) {
			return array( 'ok' => false, 'message' => __( 'That does not look like a Bing API key.', 'studiometa-seo-audit-fix' ) );
		}
		$sites = self::call( 'GetUserSites', $key );
		if ( ! $sites['ok'] ) {
			return array( 'ok' => false, 'message' => $sites['message'] );
		}

		$home  = self::host( home_url() );
		$match = null;
		foreach ( (array) $sites['data'] as $site ) {
			if ( isset( $site['Url'] ) && self::host( $site['Url'] ) === $home ) {
				$match = $site;
				break;
			}
		}
		if ( ! $match ) {
			return array(
				'ok'      => false,
				'message' => __( 'This site is not in the Bing Webmaster Tools account for that key. Add it there first (Import from Google Search Console is the quickest way).', 'studiometa-seo-audit-fix' ),
			);
		}

		update_option(
			self::OPTION,
			array(
				'key'        => $key,
				'site'       => (string) $match['Url'],
				'verified'   => ! empty( $match['IsVerified'] ),
				'sitemap_at' => 0,
				'sitemap'    => '',
			),
			false
		);
		delete_transient( 'smseo_bing_stats' );
		return array( 'ok' => true, 'message' => '' );
	}

	public static function disconnect() {
		$was_oauth = 'oauth' === self::settings()['mode'];
		delete_option( self::OPTION );
		delete_transient( 'smseo_bing_stats' );
		delete_transient( 'smseo_bing_token' );
		if ( $was_oauth && SMSEO_License::is_connected() ) {
			// Tell the service to forget the permission too.
			SMSEO_Plugin::get_instance()->api->post( '/oauth/bing/disconnect', array(), array( 'timeout' => 4 ) );
		}
	}

	/** The sitemap the SEO plugin (or WordPress core) publishes. */
	public static function sitemap_url() {
		$seo = SMSEO_Content_Source::detect_seo_plugin();
		if ( 'yoast' === $seo && class_exists( 'WPSEO_Sitemaps_Router' ) ) {
			return WPSEO_Sitemaps_Router::get_base_url( 'sitemap_index.xml' );
		}
		if ( 'rankmath' === $seo && class_exists( '\RankMath\Sitemap\Router' ) ) {
			return \RankMath\Sitemap\Router::get_base_url( 'sitemap_index.xml' );
		}
		if ( 'aioseo' === $seo ) {
			return home_url( '/sitemap.xml' );
		}
		// WordPress's own, whatever the permalinks; '' when it is turned off.
		return (string) get_sitemap_url( 'index' );
	}

	/** @return array{ok:bool,message:string} */
	public static function submit_sitemap() {
		$s = self::settings();
		if ( ! self::connected() ) {
			return array( 'ok' => false, 'message' => __( 'Connect Bing first.', 'studiometa-seo-audit-fix' ) );
		}
		$feed = self::sitemap_url();
		$cred = self::credential();
		if ( ! $cred ) {
			return array( 'ok' => false, 'message' => __( 'Bing needs to be connected again.', 'studiometa-seo-audit-fix' ) );
		}
		$r = self::call( 'SubmitFeed', $cred, array(), array( 'siteUrl' => $s['site'], 'feedUrl' => $feed ) );
		if ( ! $r['ok'] ) {
			return array( 'ok' => false, 'message' => $r['message'] );
		}
		$s['sitemap_at'] = time();
		$s['sitemap']    = $feed;
		update_option( self::OPTION, $s, false );
		return array( 'ok' => true, 'message' => '' );
	}

	/**
	 * Clicks and impressions from Bing, last 28 days, cached for six hours.
	 *
	 * @return array{clicks:int,impressions:int,days:int}|null
	 */
	public static function stats() {
		if ( ! self::connected() ) {
			return null;
		}
		$cached = get_transient( 'smseo_bing_stats' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$s    = self::settings();
		$cred = self::credential();
		if ( ! $cred ) {
			return null;
		}
		$r = self::call( 'GetRankAndTrafficStats', $cred, array( 'siteUrl' => $s['site'] ) );
		if ( ! $r['ok'] ) {
			return null;
		}
		$since  = ( time() - 28 * DAY_IN_SECONDS ) * 1000;
		$totals = array( 'clicks' => 0, 'impressions' => 0, 'days' => 0 );
		foreach ( (array) $r['data'] as $row ) {
			// Dates arrive as "/Date(1727654400000)/".
			if ( ! isset( $row['Date'] ) || ! preg_match( '/(\d{10,13})/', (string) $row['Date'], $m ) || (float) $m[1] < $since ) {
				continue;
			}
			$totals['clicks']      += (int) ( $row['Clicks'] ?? 0 );
			$totals['impressions'] += (int) ( $row['Impressions'] ?? 0 );
			++$totals['days'];
		}
		set_transient( 'smseo_bing_stats', $totals, 6 * HOUR_IN_SECONDS );
		return $totals;
	}
}
