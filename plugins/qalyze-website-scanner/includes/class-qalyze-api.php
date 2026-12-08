<?php
/**
 * HTTP client for the Qalyze /api/wp/* endpoints.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin wrapper around Qalyze's WordPress-plugin API, using WordPress's own HTTP API
 * (wp_remote_get/wp_remote_post) rather than raw curl, per WordPress.org guidelines.
 */
class Qalyze_Api {

	/**
	 * Triggers a scan for this site's own homepage URL. Whether it runs as free or
	 * premium tier, and how often an automatic scan is actually allowed to run, is
	 * decided entirely server-side based on the configured API key, never by any
	 * local tier/interval logic in the plugin itself.
	 *
	 * @param bool $automatic True for the unattended WP-Cron trigger, false for an
	 *                        explicit "Scan now" click. Automatic requests are
	 *                        subject to the account's real scan cadence server-side;
	 *                        manual requests use a short anti-spam cooldown instead.
	 * @return array|WP_Error Associative array with scanId/tier/reused on success.
	 */
	public static function trigger_scan( $automatic = false ) {
		$api_key = get_option( 'qalyze_api_key', '' );
		$body    = array(
			'url'      => home_url(),
			'language' => self::resolve_language(),
			'country'  => get_option( 'qalyze_country', 'DE' ),
			'auto'     => (bool) $automatic,
		);
		if ( ! empty( $api_key ) ) {
			$body['apiKey'] = $api_key;
		}

		$response = wp_remote_post(
			QALYZE_SCANNER_API_BASE . '/scan',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 || ! is_array( $data ) || empty( $data['scanId'] ) ) {
			return new WP_Error( 'qalyze_scan_failed', __( 'Could not start the scan. Please try again later.', 'qalyze-website-scanner' ) );
		}

		return $data;
	}

	/**
	 * Polls a scan's status and (once complete) its results.
	 *
	 * @param string $scan_id Scan ID returned by trigger_scan().
	 * @return array|WP_Error
	 */
	public static function get_scan( $scan_id ) {
		$response = wp_remote_get(
			QALYZE_SCANNER_API_BASE . '/scan/' . rawurlencode( $scan_id ),
			array( 'timeout' => 15 )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'qalyze_invalid_response', __( 'Unexpected response from Qalyze.', 'qalyze-website-scanner' ) );
		}

		return $data;
	}

	/**
	 * Validates an API key and returns its plan info.
	 *
	 * @param string|null $api_key Key to validate; defaults to the stored option.
	 * @return array|WP_Error
	 */
	public static function verify_key( $api_key = null ) {
		if ( null === $api_key ) {
			$api_key = get_option( 'qalyze_api_key', '' );
		}
		if ( empty( $api_key ) ) {
			return array( 'valid' => false );
		}

		$response = wp_remote_get(
			QALYZE_SCANNER_API_BASE . '/verify-key?apiKey=' . rawurlencode( $api_key ),
			array( 'timeout' => 10 )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : array( 'valid' => false );
	}

	/**
	 * Maps a WordPress locale to one of Qalyze's supported scan languages,
	 * defaulting to German.
	 *
	 * Deliberately uses get_user_locale(), not get_locale(): the latter returns the
	 * SITE's configured language (Settings > General), while the former returns the
	 * language the CURRENTLY LOGGED-IN admin has chosen for their own wp-admin, which
	 * is also what WordPress itself uses to decide what language this plugin's own
	 * labels/buttons appear in. Using get_locale() here previously meant a report
	 * could show German issue text on a page whose surrounding chrome (this plugin's
	 * own strings, and wp-admin itself) was rendered in the admin's own English, an
	 * inconsistency reported directly by a user. get_user_locale() falls back to the
	 * site's own locale automatically when there's no logged-in user (e.g. WP-Cron),
	 * so the automatic scan path is unaffected.
	 *
	 * @return string One of 'de', 'en', 'hu'.
	 */
	public static function detect_language() {
		$locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		if ( 0 === strpos( $locale, 'en' ) ) {
			return 'en';
		}
		if ( 0 === strpos( $locale, 'hu' ) ) {
			return 'hu';
		}
		return 'de';
	}

	/**
	 * The scan language actually used: a manual override from the settings page if
	 * one is set, otherwise the current admin's own language (detect_language()).
	 *
	 * @return string One of 'de', 'en', 'hu'.
	 */
	public static function resolve_language() {
		$manual = get_option( 'qalyze_language', 'auto' );
		if ( in_array( $manual, array( 'de', 'en', 'hu' ), true ) ) {
			return $manual;
		}
		return self::detect_language();
	}
}
