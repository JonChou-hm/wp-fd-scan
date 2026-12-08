<?php
/**
 * Post Chunk.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features\Post_Vectorizer;

use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Post_Vectorizer;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Collection_Names;
use CreatorAssistantHub\Utils\Document;
use CreatorAssistantHub\Utils\Embedding;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vectorizer strategy that splits post content into word-level chunks and
 * stores each chunk as a separate Qdrant point for fine-grained retrieval.
 *
 * Design decision: this class refers to its own collection through
 * static::get_collection_name() instead of self::LOGICAL_NAME so add-ons can
 * subclass it for a collection of their own (see creator-assistant-knowledge).
 * With self:: the constant resolves at compile time on this class and a
 * subclass would keep reading and writing post_chunk. The only deliberate
 * exception is get_collection_name() itself, where self:: prevents an infinite
 * recursion.
 */
class Post_Chunk extends Post_Abstract {
	/**
	 * Collection name without the plugin prefix or the install's identifier;
	 * get_collection_name() builds the real one (see Collection_Names).
	 */
	const LOGICAL_NAME = 'hub_post_chunk';

	const CHUNK_FIELD       = 'chunk';
	const CHUNK_INDEX_FIELD = 'chunk_index';

	/**
	 * Returns whether the Post Chunk vectorizer is enabled.
	 *
	 * Uses a literal hook name so static-analysis tools can verify
	 * the prefix without resolving a dynamic value.
	 *
	 * @return bool True when the vectorizer is active, false otherwise.
	 */
	protected static function is_enabled(): bool {
		return (bool) apply_filters( 'creator_assistant_hub_post_vectorizer_post_chunk', false );
	}

	/**
	 * Returns the post types supported by this vectorizer.
	 *
	 * Starts from the public post types that support the block editor and are not
	 * excluded from search, adds whatever the additional filters declare, and
	 * subtracts the site owner's exclusions last.
	 *
	 * @return string[] Supported post-type slugs, or an empty array when disabled.
	 */
	public static function get_supported_post_types(): array {
		if ( ! static::is_enabled() ) {
			return array();
		}

		$post_types = array_filter(
			Post_Vectorizer::get_candidate_post_types(),
			function ( $post_type ) {
				$post_type_object = get_post_type_object( $post_type );

				return $post_type_object && false === $post_type_object->exclude_from_search;
			}
		);

		/**
		 * Filters the post types added to every vectorizer strategy.
		 *
		 * Use it for a post type that must be indexed by all strategies. To add one
		 * to this strategy only, use the chunk-specific filter below: with the
		 * summary strategy enabled, a post type added here also gets an
		 * OpenAi_Client::summarize() call per post.
		 *
		 * @param mixed $post_types Post-type slugs to add.
		 */
		$additional = apply_filters( 'creator_assistant_hub_additional_post_types', array() );

		/**
		 * Filters the post types added to the chunk strategy only.
		 *
		 * @param mixed $post_types Post-type slugs to add, generic filter applied.
		 */
		$additional = apply_filters( 'creator_assistant_hub_post_chunk_additional_post_types', $additional );

		$post_types = array_unique( array_merge( array_values( $post_types ), array_values( (array) $additional ) ) );

		/**
		 * Design decision: the site owner's exclusions are applied last, so a post
		 * type declared by a plugin through the additional filters can never
		 * override an exclusion set in the Hub Pro UI. Hub Pro also deletes the
		 * vectors of newly excluded post types in Exclusions::on_option_updated(),
		 * which the previous order silently recreated on the next save.
		 */
		$excluded_post_type = apply_filters( 'creator_assistant_hub_excluded_post_types', array() );

		return array_values( array_diff( $post_types, (array) $excluded_post_type ) );
	}

	/**
	 * Returns the human-readable label for this vectorizer.
	 *
	 * @return string Translated label.
	 */
	public static function get_label(): string {
		return __( 'Chunk', 'creator-assistant-hub' );
	}

	/**
	 * Returns the Qdrant collection name for chunk vectors.
	 *
	 * @return string The collection name constant.
	 */
	public static function get_collection_name(): string {
		return Collection_Names::name( self::LOGICAL_NAME );
	}

	/**
	 * Creates the chunk collection if it does not exist, and the payload indexes
	 * of get_required_payload_indexes() that are not in place yet.
	 *
	 * Called before every vectorization; sync_payload_indexes() covers the
	 * indexes declared while no post is being vectorized.
	 *
	 * Does nothing when Qdrant's answer on the collection is unknown (not
	 * configured, or the request failed): creating it then could hit an
	 * existing collection and announce it as new, and the vectorization that
	 * follows fails and is retried anyway.
	 *
	 * @return void
	 */
	public static function create_collection_if_not_exists(): void {
		$exists = Qdrant_Client::collection_exists( static::get_collection_name() );
		if ( null === $exists ) {
			return;
		}

		if ( ! $exists ) {
			Plugin::log( 'creating collection ' . static::get_collection_name() );
			Qdrant_Client::create_collection( static::get_collection_name() );
			Qdrant_Client::create_payload_index( static::get_collection_name(), 'post_id', 'integer' );

			// Reset the cached index hash so ensure_payload_indexes() recreates
			// all required indexes on the freshly created empty collection.
			static::reset_payload_index_cache( static::get_collection_name() );

			do_action( 'creator_assistant_hub_post_vectorizer_post_chunk_collection_created', static::get_collection_name() );
		}

		static::ensure_payload_indexes( static::get_collection_name(), static::get_required_payload_indexes() );
	}

	/**
	 * Returns the payload indexes of the chunk collection, defaults plus those
	 * declared by add-ons.
	 *
	 * Indexes are created only when the required set changes (hash-based cache
	 * via WordPress option), by create_collection_if_not_exists() and by
	 * sync_payload_indexes().
	 *
	 * Design decision: post_type, published_at, categories, tags are declared as
	 * defaults because they are common to every WordPress post type and are used
	 * for filtering in all vectorizer strategies (chunk and summary). WooCommerce-
	 * specific fields (price, weight, attributes, etc.) are registered by Search
	 * Pro's Product_Index_Manager via this same filter at a higher priority.
	 *
	 * @return array<string, string> Field name => Qdrant field schema.
	 */
	protected static function get_required_payload_indexes(): array {
		return (array) apply_filters(
			'creator_assistant_hub_post_chunk_required_payload_indexes',
			array(
				'post_type'    => 'keyword',
				'published_at' => 'integer',
				'categories'   => 'keyword',
				'tags'         => 'keyword',
			)
		);
	}

	/**
	 * Drops and recreates the chunk collection.
	 *
	 * @return void
	 */
	public static function reset_collection(): void {
		Plugin::log( 'resetting collection ' . static::get_collection_name() );
		Qdrant_Client::delete_collection( static::get_collection_name() );
		static::create_collection_if_not_exists();
	}

	/**
	 * Splits the post text into chunks, embeds each chunk, and upserts the
	 * resulting points into the Qdrant collection.
	 *
	 * Each element of the $chunks array (after the filter) must be an array with:
	 * - 'value'   (string) The chunk text to embed.
	 * - 'payload' (array)  Optional chunk-specific payload fields. These are merged
	 *                      into the base payload before the payload filter runs.
	 *                      The base fields (post_id, post_type, chunk, chunk_index)
	 *                      are never overwritten by chunk-specific data.
	 *
	 * @param string  $plain_text The post content as lightweight Markdown, produced by
	 *                            Document::html_to_markdown() and possibly extended through the
	 *                            creator_assistant_hub_post_vectorizer_text filter.
	 * @param WP_Post $post       The post being vectorized.
	 *
	 * @return bool True if all points were upserted successfully, false otherwise.
	 */
	public static function create_post_vectors( string $plain_text, WP_Post $post ): bool {
		static::delete_post_vectors( $post->ID );

		$raw_chunks = Embedding::chunk_text_by_words( $plain_text );

		// Wrap plain strings into the structured chunk format so the filter
		// receives a consistent shape regardless of the source.
		$default_chunks = array_map(
			static function ( string $text ): array {
				return array(
					'value'   => $text,
					'payload' => array(),
				);
			},
			$raw_chunks
		);

		/**
		 * Filters the chunk array before vectorization.
		 *
		 * Each element must be an array with 'value' (string) and 'payload' (array).
		 *
		 * @param array<int, array{value: string, payload: array}> $chunks
		 * @param WP_Post $post
		 */
		$chunks = apply_filters( 'creator_assistant_hub_post_vectorizer_chunks', $default_chunks, $post );

		// Compute post-level metadata once outside the loop: all chunks of the
		// same post share the same published_at, categories, and tags values.
		// For WooCommerce products, Product_Payload_Builder overrides categories
		// and tags with product_cat / product_tag terms via the payload filter.
		$published_at    = (int) strtotime( $post->post_date_gmt );
		$post_categories = static::get_term_slugs( $post->ID, 'category' );
		$post_tags       = static::get_term_slugs( $post->ID, 'post_tag' );

		$points = array();
		foreach ( $chunks as $i => $chunk ) {
			$chunk_value   = $chunk['value'];
			$chunk_payload = $chunk['payload'];

			if ( Document::contains_html( $chunk_value ) ) {
				// Stored chunks must be plain text, but a chunk can carry markup
				// legitimately (a tutorial's code example decodes to real tags),
				// so the tags are stripped instead of failing the whole post:
				// returning false here used to leave an article with no chunks
				// at all, retried by the cron on every run.
				Plugin::log( "creator_assistant_hub_post_vectorizer_chunks: chunk index $i contains html, tags stripped (post $post->ID)" );

				$chunk_value = Document::html_to_text( $chunk_value );

				if ( '' === $chunk_value ) {
					continue;
				}
			}

			$vector = Embedding::text( $chunk_value );
			if ( empty( $vector ) ) {
				return false;
			}

			// Base payload fields are authoritative and cannot be overwritten by
			// chunk-specific payload data. Chunk data fills in everything else.
			$base_payload = array(
				'post_id'                 => $post->ID,
				'post_type'               => $post->post_type,
				'published_at'            => $published_at,
				'categories'              => $post_categories,
				'tags'                    => $post_tags,
				static::CHUNK_FIELD       => $chunk_value,
				static::CHUNK_INDEX_FIELD => $i,
			);
			$payload      = array_merge( $chunk_payload, $base_payload );

			$payload  = apply_filters( 'creator_assistant_hub_post_vectorizer_post_chunk_payload', $payload, $post );
			$points[] = Qdrant_Client::create_point( null, $vector, $payload );
		}

		if ( empty( $points ) ) {
			return true;
		}

		return Qdrant_Client::upsert_points( static::get_collection_name(), $points );
	}

	/**
	 * Deletes all chunk vectors for the given post from the Qdrant collection.
	 *
	 * @param int $post_id The post ID whose chunk vectors should be removed.
	 *
	 * @return void
	 */
	public static function delete_post_vectors( int $post_id ): void {
		$filter = array(
			'must' => array(
				array(
					'key'   => 'post_id',
					'match' => array(
						'value' => $post_id,
					),
				),
			),
		);
		Qdrant_Client::delete_points_by_filter( static::get_collection_name(), $filter );
	}

	/**
	 * Performs a semantic vector search against the chunk collection.
	 *
	 * @param string $search_term The natural-language search query.
	 *
	 * @return array|null Associative array with 'chunks', 'sources' and 'vector'
	 *                    keys, with 'chunks' and 'sources' empty when nothing
	 *                    matched, or null when the search term is empty or the
	 *                    embedding could not be computed.
	 */
	public static function search_by_text( string $search_term ): ?array {
		if ( empty( $search_term ) ) {
			return null;
		}

		/**
		 * Filters the query used for the main vector embedding.
		 *
		 * Allows plugins to substitute a cleaned version of the search query before
		 * it is sent to the embedding API. For example, a filter extractor plugin can
		 * strip negation words ("pantaloni non grigio" → "pantaloni") so that the
		 * vector similarity search is not polluted by excluded terms — the negation is
		 * already handled by the Qdrant filter (must_not), not by vector proximity.
		 *
		 * @param string $embedding_query The query string to embed. Default: $search_term.
		 * @param string $search_term     The original, unmodified user search query.
		 */
		$embedding_query = apply_filters(
			'creator_assistant_hub_post_chunk_search_embedding_query',
			$search_term,
			$search_term
		);

		$vector = Embedding::text( $embedding_query );
		if ( ! $vector ) {
			return null;
		}

		$filter = array();
		$filter = apply_filters( 'creator_assistant_hub_post_vectorizer_post_chunk_search_filter', $filter, $search_term );

		/**
		 * Filters the list of query variant strings used for RRF fan-out.
		 *
		 * Add alternative phrasings of the search query here. Each variant is
		 * embedded independently and submitted as a Qdrant prefetch query.
		 * Qdrant fuses the result sets with Reciprocal Rank Fusion (RRF) before
		 * applying the final limit, improving recall for synonym-rich or
		 * multilingual queries without extra round-trips.
		 *
		 * An empty array disables fan-out and falls back to a single query.
		 *
		 * @param string[] $variants    Variant query strings. Default empty array.
		 * @param string   $search_term The original search query.
		 */
		$variants = apply_filters( 'creator_assistant_hub_post_chunk_search_query_variants', array(), $search_term );

		$limit           = 10;
		$with_payload    = true;
		$score_threshold = 0.4;

		if ( ! empty( $variants ) ) {
			$prefetch_vectors = array();
			foreach ( $variants as $variant ) {
				$variant_vector = Embedding::text( (string) $variant );
				if ( ! empty( $variant_vector ) ) {
					$prefetch_vectors[] = $variant_vector;
				}
			}

			$results = Qdrant_Client::query_points_with_prefetch( static::get_collection_name(), $vector, $prefetch_vectors, $limit, $with_payload, $filter, $score_threshold );
		} else {
			$results = Qdrant_Client::query_points( static::get_collection_name(), $vector, $limit, $with_payload, $filter, $score_threshold );
		}

		$chunks  = array();
		$sources = array();
		foreach ( $results as $result ) {
			$post_id = $result['payload']['post_id'] ?? null;
			if ( empty( $post_id ) ) {
				continue;
			}

			$index = $result['payload'][ static::CHUNK_INDEX_FIELD ] ?? null;
			$text  = $result['payload'][ static::CHUNK_FIELD ] ?? null;
			if ( null === $index || null === $text ) {
				continue;
			}

			$chunks[]            = array(
				'index'   => $index,
				'text'    => $text,
				'post_id' => $post_id,
			);
			$sources[ $post_id ] = true;
		}

		$unique_posts = array_keys( $sources );

		/**
		 * Fires after a semantic search completes successfully.
		 *
		 * Allows dependent plugins to log the search for analytics without
		 * impacting the search response time.
		 *
		 * @param string $search_term   The original user search query.
		 * @param int    $results_count Number of unique posts found.
		 */
		do_action( 'creator_assistant_hub_search_performed', $search_term, count( $unique_posts ) );

		/**
		 * Design decision: the query vector is returned so a caller can search
		 * collections of its own with the same embedding, without a second call to
		 * the embeddings API on the critical path of a search.
		 *
		 * Design decision: zero results no longer return null. A query that only a
		 * private collection can answer is a real use case (creator-assistant-knowledge),
		 * and returning null here made the caller bail before it could contribute
		 * its own chunks. Null is now reserved for "this method could not work":
		 * an empty search term or a failed embedding.
		 */
		return array(
			'chunks'  => $chunks,
			'sources' => $unique_posts,
			'vector'  => $vector,
		);
	}
}
