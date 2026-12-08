<?php
/**
 * Keeps the adacomply/v1 routes reachable when a plugin restricts the REST API.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Our routes do not need a logged-in user: each request is HMAC-signed, and
 * the health check shows only version numbers. A plugin that blocks the REST
 * API for visitors would stop every delivery. Where the blocking plugin has a
 * documented filter, it is used for adacomply/v1 only; every other route stays
 * as that plugin decides.
 */
final class ADAComply_Rest_Access {

	/**
	 * Hook the allow filters.
	 */
	public static function init() {
		// Disable REST API (wordpress.org/plugins/disable-json-api), filter documented
		// in its source as "allow override via filter". Read during rest_authentication_errors.
		add_filter( 'dra_allow_rest_api', array( __CLASS__, 'allow_our_routes' ) );
	}

	/**
	 * Filter callback: true for our routes, the given value for every other route.
	 *
	 * @param bool $allow Current value.
	 * @return bool
	 */
	public static function allow_our_routes( $allow ) {
		return $allow || self::is_our_route();
	}

	/**
	 * Whether the current REST request is for adacomply/v1.
	 *
	 * @return bool
	 */
	public static function is_our_route() {
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		$route = '/' . ltrim( $route, '/' );
		return '/' . ADAComply_Rest_Routes::NAMESPACE_V1 === untrailingslashit( $route )
			|| 0 === strpos( $route, '/' . ADAComply_Rest_Routes::NAMESPACE_V1 . '/' );
	}

	/**
	 * Active plugins known to block or limit the REST API for visitors.
	 *
	 * @return string[] Plugin names.
	 */
	public static function known_blockers() {
		$checks = array(
			'Disable REST API'    => class_exists( 'Disable_REST_API' ),
			'Wordfence'           => defined( 'WORDFENCE_VERSION' ),
			'Solid Security'      => class_exists( 'ITSEC_Core' ),
			'All-In-One Security' => class_exists( 'AIO_WP_Security' ),
		);
		return array_keys( array_filter( $checks ) );
	}
}
