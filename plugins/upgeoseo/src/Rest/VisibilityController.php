<?php
/**
 * REST routes for AI visibility.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Rest;

use UPGeoSEO\Google\Api;
use UPGeoSEO\Google\Connection;
use UPGeoSEO\Google\Plans;
use UPGeoSEO\Google\Sync;
use UPGeoSEO\Visibility\Store;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under upgeoseo/v1/visibility. GET visibility reads the cache only; snapshot and runs/{id} reach the backend,
 * because an administrator asked for them. Each requires manage_options.
 */
final class VisibilityController {

	/**
	 * Registers the routes. Runs on rest_api_init.
	 */
	public static function register(): void {
		register_rest_route(
			GoogleController::NAMESPACE,
			'/visibility',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => array( GoogleController::class, 'can_manage' ),
			)
		);
		register_rest_route(
			GoogleController::NAMESPACE,
			'/visibility/snapshot',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'snapshot' ),
				'permission_callback' => array( GoogleController::class, 'can_manage' ),
				'args'                => array(
					'force' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			GoogleController::NAMESPACE,
			'/visibility/runs/(?P<id>[A-Za-z0-9_-]{1,64})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'run' ),
				'permission_callback' => array( GoogleController::class, 'can_manage' ),
			)
		);
	}

	/**
	 * The cached run and history, the plan's visibility limits and the next dates. No request to the backend.
	 */
	public static function status(): WP_REST_Response {
		$site  = Sync::cache()['site'];
		$cache = Store::get();
		return new WP_REST_Response(
			array(
				'connected'   => Connection::is_usable(),
				'available'   => isset( $site['visibility'] ),
				'plan'        => Plans::normalize( $site['plan'] ?? '' ),
				'limits'      => array_intersect_key(
					isset( $site['plan_limits'] ) && is_array( $site['plan_limits'] ) ? $site['plan_limits'] : array(),
					array_flip( array( 'visibility', 'visibility_prompts', 'visibility_engines', 'visibility_snapshots_per_30d', 'competitors' ) )
				),
				'upgrade_url' => (string) ( $site['upgrade_url'] ?? '' ),
				'next'        => isset( $site['visibility'] ) && is_array( $site['visibility'] ) ? $site['visibility'] : array(),
				'run'         => $cache['run'],
				'history'     => $cache['history'],
			)
		);
	}

	/**
	 * Asks for a snapshot. A cached run is stored and returned; a queued run returns its ID for polling.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function snapshot( WP_REST_Request $request ) {
		$result = Api::visibility_snapshot( (bool) $request->get_param( 'force' ) );
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}
		$run = Store::run( $result['body'] );
		if ( null === $run ) {
			return new WP_Error( 'upgeoseo_api_bad_answer', __( 'UPGeoSEO answered without a run.', 'upgeoseo' ), array( 'status' => 502 ) );
		}
		$stored = Store::save_run( $result['body'] );
		return new WP_REST_Response( array( 'run' => null !== $stored ? $stored : $run ) );
	}

	/**
	 * One run: polled by the tab until it finishes, then stored.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function run( WP_REST_Request $request ) {
		$result = Api::visibility_run( (string) $request->get_param( 'id' ) );
		if ( is_wp_error( $result ) ) {
			return self::error( $result );
		}
		$run = Store::run( $result['body'] );
		if ( null === $run ) {
			return new WP_Error( 'upgeoseo_api_bad_answer', __( 'UPGeoSEO answered without a run.', 'upgeoseo' ), array( 'status' => 502 ) );
		}
		$stored = Store::save_run( $result['body'] );
		return new WP_REST_Response( array( 'run' => null !== $stored ? $stored : $run ) );
	}

	/**
	 * An API error as a REST error: the backend's code, message, HTTP status and details.
	 *
	 * @param WP_Error $error Error from Api.
	 */
	private static function error( WP_Error $error ): WP_Error {
		$status = Api::error_status( $error );
		return new WP_Error(
			$error->get_error_code(),
			$error->get_error_message(),
			array(
				'status'  => $status >= 400 && $status < 600 ? $status : 502,
				'details' => Api::error_details( $error ),
			)
		);
	}
}
