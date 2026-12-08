<?php
/**
 * The one public address: GET /wp-json/alalvera/v1/proof (or ?rest_route=).
 *
 * Our server fetches it to see that the key lives on this site. It is
 * registered only while a link or a live pending connect exists. Only our
 * server's asks are answered: each carries a tag made with the link's proof key
 * (decision L11); everything else gets the same plain 404. It sends no data
 * and signs only a text that starts with its own prefix, so the signature can
 * never be a request signature.
 *
 * @package Alalvera_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Alalvera_WC_Proof {

	const NAMESPACE_NAME = 'alalvera/v1';
	const ROUTE          = '/proof';
	// A challenge may be at most 10 minutes old, and 5 minutes ahead of this clock: a store whose
	// clock is a little slow must still be provable, as its signed requests are (review 2, R2-L3).
	const MAX_AGE   = 600;
	const MAX_AHEAD = 300;
	// Challenges remembered so a repeat is refused: every one still inside the window, at most this many.
	const ASKS_KEPT = 200;

	/**
	 * Register the route hook.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the route only when there is a link or a connect that has not
	 * expired.
	 */
	public static function register() {
		if ( ! Alalvera_WC_Options::connected() && ! Alalvera_WC_Options::pending_live() ) {
			return;
		}
		register_rest_route(
			self::NAMESPACE_NAME,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'answer' ),
				// Public on purpose: the server cannot sign in. Every check is inside answer(), so
				// that every failure is the same plain 404 (a REST argument check would answer 400).
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * A challenge or run id: 1 to 128 url-safe characters.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function valid_token( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $value );
	}

	/**
	 * A challenge: <unix seconds>.<22 base64url characters>.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function valid_challenge( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[1-9][0-9]{0,11}\.[A-Za-z0-9_-]{22}$/', $value );
	}

	/**
	 * Answer the proof request. The order is the contract (L11): the tag first,
	 * then the challenge's age; only then the throttle, the signature and the
	 * wake. Every failure is the same 404, with no write and no wake, so a
	 * stranger learns nothing, not even whether the store is linked.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function answer( $request ) {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		$challenge = $request->get_param( 'c' );
		$tag       = $request->get_param( 't' );
		$run       = $request->get_param( 'run' );
		if ( ! self::valid_challenge( $challenge ) || ! is_string( $tag ) || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $tag ) ) {
			return self::not_found();
		}
		if ( null !== $run && ( ! self::valid_token( $run ) ) ) {
			return self::not_found();
		}
		$run_text = null === $run ? '-' : $run;
		if ( ! Alalvera_WC_Options::connected() ) {
			return self::not_found();
		}
		$link = Alalvera_WC_Options::get_array( Alalvera_WC_Options::LINK );
		// A copy of the site (another address) must not vouch for the original.
		if ( '' !== Alalvera_WC_Client::link_problem() || empty( $link['integration_id'] ) || empty( $link['site_url'] ) || empty( $link['proof_sealed'] ) ) {
			return self::not_found();
		}
		$proof_key = Alalvera_WC_Keys::unseal( (string) $link['proof_sealed'] );
		if ( 32 !== strlen( $proof_key ) ) {
			return self::not_found();
		}
		$expected = Alalvera_WC_Keys::ask_tag( $proof_key, (string) $link['integration_id'], $challenge, $run_text );
		if ( ! hash_equals( $expected, $tag ) ) {
			return self::not_found();
		}
		$age = time() - (int) strtok( $challenge, '.' );
		if ( $age > self::MAX_AGE || $age < -self::MAX_AHEAD ) {
			return self::not_found();
		}
		// A valid ask is answered once. The tag sits in the address, so it can reach an access log;
		// a repeat of it is a plain 404, like any other ask that is not ours (review 2, R2-L2).
		$asks = self::recent_asks();
		if ( isset( $asks[ $challenge ] ) ) {
			return self::not_found();
		}
		// A light throttle, after the tag: one answer a second. The server asks at most every 3 seconds.
		$last = (int) get_option( Alalvera_WC_Options::PROOF_AT, 0 );
		if ( $last > 0 && time() - $last < 1 ) {
			return self::response( array( 'error' => 'slow_down' ), 429 );
		}
		Alalvera_WC_Options::put( Alalvera_WC_Options::PROOF_AT, time() );
		$asks[ $challenge ] = time();
		if ( count( $asks ) > self::ASKS_KEPT ) {
			asort( $asks );
			$asks = array_slice( $asks, -self::ASKS_KEPT, null, true );
		}
		Alalvera_WC_Options::put( Alalvera_WC_Options::ASKS, $asks );

		$known = '-';
		if ( null !== $run ) {
			$state  = Alalvera_WC_Options::get_array( Alalvera_WC_Options::STATE );
			$recent = isset( $state['recent_runs'] ) && is_array( $state['recent_runs'] ) ? $state['recent_runs'] : array();
			$known  = isset( $recent[ $run ] ) ? 'known' : 'unknown';
		}
		$secret = Alalvera_WC_Keys::unseal( isset( $link['sealed'] ) ? $link['sealed'] : '' );
		$text   = Alalvera_WC_Keys::proof_string( (string) $link['integration_id'], (string) $link['site_url'], $challenge, $run_text, $known );
		$sig    = Alalvera_WC_Keys::sign( $text, $secret );
		if ( '' === $sig ) {
			return self::not_found();
		}
		// Wake a quiet store (at most once in 15 minutes). No data leaves.
		Alalvera_WC_Sync::wake_if_idle();
		return self::response(
			array(
				'key_id'    => (string) $link['key_id'],
				'signature' => $sig,
			),
			200
		);
	}

	/**
	 * The challenges answered inside the window, challenge => when. Older ones are dropped:
	 * their asks are refused by age anyway.
	 *
	 * @return array<string,int>
	 */
	private static function recent_asks() {
		$asks = Alalvera_WC_Options::get_array( Alalvera_WC_Options::ASKS );
		$keep = array();
		foreach ( $asks as $challenge => $at ) {
			if ( is_string( $challenge ) && is_int( $at ) && time() - $at <= self::MAX_AGE + self::MAX_AHEAD ) {
				$keep[ $challenge ] = $at;
			}
		}
		return $keep;
	}

	/**
	 * A plain 404 that says nothing.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'alalvera_not_found', '', array( 'status' => 404 ) );
	}

	/**
	 * A response that no cache may keep.
	 *
	 * @param array $data   Data.
	 * @param int   $status Status.
	 * @return WP_REST_Response
	 */
	private static function response( array $data, $status ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
