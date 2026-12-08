<?php
/**
 * REST routes for Google index status.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Rest;

use UPGeoSEO\Admin\GoogleColumn;
use UPGeoSEO\Google\Connect;
use UPGeoSEO\Google\Connection;
use UPGeoSEO\Google\Inventory;
use UPGeoSEO\Google\Sync;
use UPGeoSEO\IndexNow\Eligibility;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under upgeoseo/v1/google: status, connect, disconnect, sync and problems. Each requires manage_options;
 * api-fetch sends the REST nonce. No response ever carries the site token.
 */
final class GoogleController {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'upgeoseo/v1';

	/**
	 * Problem posts per page.
	 */
	const PER_PAGE = 20;

	/**
	 * Registers the routes. Runs on rest_api_init.
	 */
	public static function register(): void {
		$routes = array(
			'/google/status'     => array( WP_REST_Server::READABLE, 'status' ),
			'/google/connect'    => array( WP_REST_Server::CREATABLE, 'connect' ),
			'/google/disconnect' => array( WP_REST_Server::CREATABLE, 'disconnect' ),
			'/google/sync'       => array( WP_REST_Server::CREATABLE, 'sync' ),
		);
		foreach ( $routes as $route => $spec ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => $spec[0],
					'callback'            => array( self::class, $spec[1] ),
					'permission_callback' => array( self::class, 'can_manage' ),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/google/problems',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'problems' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may use these routes.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The connection (without the token), the cached site summary and events, and the sync's state.
	 */
	public static function status(): WP_REST_Response {
		$cache = Sync::cache();
		$state = Sync::state();
		return new WP_REST_Response(
			array(
				'connection' => Connection::public_view(),
				'site'       => $cache['site'],
				'events'     => array_slice( $cache['events'], 0, 20 ),
				'fetched_at' => $cache['fetched_at'],
				'sync'       => array(
					'last_run'   => $state['last_run'],
					'last_error' => $state['last_error'],
					'retry_at'   => $state['retry_at'],
				),
				'queue'      => count( Inventory::queue() ),
				'full_push'  => (int) get_option( Inventory::FULL_PUSH_OPTION, -1 ) >= 0,
			)
		);
	}

	/**
	 * Starts connecting: the connect URL for the browser.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function connect() {
		$url = Connect::start();
		if ( is_wp_error( $url ) ) {
			return new WP_Error( $url->get_error_code(), $url->get_error_message(), array( 'status' => 502 ) );
		}
		return new WP_REST_Response( array( 'connect_url' => $url ) );
	}

	/**
	 * Disconnects, then reports the outcome and the new status.
	 */
	public static function disconnect(): WP_REST_Response {
		$outcome = Connect::disconnect();
		$status  = self::status()->get_data();
		return new WP_REST_Response( array_merge( $status, array( 'disconnect' => $outcome ) ) );
	}

	/**
	 * Runs a sync now, then reports its outcome and the new status.
	 */
	public static function sync(): WP_REST_Response {
		$outcome = Sync::run();
		$status  = self::status()->get_data();
		return new WP_REST_Response( array_merge( $status, array( 'result' => $outcome ) ) );
	}

	/**
	 * Posts with open issues, newest inspection first, one page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function problems( WP_REST_Request $request ): WP_REST_Response {
		$query = new WP_Query(
			array(
				'post_type'      => Eligibility::post_types(),
				'post_status'    => 'publish',
				'meta_key'       => Sync::ISSUES_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only posts with open issues carry this key.
				'orderby'        => 'meta_value',
				'order'          => 'DESC',
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, (int) $request->get_param( 'page' ) ),
			)
		);
		$items = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$status  = get_post_meta( $post->ID, Sync::META, true );
			$status  = is_array( $status ) ? $status : array();
			$issues  = isset( $status['issues'] ) && is_array( $status['issues'] ) ? $status['issues'] : array();
			$items[] = array(
				'id'             => $post->ID,
				'title'          => get_the_title( $post ),
				'url'            => (string) get_permalink( $post ),
				'edit_url'       => (string) get_edit_post_link( $post->ID, 'raw' ),
				'verdict'        => isset( $status['verdict'] ) ? (string) $status['verdict'] : 'unknown',
				'verdict_label'  => GoogleColumn::verdict_label( isset( $status['verdict'] ) ? (string) $status['verdict'] : '' ),
				'coverage_state' => isset( $status['coverage_state'] ) ? (string) $status['coverage_state'] : '',
				'issues'         => array_map(
					static function ( $issue ) {
						return array(
							'type'  => (string) $issue,
							'label' => GoogleColumn::issue_label( (string) $issue ),
						);
					},
					$issues
				),
				'inspected_at'   => isset( $status['inspected_at'] ) ? (string) $status['inspected_at'] : '',
			);
		}
		return new WP_REST_Response(
			array(
				'items' => $items,
				'total' => (int) $query->found_posts,
				'pages' => (int) $query->max_num_pages,
			)
		);
	}
}
