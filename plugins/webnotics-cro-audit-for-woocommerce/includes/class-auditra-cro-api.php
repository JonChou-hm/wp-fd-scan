<?php
/**
 * Calls to the Webnotics CRO Audit service. Every call is started by a store admin action
 * (Connect, Disconnect, opening the plugin's page, deleting the plugin).
 *
 * @package Webnotics_CRO_Audit_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for the service's API.
 */
class Auditra_Cro_Api {

	const OPTION_KEY      = 'auditra_cro_api_key';
	const OPTION_SITE     = 'auditra_cro_site';
	const CHALLENGE       = 'auditra_cro_challenge';
	const CHALLENGE_TTL   = 600;
	const TIMEOUT_SECONDS = 20;

	/**
	 * The URL this store is scanned at: the home page. The service only ever scans this site.
	 *
	 * @return string
	 */
	public static function site_url() {
		return home_url( '/' );
	}

	/**
	 * Whether this site holds an API key.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== (string) get_option( self::OPTION_KEY, '' );
	}

	/**
	 * Connects the site in three steps: ask for a challenge, keep it so the REST route
	 * can serve it, then ask the service to read it back from this site.
	 *
	 * @return true|WP_Error
	 */
	public static function connect() {
		$site  = self::site_url();
		$start = self::request( 'POST', '/api/woo/connect', array( 'site' => $site ) );
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		if ( empty( $start['challenge'] ) || ! is_string( $start['challenge'] ) ) {
			return new WP_Error( 'auditra_cro_bad_answer', __( 'The Webnotics CRO Audit service sent an unexpected answer. Please try again.', 'webnotics-cro-audit-for-woocommerce' ) );
		}
		set_transient( self::CHALLENGE, $start['challenge'], self::CHALLENGE_TTL );

		$done = self::request( 'POST', '/api/woo/verify', array( 'site' => $site ) );
		delete_transient( self::CHALLENGE );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( empty( $done['apiKey'] ) || ! is_string( $done['apiKey'] ) ) {
			return new WP_Error( 'auditra_cro_bad_answer', __( 'The Webnotics CRO Audit service sent an unexpected answer. Please try again.', 'webnotics-cro-audit-for-woocommerce' ) );
		}
		// Never autoloaded, never shown again.
		update_option( self::OPTION_KEY, $done['apiKey'], false );
		update_option( self::OPTION_SITE, isset( $done['site'] ) ? sanitize_text_field( $done['site'] ) : '', false );
		return true;
	}

	/**
	 * Plan and credits for the settings page. Forgets the key when the service no longer knows it.
	 *
	 * @return array|WP_Error
	 */
	public static function status() {
		$res = self::request( 'GET', '/api/woo/status' );
		if ( is_wp_error( $res ) && 401 === (int) $res->get_error_data() ) {
			self::forget();
		}
		return $res;
	}

	/**
	 * Asks the service to erase everything it holds about this site, then forgets the key.
	 *
	 * @return true|WP_Error
	 */
	public static function disconnect() {
		if ( ! self::is_connected() ) {
			return true;
		}
		$res = self::request( 'POST', '/api/woo/disconnect' );
		// On any failure nothing was deleted on the service, so stay connected and say why.
		// A 401 means the service no longer knows this key: nothing left to delete.
		if ( is_wp_error( $res ) && 401 !== (int) $res->get_error_data() ) {
			return $res;
		}
		self::forget();
		return true;
	}

	/**
	 * Removes the key and the site from this WordPress install.
	 */
	public static function forget() {
		delete_option( self::OPTION_KEY );
		delete_option( self::OPTION_SITE );
		delete_transient( self::CHALLENGE );
	}

	/**
	 * Host name of the service this site talks to, for messages.
	 *
	 * @return string
	 */
	public static function service_host() {
		return (string) wp_parse_url( AUDITRA_CRO_API_BASE, PHP_URL_HOST );
	}

	/**
	 * One JSON request to the service. The API key goes only to AUDITRA_CRO_API_BASE.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $path   API path.
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error Decoded JSON, or an error with the HTTP status as data.
	 */
	public static function request( $method, $path, $body = null ) {
		$headers = array( 'Accept' => 'application/json' );
		$key     = (string) get_option( self::OPTION_KEY, '' );
		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		$args = array(
			'method'      => $method,
			'timeout'     => self::TIMEOUT_SECONDS,
			'redirection' => 0,
			'headers'     => $headers,
			'user-agent'  => 'Webnotics-CRO-Audit-WordPress/' . AUDITRA_CRO_VERSION,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$res = wp_remote_request( untrailingslashit( AUDITRA_CRO_API_BASE ) . $path, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error(
				'auditra_cro_unreachable',
				sprintf(
					/* translators: %s: host name of the Webnotics CRO Audit service */
					__( 'Could not reach the Webnotics CRO Audit service at %s. Please try again in a minute.', 'webnotics-cro-audit-for-woocommerce' ),
					self::service_host()
				)
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = wp_remote_retrieve_body( $res );
		$json = '' === $raw ? array() : json_decode( $raw, true );
		if ( $code >= 200 && $code < 300 ) {
			return is_array( $json ) ? $json : array();
		}
		// The service's API always explains its errors. Anything else came from a server in front of
		// it or from a different server, so say which one and what it answered.
		$message = is_array( $json ) && ! empty( $json['error'] ) && is_string( $json['error'] )
			? $json['error']
			: sprintf(
				/* translators: 1: host name of the Webnotics CRO Audit service, 2: HTTP status code */
				__( 'The Webnotics CRO Audit service at %1$s answered with HTTP %2$d, so the request did not go through. Please try again in a minute, or email support if it keeps happening.', 'webnotics-cro-audit-for-woocommerce' ),
				self::service_host(),
				$code
			);
		return new WP_Error( 'auditra_cro_http_' . $code, $message, $code );
	}
}
