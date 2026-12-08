<?php
/**
 * Calls to the dashboard (the only external server this plugin talks to): exchange of the one-time code,
 * sending of the logs, summary, disconnection. Always with time limits; the key travels in a header, never in an address.
 *
 * @package AnalyseurDeLogs
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard API client.
 */
class LFALOGS_Api {

	/**
	 * Address of the dashboard, with a query.
	 *
	 * @param array $query Query arguments.
	 * @return string
	 */
	public static function url( $query = array() ) {
		$base = trailingslashit( LFALOGS_DASHBOARD_URL );
		return $query ? $base . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : $base;
	}

	/**
	 * Lets wp_safe_redirect() open the dashboard ("Connect this site").
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allowed_hosts( $hosts ) {
		$host = wp_parse_url( LFALOGS_DASHBOARD_URL, PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Language of the messages the dashboard sends back: French by default, English when WordPress is not in French.
	 *
	 * @return array Query arguments to add to the address.
	 */
	private static function lang_args() {
		return 0 === strpos( determine_locale(), 'fr' ) ? array() : array( 'lang' => 'en' );
	}

	/**
	 * User agent of the requests.
	 *
	 * @return string
	 */
	private static function agent() {
		return 'AnalyseurDeLogs/' . LFALOGS_VERSION . '; WordPress/' . get_bloginfo( 'version' );
	}

	/**
	 * Decodes a JSON answer.
	 *
	 * @param array|WP_Error $res Answer of wp_remote_*.
	 * @return array|WP_Error Array( 'code' => HTTP code, 'body' => decoded array ).
	 */
	private static function decode( $res ) {
		if ( is_wp_error( $res ) ) {
			return new WP_Error(
				'lfalogs_http',
				/* translators: %s: technical error message. */
				sprintf( __( 'The dashboard could not be reached (%s). Try again in a few minutes.', 'lucas-fonseque-analyseur-de-logs' ), $res->get_error_message() )
			);
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $body ) ) {
			return new WP_Error(
				'lfalogs_http',
				/* translators: %d: HTTP status code. */
				sprintf( __( 'Unexpected answer from the dashboard (HTTP %d).', 'lucas-fonseque-analyseur-de-logs' ), (int) wp_remote_retrieve_response_code( $res ) )
			);
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => $body,
		);
	}

	/**
	 * Exchanges the one-time code for the sending key.
	 *
	 * @param string $code One-time code received from the dashboard.
	 * @return array|WP_Error Array( 'site' => id, 'key' => key ).
	 */
	public static function exchange( $code ) {
		$res = wp_remote_post(
			self::url(
				array_merge(
					array(
						'p'    => 'api',
						'kind' => 'wp-exchange',
					),
					self::lang_args()
				)
			),
			array(
				'timeout'    => 20,
				'user-agent' => self::agent(),
				'headers'    => array( 'Content-Type' => 'application/json' ),
				'body'       => wp_json_encode(
					array(
						'code' => $code,
						'site' => home_url(),
					)
				),
			)
		);
		$r   = self::decode( $res );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$b = $r['body'];
		if ( empty( $b['ok'] ) || ! isset( $b['site'], $b['key'] ) || ! preg_match( '/^[a-z0-9_-]{1,64}$/', (string) $b['site'] ) || ! preg_match( '/^[a-f0-9]{64}$/', (string) $b['key'] ) ) {
			return new WP_Error( 'lfalogs_exchange', __( 'The dashboard refused the connection code (already used or more than 10 minutes old). Click "Connect this site" again.', 'lucas-fonseque-analyseur-de-logs' ) );
		}
		return array(
			'site' => (string) $b['site'],
			'key'  => (string) $b['key'],
		);
	}

	/**
	 * Sends a piece of log (protocol of the dashboard's push.php script).
	 *
	 * @param string $site Site identifier.
	 * @param string $key  Sending key.
	 * @param array  $body Message (kind archive or live).
	 * @param int    $timeout Seconds allowed for this request.
	 * @return array|null Decoded answer; empty array when the key is refused; null when the dashboard cannot be reached.
	 */
	public static function push( $site, $key, $body, $timeout = 60 ) {
		$res = wp_remote_post(
			self::url(
				array(
					'p'    => 'api',
					'kind' => 'logpush',
					's'    => $site,
				)
			),
			array(
				'timeout'    => (int) $timeout,
				'user-agent' => self::agent(),
				'headers'    => array(
					'Content-Type' => 'application/json',
					'X-Push-Key'   => $key,
				),
				'body'       => wp_json_encode( $body ),
			)
		);
		$r   = self::decode( $res );
		if ( is_wp_error( $r ) ) {
			LFALOGS_Plugin::log( 'error', $r->get_error_message() );
			return null;
		}
		return $r['body'];
	}

	/**
	 * Summary of the last 7 and 30 days, as the account's plan allows.
	 *
	 * @param string $site Site identifier.
	 * @param string $key  Sending key.
	 * @return array|WP_Error
	 */
	public static function summary( $site, $key ) {
		$res = wp_remote_get(
			self::url(
				array_merge(
					array(
						'p'    => 'api',
						'kind' => 'wp-summary',
						's'    => $site,
					),
					self::lang_args()
				)
			),
			array(
				'timeout'    => 15,
				'user-agent' => self::agent(),
				'headers'    => array( 'X-Push-Key' => $key ),
			)
		);
		$r   = self::decode( $res );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( 404 === $r['code'] ) {
			return new WP_Error( 'lfalogs_key', __( 'The dashboard no longer accepts the key of this site. Disconnect it, then connect it again.', 'lucas-fonseque-analyseur-de-logs' ) );
		}
		if ( empty( $r['body']['ok'] ) || ! isset( $r['body']['periods'] ) ) {
			return new WP_Error(
				'lfalogs_summary',
				/* translators: %s: message from the dashboard. */
				sprintf( __( 'The dashboard did not send the summary (%s).', 'lucas-fonseque-analyseur-de-logs' ), isset( $r['body']['erreur'] ) ? (string) $r['body']['erreur'] : (string) $r['code'] )
			);
		}
		return $r['body'];
	}

	/**
	 * Fetches the summary and keeps it in the options (the dashboard widget only reads this copy).
	 *
	 * @return array|WP_Error|null
	 */
	public static function refresh_summary() {
		$c = LFALOGS_Plugin::connection();
		if ( ! $c ) {
			return null;
		}
		$r   = self::summary( $c['site'], $c['key'] );
		$old = get_option( 'lfalogs_summary' );
		update_option(
			'lfalogs_summary',
			array(
				'at'    => time(),
				'data'  => is_wp_error( $r ) ? ( is_array( $old ) && isset( $old['data'] ) ? $old['data'] : null ) : $r,
				'error' => is_wp_error( $r ) ? $r->get_error_message() : '',
			),
			false
		);
		return $r;
	}

	/**
	 * Asks the dashboard to cancel the key.
	 *
	 * @param string $site Site identifier.
	 * @param string $key  Sending key.
	 * @return true|WP_Error
	 */
	public static function disconnect( $site, $key ) {
		$res = wp_remote_post(
			self::url(
				array(
					'p'    => 'api',
					'kind' => 'wp-disconnect',
					's'    => $site,
				)
			),
			array(
				'timeout'    => 15,
				'user-agent' => self::agent(),
				'headers'    => array( 'X-Push-Key' => $key ),
			)
		);
		$r   = self::decode( $res );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return empty( $r['body']['ok'] ) ? new WP_Error( 'lfalogs_disconnect', 'refused' ) : true;
	}
}
