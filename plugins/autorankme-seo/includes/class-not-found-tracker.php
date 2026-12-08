<?php
/**
 * 404 capture & flush.
 *
 * Hooks template_redirect on real frontend hits, captures URL + referrer
 * + user agent + timestamp into a buffer (transient), and flushes the
 * buffer to AutoRankMe SaaS every 5 minutes via the existing wp-cron job.
 *
 * Lightweight by design — only writes to the buffer (one option update),
 * no DB inserts on every 404.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_NotFound_Tracker {

	const BUFFER_OPTION = 'autorankme_404_buffer';
	const BUFFER_LIMIT  = 500;
	const FLUSH_INTERVAL = 300;  // 5 minutes between flushes

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'capture' ), 1 );
		add_action( 'autorankme_process_jobs', array( __CLASS__, 'maybe_flush' ) );
	}

	/**
	 * Fires on every frontend request — only acts on 404s.
	 */
	public static function capture() {
		if ( ! is_404() ) return;
		// $_SERVER values can be sender-controlled — sanitize before any use
		// or storage (per WP Plugin Review Team guidance).
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';
		if ( ! $ua || preg_match( '/bot|spider|crawl|headless/i', $ua ) ) {
			// Bots ARE useful for 404 detection though — keep them but flag
		}
		$host = isset( $_SERVER['HTTP_HOST'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) )
			: '';
		$req_uri = isset( $_SERVER['REQUEST_URI'] )
			? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
		$is_https = ( isset( $_SERVER['HTTPS'] ) && sanitize_text_field( wp_unslash( $_SERVER['HTTPS'] ) ) === 'on' );
		$url = ( $is_https ? 'https://' : 'http://' ) . $host . $req_uri;
		$referrer = isset( $_SERVER['HTTP_REFERER'] )
			? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) )
			: '';

		$buffer = get_option( self::BUFFER_OPTION, array() );
		if ( ! is_array( $buffer ) ) $buffer = array();

		$key = md5( $url );
		if ( isset( $buffer[ $key ] ) ) {
			$buffer[ $key ]['hits']++;
			$buffer[ $key ]['last_seen'] = time();
		} else {
			$buffer[ $key ] = array(
				'url'        => $url,
				'referrer'   => $referrer,
				'user_agent' => $ua,
				'first_seen' => time(),
				'last_seen'  => time(),
				'hits'       => 1,
			);
		}

		// Cap buffer size to keep WP option payload small
		if ( count( $buffer ) > self::BUFFER_LIMIT ) {
			// Drop the oldest entries
			uasort( $buffer, function ( $a, $b ) {
				return $b['last_seen'] <=> $a['last_seen'];
			} );
			$buffer = array_slice( $buffer, 0, self::BUFFER_LIMIT, true );
		}

		update_option( self::BUFFER_OPTION, $buffer, false );
	}

	/**
	 * Cron hook — flush buffer to AutoRankMe SaaS at most every FLUSH_INTERVAL.
	 */
	public static function maybe_flush() {
		$last = (int) get_option( 'autorankme_404_last_flush', 0 );
		if ( time() - $last < self::FLUSH_INTERVAL ) return;

		$buffer = get_option( self::BUFFER_OPTION, array() );
		if ( ! $buffer ) return;

		$site_id = Autorankme_Plugin::get_site_id();
		if ( ! $site_id ) return;

		$payload = array( 'hits' => array_values( $buffer ) );

		require_once AUTORANKME_PLUGIN_DIR . 'includes/class-api-client.php';
		$resp = Autorankme_API_Client::post( "/api/sites/{$site_id}/four-oh-fours", $payload );

		if ( ! is_wp_error( $resp ) ) {
			delete_option( self::BUFFER_OPTION );
			update_option( 'autorankme_404_last_flush', time(), false );
		}
	}
}

Autorankme_NotFound_Tracker::init();
