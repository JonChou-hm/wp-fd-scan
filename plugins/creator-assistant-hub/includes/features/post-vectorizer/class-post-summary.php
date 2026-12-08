<?php
/**
 * Post Summary.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features\Post_Vectorizer;

use CreatorAssistantHub\Clients\OpenAi_Client;
use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Post_Vectorizer;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Collection_Names;
use CreatorAssistantHub\Utils\Embedding;
use Exception;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Vectorizer strategy that generates a short AI summary of each post and
 * stores a single embedding per post for high-level semantic search.
 *
 * Design decision: this class refers to its own collection through
 * static::get_collection_name() instead of self::LOGICAL_NAME so add-ons can
 * subclass it for a collection of their own (see creator-assistant-knowledge).
 * With self:: the constant resolves at compile time on this class and a
 * subclass would keep reading and writing post_summary. The only deliberate
 * exception is get_collection_name() itself, where self:: prevents an infinite
 * recursion.
 */
class Post_Summary extends Post_Abstract {
	/**
	 * Collection name without the plugin prefix or the install's identifier;
	 * get_collection_name() builds the real one (see Collection_Names).
	 */
	const LOGICAL_NAME = 'hub_post_summary';


	/**
	 * Returns whether the Post Summary vectorizer is enabled.
	 *
	 * Uses a literal hook name so static-analysis tools can verify
	 * the prefix without resolving a dynamic value.
	 *
	 * @return bool True when the vectorizer is active, false otherwise.
	 */
	protected static function is_enabled(): bool {
		return (bool) apply_filters( 'creator_assistant_hub_post_vectorizer_post_summary', false );
	}

	/**
	 * Returns the post types supported by this vectorizer.
	 *
	 * Starts from all public post types that support the block editor, adds
	 * whatever the additional filters declare, and subtracts the site owner's
	 * exclusions last.
	 *
	 * @return string[] Supported post-type slugs, or an empty array when disabled.
	 */
	public static function get_supported_post_types(): array {
		if ( ! static::is_enabled() ) {
			return array();
		}

		$post_types = Post_Vectorizer::get_candidate_post_types();

		/**
		 * Filters the post types added to every vectorizer strategy.
		 *
		 * @param mixed $post_types Post-type slugs to add.
		 */
		$additional = apply_filters( 'creator_assistant_hub_additional_post_types', array() );

		/**
		 * Filters the post types added to the summary strategy only.
		 *
		 * Each post type added here costs one OpenAi_Client::summarize() call per
		 * published post, so a plugin that only needs chunk vectors must use the
		 * chunk-specific filter instead of the generic one.
		 *
		 * @param mixed $post_types Post-type slugs to add, generic filter applied.
		 */
		$additional = apply_filters( 'creator_assistant_hub_post_summary_additional_post_types', $additional );

		$post_types = array_unique( array_merge( array_values( $post_types ), array_values( (array) $additional ) ) );

		/**
		 * Design decision: same order as Post_Chunk. The site owner's exclusions are
		 * applied last so a post type declared by a plugin can never override an
		 * exclusion set in the Hub Pro UI.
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
		return __( 'Summary', 'creator-assistant-hub' );
	}

	/**
	 * Returns the Qdrant collection name for summary vectors.
	 *
	 * @return string The collection name constant.
	 */
	public static function get_collection_name(): string {
		return Collection_Names::name( self::LOGICAL_NAME );
	}

	/**
	 * Creates the summary collection if it does not exist, and the payload
	 * indexes of get_required_payload_indexes() that are not in place yet.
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

			do_action( 'creator_assistant_hub_post_vectorizer_post_summary_collection_created', static::get_collection_name() );
		}

		static::ensure_payload_indexes( static::get_collection_name(), static::get_required_payload_indexes() );
	}

	/**
	 * Returns the payload indexes of the summary collection, defaults plus those
	 * declared by add-ons.
	 *
	 * Indexes are created only when the required set changes (hash-based cache
	 * via WordPress option), by create_collection_if_not_exists() and by
	 * sync_payload_indexes().
	 *
	 * Design decision: same base defaults as post_chunk — post_type, published_at,
	 * categories, tags are common to all post types. WooCommerce-specific fields
	 * are registered by Search Pro's Product_Index_Manager via this same filter.
	 *
	 * @return array<string, string> Field name => Qdrant field schema.
	 */
	protected static function get_required_payload_indexes(): array {
		return (array) apply_filters(
			'creator_assistant_hub_post_summary_required_payload_indexes',
			array(
				'post_type'    => 'keyword',
				'published_at' => 'integer',
				'categories'   => 'keyword',
				'tags'         => 'keyword',
			)
		);
	}

	/**
	 * Drops and recreates the summary collection.
	 *
	 * @return void
	 */
	public static function reset_collection(): void {
		Plugin::log( 'resetting collection ' . static::get_collection_name() );
		Qdrant_Client::delete_collection( static::get_collection_name() );
		static::create_collection_if_not_exists();
	}

	/**
	 * Generates an AI summary of the post content, embeds it, and upserts the
	 * resulting point into the summary collection.
	 *
	 * @param string  $plain_text The post content as lightweight Markdown, produced by
	 *                            Document::html_to_markdown() and possibly extended through the
	 *                            creator_assistant_hub_post_vectorizer_text filter.
	 * @param WP_Post $post       The post being vectorized.
	 *
	 * @return bool True if the point was upserted successfully, false otherwise.
	 */
	public static function create_post_vectors( string $plain_text, WP_Post $post ): bool {
		try {
			$summary = OpenAi_Client::summarize( $plain_text );
			if ( empty( $summary ) ) {
				return false;
			}

			Plugin::log( $post->ID . ' vectorize ' . $post->post_status . ' - ' . $post->post_type );
			$vector = Embedding::text( $summary );
			if ( empty( $vector ) ) {
				return false;
			}

			Plugin::log( $post->ID . ' upsertPoint ' . $post->post_status . ' - ' . $post->post_type );
			$payload = array(
				'post_id'      => $post->ID,
				'post_type'    => $post->post_type,
				'published_at' => (int) strtotime( $post->post_date_gmt ),
				'categories'   => static::get_term_slugs( $post->ID, 'category' ),
				'tags'         => static::get_term_slugs( $post->ID, 'post_tag' ),
				'summary'      => $summary,
			);
			$payload = apply_filters( 'creator_assistant_hub_post_vectorizer_post_summary_payload', $payload, $post );
			return Qdrant_Client::upsert_point(
				static::get_collection_name(),
				$post->ID,
				$vector,
				$payload
			);
		} catch ( Exception $e ) {
			Plugin::log( $e->getMessage() );
		}

		return false;
	}

	/**
	 * Deletes the summary vector for the given post from the Qdrant collection.
	 *
	 * @param int $post_id The post ID whose summary vector should be removed.
	 *
	 * @return void
	 */
	public static function delete_post_vectors( int $post_id ): void {
		Qdrant_Client::delete_point( static::get_collection_name(), $post_id );
	}
}
