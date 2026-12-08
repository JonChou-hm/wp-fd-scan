<?php
/**
 * The gate: runs very early, classifies bots and blocks expensive requests
 * before WooCommerce or the theme do any real work.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gate.
 */
class CrawlBrake_Gate {

	/**
	 * Bot detected on this request (for shutdown timing).
	 *
	 * @var array|null
	 */
	private static $bot = null;

	/**
	 * Entry point (plugins_loaded, priority 0).
	 */
	public static function run() {
		if ( ! CrawlBrake_Request::is_gateable() ) {
			return;
		}

		$bot = CrawlBrake_Bots::classify( CrawlBrake_Request::user_agent() );
		if ( null === $bot ) {
			/**
			 * Fires for requests not identified as bots (Pro uses this for rate limiting).
			 */
			do_action( 'crawlbrake_human_request' );
			return;
		}

		$settings = CrawlBrake_Settings::all();
		$ip       = CrawlBrake_Request::ip();

		$allow_ips = array_filter( array_map( 'trim', explode( "\n", (string) $settings['allow_ips'] ) ) );
		if ( $allow_ips && $ip && CrawlBrake_Request::ip_in_ranges( $ip, $allow_ips ) ) {
			return;
		}
		if ( is_user_logged_in() ) {
			return;
		}

		$decision = self::decide( $bot, $settings );

		/**
		 * Filter the decision for a bot request.
		 *
		 * @param array $decision [ 'action' => allow|block|limit, 'reason' => string ].
		 * @param array $bot      Bot classification.
		 * @param array $settings Settings.
		 */
		$decision = apply_filters( 'crawlbrake_decision', $decision, $bot, $settings );

		if ( 'allow' === $decision['action'] ) {
			self::$bot = $bot;
			add_action( 'shutdown', array( __CLASS__, 'record_allowed' ), 9999 );
			return;
		}

		if ( 'monitor' === $settings['mode'] ) {
			CrawlBrake_Stats::record( $bot, 'monitored', self::elapsed_ms() );
			CrawlBrake_Stats::log( $bot, 'monitored', $decision['reason'] );
			self::$bot = null;
			return;
		}

		$action = 'limit' === $decision['action'] ? 'limited' : 'blocked';
		CrawlBrake_Stats::record( $bot, $action, self::elapsed_ms() );
		CrawlBrake_Stats::log( $bot, $action, $decision['reason'] );

		self::respond( 'limit' === $decision['action'] ? 429 : (int) $settings['block_status'], $decision['reason'] );
	}

	/**
	 * Core policy decision.
	 *
	 * @param array $bot      Bot.
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function decide( array $bot, array $settings ) {
		$key    = 'policy_' . $bot['category'];
		$policy = isset( $settings[ $key ] ) ? $settings[ $key ] : 'expensive';

		if ( 'block' === $policy ) {
			return array( 'action' => 'block', 'reason' => 'category' );
		}
		if ( 'expensive' === $policy ) {
			$reason = CrawlBrake_Request::expensive_reason( $settings );
			if ( '' !== $reason ) {
				return array( 'action' => 'block', 'reason' => $reason );
			}
		}
		return array( 'action' => 'allow', 'reason' => '' );
	}

	/**
	 * Send the block response and stop.
	 *
	 * @param int    $status HTTP status.
	 * @param string $reason Reason code.
	 */
	public static function respond( $status, $reason ) {
		if ( ! headers_sent() ) {
			status_header( $status );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'X-CrawlBrake: ' . preg_replace( '/[^a-z_]/', '', $reason ) );
			header( 'Vary: User-Agent' );
			if ( 429 === $status ) {
				header( 'Retry-After: 60' );
			}
		}
		echo esc_html( 429 === $status ? 'Too many requests from this crawler. Please slow down.' : 'This URL is not available to automated clients. See /robots.txt.' );
		exit;
	}

	/**
	 * Record timing for an allowed bot request.
	 */
	public static function record_allowed() {
		if ( self::$bot ) {
			CrawlBrake_Stats::record( self::$bot, 'allowed', self::elapsed_ms() );
		}
	}

	/**
	 * PHP time so far in ms.
	 *
	 * @return int
	 */
	private static function elapsed_ms() {
		$start = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) sanitize_text_field( wp_unslash( $_SERVER['REQUEST_TIME_FLOAT'] ) ) : microtime( true );
		return (int) round( ( microtime( true ) - $start ) * 1000 );
	}
}
