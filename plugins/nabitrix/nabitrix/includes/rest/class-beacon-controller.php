<?php
/**
 * Public referral beacon endpoint.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Rest;

use Nabitrix\Cache_Detector;
use Nabitrix\Hit_Repository;
use Nabitrix\Path_Normalizer;
use Nabitrix\Referrer_Registry;
use Nabitrix\Request_Guard;
use Nabitrix\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * POST /nabitrix/v1/beacon: counts one AI referral reported by the front-end script on a cached page.
 *
 * This route is public on purpose. A cached page cannot carry a valid nonce, and the visitor has no account.
 * It is hardened instead: the source must be in the referrer registry, the path is reduced to a clean
 * path without query, calls are capped by a site-wide rate limit, the daily new-row cap applies, and
 * every outcome is the same empty 204 so the endpoint tells a caller nothing. Nothing is stored about the
 * caller. The numbers can still be inflated by someone who posts to it, which is why they are labelled
 * `beacon` and shown as unverified.
 */
final class Beacon_Controller {

	/**
	 * Route namespace.
	 */
	const REST_NAMESPACE = 'nabitrix/v1';

	/**
	 * Default for the `nabitrix_beacon_rate_limit` filter: accepted beacons per minute, site-wide.
	 */
	const DEFAULT_RATE_LIMIT = 60;

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/beacon',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				// Public by design, see the class comment.
				'permission_callback' => '__return_true',
				// No `args` schema on purpose: WordPress would answer a bad value with a 400 that explains
				// what was wrong. handle() checks the types itself so that every outcome is the same 204.
			)
		);
	}

	/**
	 * Validates and counts one beacon. Always answers 204.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$response = new \WP_REST_Response( null, 204 );

		$settings = Settings::get();
		if ( 'beacon' !== Cache_Detector::effective_referral_mode( $settings ) ) {
			return $response;
		}

		$source = $request->get_param( 'source' );
		$path   = $request->get_param( 'path' );
		if ( ! is_string( $source ) || ! is_string( $path ) || ! isset( Referrer_Registry::all()[ $source ] ) ) {
			return $response;
		}

		$path  = Path_Normalizer::normalize( esc_url_raw( $path ) );
		$guard = new Request_Guard( (array) $settings['excluded_paths'] );
		if ( $guard->is_excluded_path( $path ) || ! $this->within_rate_limit() ) {
			return $response;
		}

		( new Hit_Repository() )->increment_referral( $source, 'beacon', $path );

		return $response;
	}

	/**
	 * Fixed-window, site-wide limiter. Counts this call and says whether it is still under the limit.
	 * Not atomic, so a burst can overshoot slightly; that is acceptable for a soft abuse limit.
	 *
	 * @return bool
	 */
	private function within_rate_limit() {
		/**
		 * Filters how many beacons are accepted per minute, site-wide.
		 *
		 * @param int $limit Default 60.
		 */
		$limit = (int) apply_filters( 'nabitrix_beacon_rate_limit', self::DEFAULT_RATE_LIMIT );
		$key   = 'nabitrix_beacon_' . (int) floor( time() / MINUTE_IN_SECONDS );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}
}
