<?php
/**
 * REST endpoints for external services (currently: the clustering job used
 * by creator-assistant-planner and creator-assistant-categories). Owns the
 * JWT permission check; beyond that:
 *
 * - GET .../points serves the points of a collection to the job, optionally
 *   restricted by payload fields with match[<field>]=v1,v2.
 * - POST /clusters is a plain dispatcher. It forwards the job's raw output
 *   through two actions and does nothing else with it (no Qdrant reads, no
 *   persistence of its own): creator_assistant_hub_clusters_received once per
 *   top-level cluster, then creator_assistant_hub_cluster_batch_received once
 *   for the whole batch (children and members included).
 *
 * What a cluster means (a label, member queries, a category tree) and whether
 * or how to store it is up to the add-on that listens: the Hub has no
 * consumers of its own for this data, so it has no business owning a table
 * for it.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Utils\Jwt_Verifier;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the clustering endpoints consumed by external services.
 */
final class Cluster_Rest_Controller {

	private const NAMESPACE = 'creator-assistant-hub/v1';
	private const AUDIENCE  = 'creator-assistant-hub';

	/**
	 * External services allowed to call these routes, by name -> PEM public key.
	 * Hardcoded in code, not a DB option: the set of authorized external services
	 * is a code-level decision, not something end users configure at runtime.
	 *
	 * The private key counterpart lives only in AWS Secrets Manager (ECS Secrets
	 * field on the clustering task definition, see creator-assistant-hub/.aws/) —
	 * never in this repository.
	 */
	private const AUTHORIZED_SERVICES = array(
		'clustering-job'            => self::CLUSTERING_JOB_PUBLIC_KEY,
		// Legacy issuer of the same job, from when Planner was its only caller.
		// Kept so the image still deployed on AWS keeps working until it is
		// rebuilt with the new name; remove once no deployed job uses it.
		'planner-clustering-lambda' => self::CLUSTERING_JOB_PUBLIC_KEY,
	);

	/**
	 * Public key of the clustering job, shared by its current and legacy names.
	 */
	private const CLUSTERING_JOB_PUBLIC_KEY = "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAxdX5NYzPKn3jS/eALO+N\n/d1S8Wio/w5Tk5I4Bd4avOnSLGQuyoZFAGP3Mk9MKc4jFbApi0XHvyPAIeXjk7If\nT5C/oG2yHSECVWaEsKhLuK4TxV+vUMnzBoH4s617mA1SsoGw8h8rmFip41QwV4wA\nW2vwSyVe3DXrRpM7u6ACl9qDqFEptv5tW5N+RepDhQdt+QBLP/71D5rtLx1s2tFg\n5+li/kfA5+85n9N8HMQZoZ59xW7+ckIxwP4lTI0adc9Uhiq6GviZcXghrYKAmbHF\ndVb5H8vFkdmeu+slw1MDAL3zEmJTlyqBC/hqQjycze42jxQKFNDq8pTQ+kq4B4Lr\newIDAQAB\n-----END PUBLIC KEY-----\n";

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register the REST routes owned by this controller.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/collections/(?P<collection>[a-zA-Z0-9_-]+)/points',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'handle_get_points' ),
				'permission_callback' => array( self::class, 'check_jwt' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/clusters',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_post_clusters' ),
				'permission_callback' => array( self::class, 'check_jwt' ),
			)
		);
	}

	/**
	 * Permission callback shared by every route: verifies the bearer JWT.
	 *
	 * @param WP_REST_Request $request The incoming request.
	 *
	 * @return bool|WP_Error True if authorized, WP_Error otherwise.
	 */
	public static function check_jwt( WP_REST_Request $request ) {
		$auth_header = $request->get_header( 'authorization' );

		if ( null === $auth_header || 0 !== strpos( $auth_header, 'Bearer ' ) ) {
			return new WP_Error( 'jwt_missing', 'Missing Authorization header.', array( 'status' => 401 ) );
		}

		$token = substr( $auth_header, strlen( 'Bearer ' ) );

		$service_name = Jwt_Verifier::peek_issuer( $token );
		$public_key   = null !== $service_name ? self::authorized_services()[ $service_name ] ?? null : null;

		if ( null === $public_key ) {
			return new WP_Error( 'jwt_unknown_service', 'Unknown or missing issuer.', array( 'status' => 401 ) );
		}

		$payload = Jwt_Verifier::verify( $token, $public_key, $service_name, self::AUDIENCE );

		if ( null !== $payload ) {
			return true;
		}

		return new WP_Error( 'jwt_invalid', 'Invalid or expired token.', array( 'status' => 401 ) );
	}

	/**
	 * The services allowed to call these routes: the hardcoded map, as changed
	 * by the creator_assistant_hub_authorized_cluster_services filter.
	 *
	 * Design decision: a filter rather than an option, so authorizing a service
	 * stays a code-level decision (an add-on that ships its own service, or a
	 * test that needs a known keypair), never something set from the admin.
	 * Whatever the filter returns is checked: a result that is not an array
	 * falls back to the hardcoded map, and an entry that is not
	 * "service name => PEM string" is dropped, so a broken filter costs a 401
	 * rather than a TypeError.
	 *
	 * @return array<string, string> Service name (JWT issuer) => PEM public key.
	 */
	private static function authorized_services(): array {
		/**
		 * Filters the external services allowed to call the clustering routes.
		 *
		 * Each service signs its RS256 JWT with its private key, uses its name as
		 * the `iss` claim and `creator-assistant-hub` as the `aud` claim; the key
		 * listed here verifies the signature.
		 *
		 * Return `array()` to authorize no service. A value that is not an array
		 * is ignored and the hardcoded map stays in force: it never means "none".
		 *
		 * @param array<string, string> $services Service name (JWT issuer) => PEM public key.
		 */
		return self::valid_services( apply_filters( 'creator_assistant_hub_authorized_cluster_services', self::AUTHORIZED_SERVICES ) );
	}

	/**
	 * Keeps the entries of a filtered service map that check_jwt() can use.
	 *
	 * @param mixed $services The filter result: any value another plugin returned.
	 *
	 * @return array<string, string> Service name => non-empty PEM public key; the
	 *                               hardcoded map when $services is not an array.
	 */
	private static function valid_services( $services ): array {
		if ( ! is_array( $services ) ) {
			return self::AUTHORIZED_SERVICES;
		}

		return array_filter(
			$services,
			static function ( $public_key, $service_name ): bool {
				return is_string( $service_name ) && is_string( $public_key ) && '' !== $public_key;
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Handles GET /collections/{collection}/points: scrolls the requested Qdrant
	 * collection and translates its cursor-based pagination into the endpoint's
	 * external contract (cursor/per_page in, next_cursor out), so the caller
	 * never needs to know Qdrant's own next_page_offset shape. The optional
	 * match[<field>]=v1,v2 query params restrict the points to those whose
	 * payload field matches any of the values (see match_filter()).
	 *
	 * @param WP_REST_Request $request The incoming request.
	 *
	 * @return WP_REST_Response The points for this page and the cursor for the next one.
	 */
	public static function handle_get_points( WP_REST_Request $request ): WP_REST_Response {
		$collection = (string) $request->get_url_params()['collection'];
		$per_page   = (int) ( $request->get_query_params()['per_page'] ?? 100 );
		$cursor     = $request->get_query_params()['cursor'] ?? null;
		$filter     = self::match_filter( $request->get_query_params()['match'] ?? null );

		$result = Qdrant_Client::scroll_points( $collection, $per_page, $cursor, $filter );

		return new WP_REST_Response(
			array(
				'points'      => $result['points'],
				'next_cursor' => $result['next_page_offset'],
			)
		);
	}

	/**
	 * Turns the optional match[<field>]=v1,v2 query params into a Qdrant
	 * "must match any" filter, so a caller can cluster a subset of a
	 * collection (Categories reads only the post types that have categories).
	 * Field names are limited to [a-z0-9_] and empty values are dropped: the
	 * caller is an external job, so nothing it sends reaches Qdrant unchecked.
	 * Values are always sent as keyword strings, so a payload field stored as
	 * an integer would match nothing.
	 *
	 * @param mixed $raw_match The raw "match" query param.
	 *
	 * @return array The Qdrant filter, or an empty array for no filter.
	 */
	private static function match_filter( $raw_match ): array {
		if ( ! is_array( $raw_match ) ) {
			return array();
		}

		$must = array();

		foreach ( $raw_match as $field => $values ) {
			if ( ! is_string( $field ) || 1 !== preg_match( '/^[a-z0-9_]+$/', $field ) || ! is_string( $values ) ) {
				continue;
			}

			$values = array_values( array_filter( array_map( 'trim', explode( ',', $values ) ), static fn( string $value ): bool => '' !== $value ) );

			if ( array() !== $values ) {
				$must[] = array(
					'key'   => $field,
					'match' => array( 'any' => $values ),
				);
			}
		}

		return array() === $must ? array() : array( 'must' => $must );
	}

	/**
	 * Handles POST /clusters: fires creator_assistant_hub_clusters_received
	 * once per incoming top-level cluster, forwarding its raw fields
	 * (centroid_point_id, aggregate, core_points) exactly as the clustering job
	 * sent them, then creator_assistant_hub_cluster_batch_received once with
	 * the whole batch (children and members included). No Qdrant reads, no
	 * persistence: deciding what a cluster means and whether to store anything
	 * is up to whichever add-on listens for the hooks (see the class docblock
	 * for why the Hub no longer owns a table for this).
	 *
	 * @param WP_REST_Request $request The incoming request.
	 *
	 * @return WP_REST_Response The number of clusters dispatched.
	 */
	public static function handle_post_clusters( WP_REST_Request $request ): WP_REST_Response {
		$auth_header    = (string) $request->get_header( 'authorization' );
		$token          = substr( $auth_header, strlen( 'Bearer ' ) );
		$source_service = (string) Jwt_Verifier::peek_issuer( $token );

		$body       = $request->get_json_params();
		$collection = (string) ( $body['collection'] ?? '' );
		$clusters   = $body['clusters'] ?? array();

		// Guard against a malformed batch (e.g. invalid JSON, or "clusters" sent
		// as a non-array) before iterating: without this, foreach on a non-array
		// throws an uncaught TypeError, turning a bad request into a fatal error
		// (HTTP 500) instead of a clean 400 response.
		if ( ! is_array( $clusters ) ) {
			return new WP_REST_Response( array( 'error' => 'clusters must be an array' ), 400 );
		}

		foreach ( $clusters as $cluster ) {
			$core_points = is_array( $cluster['core-points'] ?? null ) ? $cluster['core-points'] : array();

			// centroid_point_id is sent explicitly by the clustering job
			// (clustering.py's build_clusters() in flat mode, build_cluster_tree()
			// in tree mode); the core-points[0]
			// fallback only covers a job version deployed before that field
			// existed (a brief window during a coordinated PHP+ECR-image
			// rollout, not an expected steady state).
			$centroid_point_id = (string) ( $cluster['centroid_point_id'] ?? $core_points[0] ?? '' );

			do_action(
				'creator_assistant_hub_clusters_received',
				array(
					'id'                => $cluster['id'] ?? null,
					'collection'        => $collection,
					'source_service'    => $source_service,
					'centroid_point_id' => $centroid_point_id,
					'aggregate'         => $cluster['aggregate'] ?? null,
					'core_points'       => $core_points,
				)
			);
		}

		/**
		 * Fires once per POST /clusters, after the per-cluster
		 * creator_assistant_hub_clusters_received actions, with the whole batch
		 * as the job sent it (children and members included). A consumer that
		 * needs the complete result - the hierarchical tree, or simply "the
		 * batch is over" - listens here instead of collecting single clusters.
		 * Keep the work short: the job waits for this response (120 s timeout).
		 *
		 * @param array $batch {
		 *     @type string $collection     The clustered collection.
		 *     @type string $source_service The JWT issuer that sent the batch.
		 *     @type array  $clusters       The raw top-level clusters.
		 * }
		 */
		do_action(
			'creator_assistant_hub_cluster_batch_received',
			array(
				'collection'     => $collection,
				'source_service' => $source_service,
				'clusters'       => $clusters,
			)
		);

		return new WP_REST_Response( array( 'stored' => count( $clusters ) ) );
	}
}
