<?php
/**
 * Qdrant Client.
 *
 * @package CreatorAssistantHub
 */

namespace CreatorAssistantHub\Clients;

use CreatorAssistantHub\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Qdrant_Client class provides methods to interact with a Qdrant vector database.
 * It supports operations such as querying, adding, deleting, and managing collections and points.
 *
 * All requests are made via the WordPress HTTP API (wp_remote_request) so they respect
 * proxy settings, SSL configuration, host-level timeouts, WP_HTTP_BLOCK_EXTERNAL and the
 * pre_http_request filter — mirroring OpenAi_Client. No third-party HTTP library is bundled.
 */
class Qdrant_Client {
	/**
	 * The API endpoint URL.
	 *
	 * @var string|null $endpoint The API endpoint URL.
	 */
	private static ?string $endpoint = null;
	/**
	 * The API key used for authentication.
	 *
	 * @var string|null $api_key The API key used for authentication.
	 */
	private static ?string $api_key = null;

	/**
	 * Initializes the client with the provided API key and endpoint.
	 *
	 * @param string $api_key The API key used for authentication.
	 * @param string $endpoint The API endpoint URL.
	 *
	 * @return void
	 */
	public static function init( string $api_key, string $endpoint ) {
		// Trim any trailing slash so it can be concatenated with paths that start with "/".
		self::$endpoint = rtrim( $endpoint, '/' );
		self::$api_key  = $api_key;
	}

	/**
	 * Sends a request to the Qdrant API and returns the decoded JSON response.
	 *
	 * Thin transport layer built on wp_remote_request. Sets the api-key header,
	 * JSON-encodes the body, and treats any non-2xx status as a failure — replicating
	 * Guzzle's http_errors behaviour, which the previous implementation relied on via
	 * its catch blocks. An explicit timeout is set because wp_remote_request defaults
	 * to 5 seconds, which is too short for large upserts.
	 *
	 * @param string     $method  HTTP method (GET, POST, PUT, DELETE).
	 * @param string     $path    Relative API path beginning with "/" (e.g. "/cluster").
	 * @param array|null $body    Optional request body, JSON-encoded when provided.
	 * @param int        $timeout Request timeout in seconds. Defaults to 30.
	 *
	 * @return array|null Decoded JSON response as an associative array, or null on any error.
	 */
	private static function request( string $method, string $path, ?array $body = null, int $timeout = 30 ): ?array {
		if ( ! self::$endpoint || ! self::$api_key ) {
			return null;
		}

		$args = array(
			'method'  => $method,
			'headers' => array(
				'api-key'      => self::$api_key,
				'Content-Type' => 'application/json',
			),
			'timeout' => $timeout,
		);

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::$endpoint . $path, $args );

		if ( is_wp_error( $response ) ) {
			Plugin::log( '[creator-assistant] Qdrant_Client::request ' . $method . ' ' . $path . ': ' . $response->get_error_message() );

			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			Plugin::log( '[creator-assistant] Qdrant_Client::request ' . $method . ' ' . $path . ' returned HTTP ' . $code );

			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Checks whether the Qdrant cluster is reachable and operational.
	 *
	 * @return bool True if the cluster responds with status "ok", false otherwise.
	 */
	public static function ready(): bool {
		$data = self::request( 'GET', '/cluster', null, 10 );

		return is_array( $data ) && ( $data['status'] ?? '' ) === 'ok';
	}

	/**
	 * Queries points from a specific collection based on provided parameters.
	 *
	 * @param string $collection_name The name of the collection to query.
	 * @param array  $vector The vector used for querying points.
	 * @param int    $limit The maximum number of points to retrieve.
	 * @param bool   $with_payload Whether to include payloads in the query response.
	 * @param array  $filter Optional filters to refine the query results.
	 * @param float  $score_threshold The minimum score threshold for points to be included in the results.
	 *
	 * @return array Returns an array of points matching the query, or an empty array if the query fails or the client is not initialized.
	 */
	public static function query_points( string $collection_name, array $vector, int $limit, bool $with_payload, array $filter = array(), float $score_threshold = 0.2 ): array {
		$query_params = array(
			'query'           => $vector,
			'limit'           => $limit,
			'with_payload'    => $with_payload,
			'score_threshold' => $score_threshold,
		);

		if ( ! empty( $filter ) ) {
			$query_params['filter'] = $filter;
		}

		$data = self::request( 'POST', "/collections/$collection_name/points/query", $query_params );

		return $data['result']['points'] ?? array();
	}

	/**
	 * Queries points using multiple prefetch vectors fused with Reciprocal Rank Fusion (RRF).
	 *
	 * This method implements query fan-out: each vector in $prefetch_vectors is sent as a
	 * separate Qdrant prefetch query, then Qdrant merges the individual result sets using
	 * its native RRF algorithm before applying the final limit and filter. The main query
	 * vector (the original search embedding) is always included as the first prefetch entry.
	 *
	 * Use this method instead of query_points() when the caller has multiple query variants
	 * (e.g. from an LLM rewrite) and wants to improve recall without making N separate
	 * round-trips to Qdrant.
	 *
	 * @param string $collection_name   The name of the collection to query.
	 * @param array  $vector            The primary query vector (original search embedding).
	 * @param array  $prefetch_vectors  Additional variant vectors to include in fan-out.
	 * @param int    $limit             Maximum number of fused points to return.
	 * @param bool   $with_payload      Whether to include payloads in the response.
	 * @param array  $filter            Optional Qdrant filter applied after fusion.
	 * @param float  $score_threshold   Minimum score threshold for returned points.
	 *
	 * @return array Array of fused points, or an empty array on failure.
	 */
	public static function query_points_with_prefetch( string $collection_name, array $vector, array $prefetch_vectors, int $limit, bool $with_payload, array $filter = array(), float $score_threshold = 0.2 ): array {
		// Each prefetch entry requests more candidates than the final limit so RRF
		// has a larger pool to rank. Using limit * 2 balances quality against payload size.
		$prefetch_limit = $limit * 2;

		$prefetch = array(
			array(
				'query' => $vector,
				'limit' => $prefetch_limit,
			),
		);

		foreach ( $prefetch_vectors as $variant_vector ) {
			$prefetch[] = array(
				'query' => $variant_vector,
				'limit' => $prefetch_limit,
			);
		}

		$query_params = array(
			'prefetch'        => $prefetch,
			'query'           => array( 'fusion' => 'rrf' ),
			'limit'           => $limit,
			'with_payload'    => $with_payload,
			'score_threshold' => $score_threshold,
		);

		if ( ! empty( $filter ) ) {
			$query_params['filter'] = $filter;
		}

		$data = self::request( 'POST', "/collections/$collection_name/points/query", $query_params );

		return $data['result']['points'] ?? array();
	}

	/**
	 * Runs several independent single-vector searches against the same
	 * collection in one HTTP round trip, via Qdrant's batch search endpoint
	 * (never used elsewhere in this codebase — query_points_with_prefetch()
	 * looks similar but fuses multiple vectors into ONE result set via RRF,
	 * which is the wrong shape when the caller needs each vector's own
	 * best-match score kept separate, e.g. checking many candidate queries
	 * against an existing-content collection one-for-one).
	 *
	 * All searches share the same limit/with_payload/filter/score_threshold
	 * — only the query vector varies per search. Add per-search overrides
	 * as separate parameters if a caller ever needs them; every caller so
	 * far wants the same search shape repeated for many vectors.
	 *
	 * @param string $collection_name The name of the collection to query.
	 * @param array  $vectors         Query vectors, any array keys (preserved
	 *                                in the result — a caller keying by e.g.
	 *                                a query id does not need to remap
	 *                                anything).
	 * @param int    $limit           Maximum points to return per search.
	 * @param bool   $with_payload    Whether to include payloads in each result.
	 * @param array  $filter          Optional Qdrant filter applied to every search.
	 * @param float  $score_threshold Minimum score threshold, applied to every search.
	 *
	 * @return array<int|string, array> Points per vector, keyed like $vectors.
	 *                                   A key is absent only when the whole
	 *                                   batch request failed (empty $vectors
	 *                                   also returns an empty array); a
	 *                                   search that legitimately found
	 *                                   nothing keeps its key with an empty
	 *                                   points array, same as query_points().
	 */
	public static function query_points_batch( string $collection_name, array $vectors, int $limit, bool $with_payload, array $filter = array(), float $score_threshold = 0.2 ): array {
		if ( empty( $vectors ) ) {
			return array();
		}

		$searches = array();

		foreach ( $vectors as $vector ) {
			$search = array(
				'query'           => $vector,
				'limit'           => $limit,
				'with_payload'    => $with_payload,
				'score_threshold' => $score_threshold,
			);

			if ( ! empty( $filter ) ) {
				$search['filter'] = $filter;
			}

			$searches[] = $search;
		}

		$data = self::request( 'POST', "/collections/$collection_name/points/query/batch", array( 'searches' => $searches ) );

		if ( ! isset( $data['result'] ) || ! is_array( $data['result'] ) ) {
			return array();
		}

		// Qdrant's batch response is a plain array of results, in the same
		// order as $searches — zip it back onto $vectors' own keys.
		$vector_keys = array_keys( $vectors );
		$results     = array();

		foreach ( $data['result'] as $position => $result ) {
			$key = $vector_keys[ $position ] ?? null;

			if ( null === $key ) {
				continue;
			}

			$results[ $key ] = $result['points'] ?? array();
		}

		return $results;
	}

	/**
	 * Scrolls through all points in a collection, page by page. Qdrant paginates
	 * with an opaque cursor (next_page_offset), not a numeric page number: there is
	 * no way to jump directly to "page 50" without having scrolled through the
	 * previous ones first. Callers that need every point in a collection call this
	 * repeatedly, passing the previous response's next_page_offset back in as
	 * $offset, until it comes back null.
	 *
	 * @param string          $collection_name The collection to scroll.
	 * @param int             $limit           Maximum points to return in this page.
	 * @param int|string|null $offset          The next_page_offset from the previous call, or null for the first page.
	 * @param array           $filter          Optional. Qdrant filter; every field it uses needs a payload index. Default none.
	 * @param bool            $with_vector     Optional. Whether to return the vectors. Default true.
	 *
	 * @return array{points: array, next_page_offset: mixed} points defaults to an empty array and next_page_offset to null on any failure.
	 */
	public static function scroll_points( string $collection_name, int $limit, $offset = null, array $filter = array(), bool $with_vector = true ): array {
		$body = array(
			'limit'        => $limit,
			'with_payload' => true,
			// Qdrant's REST field is "with_vector" (singular) - not to be
			// confused with the Python qdrant-client SDK's scroll(with_vectors=...)
			// *method parameter*, which is plural and easy to copy by mistake.
			// Without this, the clustering job (Plan B) would receive points
			// with no embedding vector to cluster on.
			'with_vector'  => $with_vector,
		);

		if ( null !== $offset ) {
			$body['offset'] = $offset;
		}

		if ( ! empty( $filter ) ) {
			$body['filter'] = $filter;
		}

		$data = self::request( 'POST', "/collections/$collection_name/points/scroll", $body );

		return array(
			'points'           => $data['result']['points'] ?? array(),
			'next_page_offset' => $data['result']['next_page_offset'] ?? null,
		);
	}

	/**
	 * Inserts or updates a point in the specified collection.
	 *
	 * @param string   $collection_name The name of the collection where the point should be upserted.
	 * @param int|null $id The unique identifier for the point. If null, a new UUID will be generated.
	 * @param array    $vector The vector data associated with the point.
	 * @param array    $payload Additional data to store with the point.
	 *
	 * @return bool Returns true if the operation was successful, false otherwise.
	 */
	public static function upsert_point( string $collection_name, ?int $id, array $vector, array $payload ): bool {
		return self::upsert_points( $collection_name, array( self::create_point( $id, $vector, $payload ) ) );
	}

	/**
	 * Builds a Qdrant point structure ready for upsert.
	 *
	 * @param int|null $id      Numeric point ID, or null to auto-generate a UUID.
	 * @param array    $vector  The embedding vector.
	 * @param array    $payload Arbitrary metadata to attach to the point.
	 *
	 * @return array The structured point data.
	 */
	public static function create_point( ?int $id, array $vector, array $payload ): array {
		return array(
			'id'      => null !== $id ? $id : wp_generate_uuid4(),
			'vector'  => $vector,
			'payload' => $payload,
		);
	}

	/**
	 * Inserts or updates multiple points in the specified collection.
	 *
	 * @param string $collection_name The name of the target collection.
	 * @param array  $points          Array of point structures (from create_point()).
	 * @param bool   $wait            When true, Qdrant applies the operation before responding
	 *                                (?wait=true), guaranteeing read-after-write consistency.
	 *                                Defaults to false to preserve the fast, asynchronous behaviour.
	 *
	 * @return bool True if the upsert was acknowledged as successful, false otherwise.
	 */
	public static function upsert_points( string $collection_name, array $points, bool $wait = false ): bool {
		$path = '/collections/' . $collection_name . '/points';
		if ( $wait ) {
			$path .= '?wait=true';
		}

		$data = self::request( 'PUT', $path, array( 'points' => $points ) );

		return is_array( $data ) && 'ok' === ( $data['status'] ?? '' );
	}

	/**
	 * Merges a payload into several existing points, without touching their
	 * vector - Qdrant's dedicated "Set payload" endpoint, cheaper than
	 * upsert_points() for a caller that only wants to update a field (e.g. a
	 * "last seen" timestamp) on points that already exist and whose vector
	 * isn't changing: the vector never has to be re-sent. Qdrant merges the
	 * given keys into each point's existing payload; keys not mentioned here
	 * are left untouched.
	 *
	 * @param string $collection_name The name of the collection to update.
	 * @param array  $ids             Point IDs to update.
	 * @param array  $payload         Payload keys/values to merge into each point.
	 *
	 * @return bool True if the update was acknowledged as successful, false otherwise.
	 */
	public static function set_points_payload( string $collection_name, array $ids, array $payload ): bool {
		if ( empty( $ids ) ) {
			return false;
		}

		$data = self::request(
			'POST',
			"/collections/$collection_name/points/payload",
			array(
				'payload' => $payload,
				'points'  => $ids,
			)
		);

		return is_array( $data ) && 'ok' === ( $data['status'] ?? '' );
	}

	/**
	 * Deletes a specific point from the specified collection.
	 *
	 * @param string $collection_name The name of the collection containing the point to delete.
	 * @param mixed  $id The unique identifier of the point to delete.
	 *
	 * @return bool Returns true if the point was successfully deleted, or false otherwise.
	 */
	public static function delete_point( string $collection_name, $id ): bool {
		$data = self::request( 'POST', "/collections/$collection_name/points/delete", array( 'points' => array( $id ) ) );

		return is_array( $data ) && 'ok' === ( $data['status'] ?? '' );
	}

	/**
	 * Deletes points within a collection that match the specified filter.
	 *
	 * @param string $collection_name The name of the collection from which points will be deleted.
	 * @param array  $filter The filter criteria used to identify points for deletion.
	 *
	 * @return bool Returns true if the points were successfully deleted, or false otherwise.
	 */
	public static function delete_points_by_filter( string $collection_name, array $filter ): bool {
		$data = self::request( 'POST', "/collections/$collection_name/points/delete", array( 'filter' => $filter ) );

		return is_array( $data ) && 'ok' === ( $data['status'] ?? '' );
	}

	/**
	 * Retrieves a specific point from a collection by its ID.
	 *
	 * @param string $collection_name The name of the collection to retrieve the point from.
	 * @param mixed  $id The unique identifier of the point to retrieve.
	 *
	 * @return array|null Returns an array containing the point data if found,
	 *                    or null if the client is not initialized or the point does not exist.
	 */
	public static function get_point( string $collection_name, $id ): ?array {
		$data = self::request( 'GET', "/collections/$collection_name/points/$id" );

		return $data['result'] ?? null;
	}

	/**
	 * Retrieves several points from a collection by ID in one HTTP round
	 * trip, via Qdrant's "Retrieve points" endpoint — for a caller that
	 * would otherwise call get_point() once per ID (e.g. checking which of
	 * many already-known IDs exist before deciding what still needs work).
	 *
	 * @param string $collection_name The name of the collection to retrieve from.
	 * @param array  $ids             Point IDs to retrieve.
	 * @param bool   $with_vector     Whether to include each point's vector.
	 *
	 * @return array<string, array> Points keyed by their own ID (cast to
	 *                               string, since a Qdrant ID can be an int
	 *                               or a UUID string). An ID absent from the
	 *                               collection is simply absent from the
	 *                               result — Qdrant does not return a null
	 *                               placeholder for it — and the whole batch
	 *                               failing (or an empty $ids) also returns
	 *                               an empty array.
	 */
	public static function get_points( string $collection_name, array $ids, bool $with_vector = true ): array {
		if ( empty( $ids ) ) {
			return array();
		}

		$data = self::request(
			'POST',
			"/collections/$collection_name/points",
			array(
				'ids'          => $ids,
				'with_payload' => true,
				'with_vector'  => $with_vector,
			)
		);

		if ( ! isset( $data['result'] ) || ! is_array( $data['result'] ) ) {
			return array();
		}

		$points = array();

		foreach ( $data['result'] as $point ) {
			if ( isset( $point['id'] ) ) {
				$points[ (string) $point['id'] ] = $point;
			}
		}

		return $points;
	}

	/**
	 * Deletes a specific collection.
	 *
	 * @param string $collection_name The name of the collection to delete.
	 *
	 * @return bool Returns true if the collection was successfully deleted,
	 *              or false if the deletion failed or the client is not initialized.
	 */
	public static function delete_collection( string $collection_name ): bool {
		$data = self::request( 'DELETE', '/collections/' . $collection_name );

		return (bool) ( $data['result'] ?? false );
	}

	/**
	 * Creates a new collection with the specified name.
	 *
	 * @param string $collection_name The name of the collection to be created.
	 *
	 * @return bool Returns true if the collection was created successfully, or false otherwise.
	 */
	public static function create_collection( string $collection_name ): bool {
		/**
		 * Filters the embedding vector dimension used when creating a Qdrant collection.
		 *
		 * @param int $dimension Default dimension (1536 for text-embedding-3-small).
		 */
		$dimension = (int) apply_filters( 'creator_assistant_hub_embedding_dimension', 1536 );

		$data = self::request(
			'PUT',
			'/collections/' . $collection_name,
			array(
				'vectors' => array(
					'size'     => $dimension,
					'distance' => 'Cosine',
				),
			)
		);

		return (bool) ( $data['result'] ?? false );
	}

	/**
	 * Checks whether a specific collection exists.
	 *
	 * Design decision: three states, not two. A failed request (timeout, 429,
	 * 503, an unreadable body) says nothing about the collection, and a caller
	 * that read it as "missing" would create, drop or forget something on the
	 * strength of a hiccup. Compare with `true`/`false` explicitly: a plain
	 * truthiness check puts "unknown" together with "missing".
	 *
	 * @param string $collection_name The name of the collection to check.
	 *
	 * @return bool|null True if the collection exists; false if Qdrant answered
	 *                   that it does not; null if that is unknown: no credentials
	 *                   (see is_configured()), or a request that failed (network
	 *                   error, non-2xx status, body without the exists flag).
	 */
	public static function collection_exists( string $collection_name ): ?bool {
		$data   = self::request( 'GET', '/collections/' . $collection_name . '/exists' );
		$exists = $data['result']['exists'] ?? null;

		return is_bool( $exists ) ? $exists : null;
	}

	/**
	 * Tells whether the client was given an endpoint and an API key.
	 *
	 * Lets a caller tell "no Qdrant configured" apart from "Qdrant did not
	 * answer" when collection_exists() returns null.
	 *
	 * @return bool True when both credentials are set, false otherwise.
	 */
	public static function is_configured(): bool {
		return self::$endpoint && self::$api_key;
	}

	/**
	 * Creates an index for a specified field in a given collection.
	 *
	 * @param string $collection_name The name of the collection where the index will be created.
	 * @param string $field_name The name of the field for which the index is being created.
	 * @param string $field_type The data type or schema of the field.
	 *
	 * @return bool Returns true if the index creation is successful, otherwise false.
	 */
	public static function create_payload_index( string $collection_name, string $field_name, string $field_type ): bool {
		$data = self::request(
			'PUT',
			"/collections/$collection_name/index",
			array(
				'field_name'   => $field_name,
				'field_schema' => $field_type,
			)
		);

		return is_array( $data ) && 'ok' === ( $data['status'] ?? '' );
	}
}
