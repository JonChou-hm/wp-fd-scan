<?php
/**
 * Client for the GEO 360 service (https://api-kit.peeklab.dev).
 *
 * Nothing in this file runs on public page views. Requests are sent only when an administrator
 * clicks a button, and only after the site owner registered and ticked the consent box.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registration, session handshake and calls to the GEO 360 service.
 */
final class GK360_Service {

	const API        = 'https://api-kit.peeklab.dev';
	const OPT        = 'gk360_service';
	const OPT_SES    = 'gk360_session';
	const OPT_WAIT   = 'gk360_session_wait';
	const OPT_CHAL   = 'gk360_challenge';
	const WAIT_TTL   = 120;
	const REST_NS    = 'ptk-geo-kit/v1';
	const TERMS_URL  = 'https://geo360.top/en/terms-of-use/';
	const PRIV_URL   = 'https://geo360.top/en/privacy-policy/';

	/**
	 * Terms of Use URL (Vietnamese page for Vietnamese admin locales).
	 *
	 * @return string
	 */
	public static function terms_url() {
		return 0 === strpos( get_user_locale(), 'vi' ) ? 'https://geo360.top/dieu-khoan-su-dung/' : self::TERMS_URL;
	}

	/**
	 * Privacy Policy URL (Vietnamese page for Vietnamese admin locales).
	 *
	 * @return string
	 */
	public static function privacy_url() {
		return 0 === strpos( get_user_locale(), 'vi' ) ? 'https://geo360.top/chinh-sach-bao-mat/' : self::PRIV_URL;
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
	}

	/**
	 * Stored connection data.
	 *
	 * @return array
	 */
	public static function data() {
		$d = get_option( self::OPT, array() );
		return is_array( $d ) ? $d : array();
	}

	/**
	 * True once the owner registered and gave consent. Every network call checks this first.
	 *
	 * @return bool
	 */
	public static function connected() {
		$d = self::data();
		return ! empty( $d['key'] ) && ! empty( $d['consent'] );
	}

	/**
	 * The full GEO 360 plugin uses the same verification routes; running both would clash.
	 *
	 * @return bool
	 */
	public static function full_kit_active() {
		return class_exists( 'PTK_Geo_Kit_Giay_Phep' );
	}

	/**
	 * Site domain as the service sees it (host of home_url, without www.).
	 *
	 * @return string
	 */
	public static function domain() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return (string) preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Verification routes the service calls back during registration and session opening.
	 * They only answer about codes this site generated in the last two minutes.
	 */
	public static function rest_routes() {
		if ( self::full_kit_active() ) {
			return;
		}
		register_rest_route(
			self::REST_NS,
			'/xac-minh',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_challenge' ),
			)
		);
		register_rest_route(
			self::REST_NS,
			'/phien',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array(
					'r' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => array( __CLASS__, 'rest_session' ),
			)
		);
	}

	/**
	 * Returns the SHA-256 hash of the pending registration challenge (never the challenge itself),
	 * or an empty string when no registration is in progress.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_challenge() {
		$c    = get_option( self::OPT_CHAL, array() );
		$code = ( is_array( $c ) && ! empty( $c['code'] ) && time() - (int) $c['time'] < self::WAIT_TTL ) ? (string) $c['code'] : '';
		return self::no_store( array( 'ma_bam' => '' === $code ? '' : hash( 'sha256', $code ) ) );
	}

	/**
	 * Confirms (true/false) whether the given code is one this site is waiting for.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_session( $request ) {
		$r    = (string) $request->get_param( 'r' );
		$wait = get_option( self::OPT_WAIT, array() );
		$ok   = false;
		if ( strlen( $r ) >= 24 && is_array( $wait ) ) {
			foreach ( $wait as $code => $time ) {
				if ( time() - (int) $time < self::WAIT_TTL && hash_equals( (string) $code, $r ) ) {
					$ok = true;
				}
			}
		}
		return self::no_store( array( 'co' => $ok ) );
	}

	/**
	 * REST response that page caches must not keep.
	 *
	 * @param array $body Body.
	 * @return WP_REST_Response
	 */
	private static function no_store( $body ) {
		// Tell LiteSpeed Cache (if installed) not to cache this verification answer.
		do_action( 'litespeed_control_set_nocache', 'gk360 verification' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		$res = new WP_REST_Response( $body );
		$res->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $res;
	}

	/**
	 * Raw POST to the service.
	 *
	 * @param string $path    API path.
	 * @param array  $body    Extra body fields.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error Decoded JSON with '_code' (HTTP status), or WP_Error.
	 */
	private static function post( $path, $body = array(), $timeout = 25 ) {
		$d    = self::data();
		$body = array_merge(
			array(
				'ten_mien'  => self::domain(),
				'giay_phep' => (string) ( $d['key'] ?? '' ),
				'phien_ban' => GK360_VER,
			),
			$body
		);
		$r = wp_remote_post(
			self::API . $path,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Content-Type' => 'application/json',
					'User-Agent'   => 'GEO360-AI-Search-Toolkit/' . GK360_VER . '; ' . home_url( '/' ),
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$out = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $out ) ) {
			return new WP_Error( 'gk360_bad_response', __( 'The GEO 360 service returned an unreadable answer.', 'geo-360-ai-search-toolkit' ) );
		}
		$out['_code'] = (int) wp_remote_retrieve_response_code( $r );
		return $out;
	}

	/**
	 * Session code for this site; opens a new one through the call-back handshake when needed.
	 *
	 * @return string Empty string when no session could be opened.
	 */
	private static function session() {
		$s = get_option( self::OPT_SES, array() );
		if ( is_array( $s ) && ! empty( $s['code'] ) && time() < (int) ( $s['exp'] ?? 0 ) - 600 ) {
			return (string) $s['code'];
		}
		if ( get_transient( 'gk360_session_err' ) || ! self::connected() ) {
			return '';
		}
		$code = wp_generate_password( 40, false, false );
		self::set_wait( $code, true );
		$d = self::post( '/v1/phien/mo', array( 'ma_site' => $code ), 30 );
		self::set_wait( $code, false );
		if ( is_wp_error( $d ) || empty( $d['ok'] ) || empty( $d['phien'] ) ) {
			set_transient( 'gk360_session_err', 1, HOUR_IN_SECONDS );
			return '';
		}
		update_option(
			self::OPT_SES,
			array(
				'code' => (string) $d['phien'],
				'exp'  => time() + (int) ( $d['song_giay'] ?? DAY_IN_SECONDS ),
			),
			false
		);
		return (string) $d['phien'];
	}

	/**
	 * Adds or removes a code from the short waiting list answered by the session route.
	 *
	 * @param string $code Code.
	 * @param bool   $add  Add (true) or remove (false).
	 */
	private static function set_wait( $code, $add ) {
		$wait = get_option( self::OPT_WAIT, array() );
		$wait = is_array( $wait ) ? $wait : array();
		$now  = time();
		$wait = array_filter(
			$wait,
			function ( $t ) use ( $now ) {
				return $now - (int) $t < self::WAIT_TTL;
			}
		);
		if ( $add ) {
			$wait[ $code ] = $now;
		} else {
			unset( $wait[ $code ] );
		}
		update_option( self::OPT_WAIT, array_slice( $wait, -5, null, true ), false );
	}

	/**
	 * Authenticated call (key + session). Only for a connected site.
	 *
	 * @param string $path    API path.
	 * @param array  $body    Body.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error
	 */
	public static function call( $path, $body, $timeout = 45 ) {
		if ( ! self::connected() ) {
			return new WP_Error( 'gk360_not_connected', __( 'Register for the free GEO 360 service first (Settings › GEO 360 AI Search Toolkit).', 'geo-360-ai-search-toolkit' ) );
		}
		$d = self::post( $path, array_merge( array( 'phien' => self::session() ), $body ), $timeout );
		if ( is_array( $d ) && 'can_phien' === ( $d['ma'] ?? '' ) ) {
			delete_option( self::OPT_SES );
			delete_transient( 'gk360_session_err' );
			$d = self::post( $path, array_merge( array( 'phien' => self::session() ), $body ), $timeout );
		}
		return $d;
	}

	/**
	 * Free registration: ask for a challenge C, keep it for at most two minutes, then register with C.
	 * The service reads sha256(C) back from this site to prove the owner controls the domain.
	 * Timeouts (10 s + 15 s) keep the whole request under a 30 s max_execution_time.
	 *
	 * @param string $email Contact email.
	 * @return true|string True or an error message.
	 */
	public static function register( $email ) {
		$d = self::post( '/v1/dang-ky/thach', array( 'giay_phep' => '' ), 10 );
		if ( is_wp_error( $d ) || empty( $d['ok'] ) || empty( $d['ma_thach'] ) ) {
			return self::error_text( $d );
		}
		$challenge = sanitize_text_field( (string) $d['ma_thach'] );
		$chal_id   = sanitize_text_field( (string) ( $d['id_thach'] ?? '' ) );
		update_option(
			self::OPT_CHAL,
			array(
				'code' => $challenge,
				'id'   => $chal_id,
				'time' => time(),
			),
			false
		);
		try {
			$d = self::post(
				'/v1/dang-ky',
				array(
					'giay_phep' => '',
					'email'     => $email,
					'dong_y'    => true,
					'nguon'     => 'geo-360-ai-search-toolkit',
					'ma_thach'  => $challenge,
					'id_thach'  => $chal_id,
				),
				15
			);
		} finally {
			delete_option( self::OPT_CHAL );
		}
		if ( is_wp_error( $d ) || empty( $d['ok'] ) || empty( $d['giay_phep'] ) ) {
			return self::error_text( $d );
		}
		update_option(
			self::OPT,
			array(
				'key'     => sanitize_text_field( (string) $d['giay_phep'] ),
				'email'   => $email,
				'consent' => time(),
				'plan'    => sanitize_key( (string) ( $d['bac'] ?? 'free' ) ),
			),
			false
		);
		delete_option( self::OPT_SES );
		delete_transient( 'gk360_session_err' );
		return true;
	}

	/**
	 * Forgets the connection on this site. Local modules keep working.
	 */
	public static function disconnect() {
		delete_option( self::OPT );
		delete_option( self::OPT_SES );
		delete_option( self::OPT_WAIT );
		delete_option( self::OPT_CHAL );
		delete_transient( 'gk360_session_err' );
	}

	/**
	 * Human-readable message for a failed call.
	 *
	 * @param array|WP_Error $d Response.
	 * @return string
	 */
	public static function error_text( $d ) {
		if ( is_wp_error( $d ) ) {
			return __( 'Could not reach the GEO 360 service. Check that your server can make outgoing HTTPS requests, then try again.', 'geo-360-ai-search-toolkit' );
		}
		$map = array(
			'het_luot'        => __( 'You have used this month\'s free quota. It resets at the start of next month.', 'geo-360-ai-search-toolkit' ),
			'qua_nhip'        => __( 'Too many requests. Please wait a while and try again.', 'geo-360-ai-search-toolkit' ),
			'khong_du_quyen'  => __( 'The service did not accept this site\'s key. Disconnect and register again.', 'geo-360-ai-search-toolkit' ),
			'can_phien'       => __( 'The service could not confirm this site. Make sure the REST API is reachable over HTTPS.', 'geo-360-ai-search-toolkit' ),
			'khong_xac_minh'  => __( 'The service could not reach this site to verify it. The site must be public, use HTTPS and allow the REST API.', 'geo-360-ai-search-toolkit' ),
			'khong_goi_duoc'  => __( 'This domain is not reachable from the Internet, so it cannot be verified.', 'geo-360-ai-search-toolkit' ),
			'sai_thach'       => __( 'Verification code did not match. Registration must be started from this site.', 'geo-360-ai-search-toolkit' ),
			'sai_ma_site'     => __( 'Verification code did not match. Registration must be started from this site.', 'geo-360-ai-search-toolkit' ),
			'het_thach'       => __( 'The verification code expired. Please try again.', 'geo-360-ai-search-toolkit' ),
			'da_co_goi'       => __( 'This domain already has a paid GEO 360 plan. For security it cannot be re-registered here; please contact GEO 360 support from the email you registered with.', 'geo-360-ai-search-toolkit' ),
			'da_dang_ky'      => __( 'This domain is already registered for the free plan. Contact GEO 360 support if you lost access.', 'geo-360-ai-search-toolkit' ),
			'het_luot_dang_ky' => __( 'The free plan registration limit has been reached (same domain, email or address). Contact GEO 360 if you need more websites.', 'geo-360-ai-search-toolkit' ),
			'ban'             => __( 'The service is busy verifying sites. Please try again in a few minutes.', 'geo-360-ai-search-toolkit' ),
			'email_sai'       => __( 'Please enter a valid email address.', 'geo-360-ai-search-toolkit' ),
			'ten_mien_sai'    => __( 'This site\'s domain is not valid for registration.', 'geo-360-ai-search-toolkit' ),
			'chua_dong_y'     => __( 'Please accept the terms to register.', 'geo-360-ai-search-toolkit' ),
			'thieu_noi_dung'  => __( 'The post has no content to check.', 'geo-360-ai-search-toolkit' ),
			'qua_dai'         => __( 'The post is too long to check.', 'geo-360-ai-search-toolkit' ),
		);
		$code = is_array( $d ) ? (string) ( $d['ma'] ?? '' ) : '';
		if ( isset( $map[ $code ] ) ) {
			return $map[ $code ];
		}
		if ( is_array( $d ) && 429 === (int) ( $d['_code'] ?? 0 ) ) {
			return $map['qua_nhip'];
		}
		/* translators: %s: error code returned by the service. */
		return sprintf( __( 'The GEO 360 service refused the request (%s).', 'geo-360-ai-search-toolkit' ), $code ? $code : (string) ( $d['_code'] ?? '?' ) );
	}
}
