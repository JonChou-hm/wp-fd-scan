<?php
/**
 * REST endpoints for the IndexNow panel.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO\Rest;

use UPGeoSEO\IndexNow\Eligibility;
use UPGeoSEO\IndexNow\Key;
use UPGeoSEO\IndexNow\Log;
use UPGeoSEO\IndexNow\Queue;
use UPGeoSEO\IndexNow\Result;
use UPGeoSEO\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under upgeoseo/v1/indexnow: status, verify-key, key, submit and flush. Each one requires manage_options;
 * api-fetch sends the REST nonce.
 */
final class IndexNowController {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'upgeoseo/v1';

	/**
	 * Posts read per query when collecting every published post.
	 */
	const PAGE_SIZE = 500;

	/**
	 * Registers the routes. Runs on rest_api_init.
	 */
	public static function register(): void {
		$routes = array(
			'/indexnow/status'     => array( WP_REST_Server::READABLE, 'status' ),
			'/indexnow/verify-key' => array( WP_REST_Server::CREATABLE, 'verify_key' ),
			'/indexnow/key'        => array( WP_REST_Server::CREATABLE, 'new_key' ),
			'/indexnow/flush'      => array( WP_REST_Server::CREATABLE, 'flush' ),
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
			'/indexnow/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'submit' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'urls' => array(
						'type'    => 'array',
						'items'   => array(
							'type'   => 'string',
							'format' => 'uri',
						),
						'default' => array(),
					),
					'all'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Only administrators.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Everything the panel shows.
	 */
	public static function status(): WP_REST_Response {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[] = array(
					'name'  => $type->name,
					'label' => $type->labels->name,
				);
			}
		}
		$next = wp_next_scheduled( Queue::EVENT );
		return new WP_REST_Response(
			array(
				'opted_in'    => Settings::get()['indexnow_enabled'],
				'site_public' => '1' === (string) get_option( 'blog_public', '1' ),
				'key'         => Key::get(),
				'key_url'     => Key::url(),
				'queue'       => count( Queue::all() ),
				'next_flush'  => false === $next ? null : (int) $next,
				'post_types'  => $types,
				'log'         => array_slice( Log::entries(), 0, 50 ),
			)
		);
	}

	/**
	 * Fetches the key file from this server, the way a search engine would, and compares it with the key.
	 */
	public static function verify_key(): WP_REST_Response {
		$url      = Key::url();
		$key      = Key::get();
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
			)
		);
		if ( is_wp_error( $response ) ) {
			/* translators: 1: key file URL, 2: error message. */
			return self::verdict( false, $url, sprintf( __( 'Could not fetch %1$s: %2$s', 'upgeoseo' ), $url, $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return self::verdict(
				false,
				$url,
				/* translators: 1: key file URL, 2: HTTP status code. */
				sprintf( __( '%1$s answered HTTP %2$d instead of the key. Save the permalinks once (Settings → Permalinks), and check that no security rule blocks .txt URLs.', 'upgeoseo' ), $url, $code )
			);
		}
		if ( trim( (string) wp_remote_retrieve_body( $response ) ) !== $key ) {
			/* translators: %s: key file URL. */
			return self::verdict( false, $url, sprintf( __( '%s answered with something other than the key. A static file or a page cache may be in the way.', 'upgeoseo' ), $url ) );
		}
		/* translators: %s: key file URL. */
		return self::verdict( true, $url, sprintf( __( 'The key file at %s is reachable and correct.', 'upgeoseo' ), $url ) );
	}

	/**
	 * Replaces the key.
	 */
	public static function new_key(): WP_REST_Response {
		$key = Key::regenerate();
		return new WP_REST_Response(
			array(
				'key'     => $key,
				'key_url' => Key::url(),
			)
		);
	}

	/**
	 * Submits given URLs, or every published post, now.
	 *
	 * @param WP_REST_Request $request Request with `urls` and `all`.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function submit( WP_REST_Request $request ) {
		if ( ! Eligibility::enabled() ) {
			return new WP_Error(
				'upgeoseo_indexnow_disabled',
				__( 'IndexNow is off, or the site asks search engines not to index it (Settings → Reading).', 'upgeoseo' ),
				array( 'status' => 409 )
			);
		}
		$urls = $request['all'] ? self::all_published() : array();
		foreach ( (array) $request['urls'] as $url ) {
			$urls[ (string) $url ] = 0;
		}
		$queued = Queue::add( $urls );
		return new WP_REST_Response(
			array(
				'queued'  => $queued,
				'results' => array_map( array( self::class, 'result_to_array' ), Queue::flush() ),
			)
		);
	}

	/**
	 * Sends the queue now.
	 */
	public static function flush(): WP_REST_Response {
		return new WP_REST_Response( array( 'results' => array_map( array( self::class, 'result_to_array' ), Queue::flush() ) ) );
	}

	/**
	 * Every published, indexable post of the enabled post types: permalink => post ID. Reads 500 posts per query,
	 * with their meta and terms primed, so the noindex checks and the permalinks add no query per post.
	 *
	 * @return array<string, int>
	 */
	public static function all_published(): array {
		$urls = array();
		$page = 1;
		do {
			$posts = get_posts(
				array(
					'post_type'      => Eligibility::post_types(),
					'post_status'    => 'publish',
					'has_password'   => false,
					'posts_per_page' => self::PAGE_SIZE,
					'paged'          => $page,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
			foreach ( $posts as $post ) {
				if ( Eligibility::post_is_indexable( $post ) ) {
					$urls[ (string) get_permalink( $post ) ] = $post->ID;
				}
			}
			$full = self::PAGE_SIZE === count( $posts );
			++$page;
		} while ( $full );
		return $urls;
	}

	/**
	 * A result as the panel shows it.
	 *
	 * @param Result $result The result.
	 * @return array<string, mixed>
	 */
	public static function result_to_array( Result $result ): array {
		return array(
			'status'  => $result->status,
			'ok'      => $result->ok(),
			'count'   => $result->count,
			'message' => $result->message,
		);
	}

	/**
	 * A key-check answer.
	 *
	 * @param bool   $ok      Whether the key file is right.
	 * @param string $url     The key file URL.
	 * @param string $message What was found.
	 */
	private static function verdict( bool $ok, string $url, string $message ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'ok'      => $ok,
				'url'     => $url,
				'message' => $message,
			)
		);
	}
}
