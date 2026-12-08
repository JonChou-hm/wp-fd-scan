<?php
/**
 * Post Abstract.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features\Post_Vectorizer;

use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Plugin;
use ReflectionMethod;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base contract that every concrete post-vectorizer strategy must implement.
 *
 * Concrete classes (e.g. Post_Chunk, Post_Summary) are responsible for
 * creating, deleting, and managing their own Qdrant collection.
 */
abstract class Post_Abstract {

	/**
	 * Prefix for the WordPress option that caches the payload-index hash per collection.
	 *
	 * Kept private so only the methods of this class construct or delete the option key,
	 * preventing the string from leaking into subclasses or external code.
	 */
	private const PAYLOAD_INDEX_OPTION_PREFIX = 'creator_assistant_hub_payload_idx_';

	/**
	 * Marks an unreachable cluster, so sync_payload_indexes() does not ask it
	 * again on every admin page.
	 */
	private const PAYLOAD_INDEX_RETRY_TRANSIENT = 'creator_assistant_hub_payload_idx_retry';

	/**
	 * Prefix of the transient that marks a collection on which Qdrant rejected an
	 * index, so sync_payload_indexes() does not try it again on every admin page.
	 *
	 * Design decision: one per collection, unlike the unreachable-cluster
	 * transient. An index rejected on one collection says nothing about the
	 * others: a shared mark would hold back, in the same request and on every
	 * later retry, the collections that come after it in get_vectorizers().
	 */
	private const PAYLOAD_INDEX_REJECTED_TRANSIENT_PREFIX = 'creator_assistant_hub_payload_idx_retry_';

	/**
	 * Seconds to wait before asking an unreachable cluster, or retrying a
	 * rejected index, again.
	 */
	private const PAYLOAD_INDEX_RETRY_DELAY = 900;

	/**
	 * Creates or updates vector embeddings for the given post.
	 *
	 * @param string  $plain_text The post content as lightweight Markdown, produced by
	 *                            Document::html_to_markdown() and possibly extended through the
	 *                            creator_assistant_hub_post_vectorizer_text filter.
	 * @param WP_Post $post       The post whose vectors are being created.
	 *
	 * @return bool True on success, false on failure.
	 */
	abstract public static function create_post_vectors( string $plain_text, WP_Post $post ): bool;

	/**
	 * Deletes all vector embeddings associated with a specific post.
	 *
	 * @param int $post_id The post ID whose vectors should be removed.
	 *
	 * @return void
	 */
	abstract public static function delete_post_vectors( int $post_id ): void;

	/**
	 * Returns the list of post types this vectorizer handles.
	 *
	 * @return string[] Supported post-type slugs.
	 */
	abstract public static function get_supported_post_types(): array;

	/**
	 * Returns a human-readable label for this vectorizer (e.g. "Chunk", "Summary").
	 *
	 * @return string The vectorizer label.
	 */
	abstract public static function get_label(): string;

	/**
	 * Returns the Qdrant collection name used by this vectorizer.
	 *
	 * @return string The collection name.
	 */
	abstract public static function get_collection_name(): string;

	/**
	 * Creates the Qdrant collection (including indexes) if it does not yet exist.
	 *
	 * A subclass that overrides this method without overriding
	 * get_required_payload_indexes() must create every index it needs here: it
	 * is left out of sync_payload_indexes().
	 *
	 * @return void
	 */
	abstract public static function create_collection_if_not_exists(): void;

	/**
	 * Drops and recreates the Qdrant collection, effectively wiping all stored vectors.
	 *
	 * @return void
	 */
	abstract public static function reset_collection(): void;

	/**
	 * Returns whether this vectorizer is enabled.
	 *
	 * Each concrete class must implement this method using a literal,
	 * statically-verifiable hook name so that Plugin Check and PHPCS can
	 * confirm the required prefix without resolving a dynamic value.
	 *
	 * @return bool True when the vectorizer is active, false otherwise.
	 */
	abstract protected static function is_enabled(): bool;

	/**
	 * Deletes all vectors stored for a given post type from this vectorizer's collection.
	 *
	 * @param string $post_type The post-type slug whose vectors should be removed.
	 *
	 * @return void
	 */
	public static function delete_post_type_vectors( string $post_type ): void {
		$filter = array(
			'must' => array(
				array(
					'key'   => 'post_type',
					'match' => array(
						'value' => $post_type,
					),
				),
			),
		);
		Qdrant_Client::delete_points_by_filter( static::get_collection_name(), $filter );
	}

	/**
	 * Deletes this vectorizer's collection and forgets its cached index hash.
	 *
	 * The counterpart of create_collection_if_not_exists(), meant for an add-on
	 * that owns a collection and is being uninstalled. The cached index hash lives
	 * in an option whose prefix is private to this class, so that cleanup cannot be
	 * done from outside.
	 *
	 * @return void
	 */
	public static function drop_collection(): void {
		Qdrant_Client::delete_collection( static::get_collection_name() );
		static::reset_payload_index_cache( static::get_collection_name() );
	}

	/**
	 * Checks whether this vectorizer supports the given post type.
	 *
	 * @param string $post_type The post-type slug to check.
	 *
	 * @return bool True if the post type is supported, false otherwise.
	 */
	public static function is_supported_post_type( string $post_type ): bool {
		return in_array( $post_type, static::get_supported_post_types(), true );
	}

	/**
	 * Returns the payload indexes this strategy's collection needs.
	 *
	 * Read by create_collection_if_not_exists() and by sync_payload_indexes().
	 * The default is none: a strategy that creates its indexes together with its
	 * collection has nothing to keep in sync.
	 *
	 * @return array<string, string> Field name => Qdrant field schema (e.g. 'keyword').
	 */
	protected static function get_required_payload_indexes(): array {
		return array();
	}

	/**
	 * Creates on the existing collection the payload indexes declared since it was created.
	 *
	 * An add-on that declares a new index (e.g. Hub Pro's lang) can be activated
	 * or updated on a site whose posts are already vectorized, and Qdrant rejects
	 * a filtered search on a field without an index.
	 *
	 * Runs on every admin page, cron request and WP-CLI command, so the cached hash of the
	 * required set is compared first and Qdrant is asked only when it differs:
	 * - collection missing (Qdrant answered so): only the hash is stored, because
	 *   create_collection_if_not_exists() resets it and creates every index;
	 * - Qdrant not configured: nothing is stored, the next run tries again;
	 * - existence unknown (cluster unreachable, or the exists request failed
	 *   even though the cluster answers): nothing is stored, and the cluster is
	 *   not asked again for PAYLOAD_INDEX_RETRY_DELAY seconds;
	 * - an index rejected by Qdrant: nothing is stored, and this collection alone
	 *   waits PAYLOAD_INDEX_RETRY_DELAY seconds too, so a permanent error does not
	 *   cost a round of requests on every page (a vectorization still retries).
	 *
	 * @return void
	 */
	public static function sync_payload_indexes(): void {
		if ( ! self::creates_collection_with_required_payload_indexes() ) {
			return;
		}

		$collection       = static::get_collection_name();
		$required_indexes = self::valid_payload_indexes( $collection, static::get_required_payload_indexes() );
		if ( empty( $required_indexes ) ) {
			return;
		}

		$current_hash = self::payload_index_hash( $required_indexes );
		if ( get_option( self::PAYLOAD_INDEX_OPTION_PREFIX . $collection ) === $current_hash ) {
			return;
		}

		// The rejected-index mark is read before collection_exists(), not in the
		// branch that sets it, so a waiting collection costs no HTTP call either.
		$rejected_transient = self::PAYLOAD_INDEX_REJECTED_TRANSIENT_PREFIX . $collection;
		if ( get_transient( self::PAYLOAD_INDEX_RETRY_TRANSIENT ) || get_transient( $rejected_transient ) ) {
			return;
		}

		$exists = Qdrant_Client::collection_exists( $collection );
		if ( null === $exists ) {
			if ( Qdrant_Client::is_configured() ) {
				set_transient( self::PAYLOAD_INDEX_RETRY_TRANSIENT, 1, self::PAYLOAD_INDEX_RETRY_DELAY );
			}

			return;
		}

		if ( $exists ) {
			if ( ! static::ensure_payload_indexes( $collection, $required_indexes ) ) {
				set_transient( $rejected_transient, 1, self::PAYLOAD_INDEX_RETRY_DELAY );
			}

			return;
		}

		self::store_payload_index_hash( $collection, $current_hash );
	}

	/**
	 * Tells whether this strategy's create_collection_if_not_exists() is the one
	 * that reads get_required_payload_indexes().
	 *
	 * Design decision: a subclass that overrides create_collection_if_not_exists()
	 * without overriding get_required_payload_indexes() creates its own indexes
	 * and opts out of the sync. creator-assistant-knowledge's Knowledge_Chunk
	 * extends Post_Chunk this way: it inherits Post_Chunk's required set, which
	 * its collection never uses, and syncing it would add the post_chunk indexes
	 * (Hub Pro's lang, Search Pro's product fields) to the knowledge collection.
	 * Reading where the two methods are declared keeps that true for any add-on
	 * strategy without asking it to change.
	 *
	 * The opposite case still syncs: a subclass that overrides only the set
	 * inherits a creation that reads it through static::, so the creation's class
	 * is an ancestor of the set's class.
	 *
	 * @return bool True when the required set applies to this strategy's collection.
	 */
	private static function creates_collection_with_required_payload_indexes(): bool {
		$creation_class = ( new ReflectionMethod( static::class, 'create_collection_if_not_exists' ) )->getDeclaringClass()->getName();
		$set_class      = ( new ReflectionMethod( static::class, 'get_required_payload_indexes' ) )->getDeclaringClass()->getName();

		return $creation_class === $set_class || is_subclass_of( $set_class, $creation_class );
	}

	/**
	 * Ensures that all required payload indexes exist on the given collection.
	 *
	 * Uses a WordPress option keyed by collection name to cache the hash of the
	 * required index set. Indexes are (re)created only when the hash changes —
	 * e.g. when a plugin is activated that registers new fields.
	 *
	 * The hash is stored only when Qdrant accepted every index, so a failed one
	 * is tried again by the next call instead of being hidden by the cache.
	 *
	 * @param string $collection       The Qdrant collection name.
	 * @param array  $required_indexes Associative array of field_name => field_type.
	 *
	 * @return bool False when Qdrant rejected at least one index; true otherwise,
	 *              including when there was nothing to create.
	 */
	protected static function ensure_payload_indexes( string $collection, array $required_indexes ): bool {
		$required_indexes = self::valid_payload_indexes( $collection, $required_indexes );
		if ( empty( $required_indexes ) ) {
			return true;
		}

		$current_hash = self::payload_index_hash( $required_indexes );
		if ( get_option( self::PAYLOAD_INDEX_OPTION_PREFIX . $collection ) === $current_hash ) {
			return true;
		}

		Plugin::log( "Ensuring payload indexes on collection {$collection}" );

		$all_created = true;
		foreach ( $required_indexes as $field_name => $field_type ) {
			if ( ! Qdrant_Client::create_payload_index( $collection, $field_name, $field_type ) ) {
				Plugin::log( "Could not create the payload index {$field_name} on collection {$collection}" );
				$all_created = false;
			}
		}

		if ( ! $all_created ) {
			return false;
		}

		self::store_payload_index_hash( $collection, $current_hash );

		return true;
	}

	/**
	 * Keeps the entries of a required index set that Qdrant_Client can send.
	 *
	 * The set comes from a filter, so any plugin can return a list entry
	 * (`array( 'lang' )`) or a schema that is not a string: passed on, either
	 * would be a TypeError on every admin page under strict_types. They are
	 * dropped and logged, and the hash is computed on what is left, so a
	 * dropped entry never makes the set look changed.
	 *
	 * @param string $collection       The Qdrant collection name, for the log.
	 * @param array  $required_indexes The set as returned by the filter.
	 *
	 * @return array<string, string> Field name => Qdrant field schema.
	 */
	private static function valid_payload_indexes( string $collection, array $required_indexes ): array {
		$valid = array();

		foreach ( $required_indexes as $field_name => $field_type ) {
			if ( is_string( $field_name ) && '' !== $field_name && is_string( $field_type ) && '' !== $field_type ) {
				$valid[ $field_name ] = $field_type;
				continue;
			}

			Plugin::log( "Ignoring a required payload index on collection {$collection} that is not field name => schema string: " . wp_json_encode( array( $field_name => $field_type ) ) );
		}

		return $valid;
	}

	/**
	 * Returns the cache key of a required index set.
	 *
	 * Design decision: the hash is computed on the ksort()-ed array so that
	 * the order in which plugins register indexes (via filter priorities) does
	 * not affect the cache key.
	 *
	 * @param array $required_indexes Associative array of field_name => field_type.
	 *
	 * @return string The hash.
	 */
	private static function payload_index_hash( array $required_indexes ): string {
		ksort( $required_indexes );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_md5, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Non-cryptographic cache key hashed from a plugin-internal array, never unserialized back; no object injection surface.
		return md5( serialize( $required_indexes ) );
	}

	/**
	 * Remembers that the given index set is in place on the collection.
	 *
	 * Design decision: the option is autoloaded because sync_payload_indexes()
	 * reads it on every admin page and every cron request; a 32-character hash
	 * per collection costs less in the autoloaded options than one extra query
	 * on each of those requests.
	 *
	 * @param string $collection The Qdrant collection name.
	 * @param string $hash       The hash returned by payload_index_hash().
	 *
	 * @return void
	 */
	private static function store_payload_index_hash( string $collection, string $hash ): void {
		update_option( self::PAYLOAD_INDEX_OPTION_PREFIX . $collection, $hash, true );
	}

	/**
	 * Deletes the cached payload-index hash for the given collection.
	 *
	 * Must be called whenever a collection is dropped and recreated so that
	 * ensure_payload_indexes() unconditionally recreates all required indexes
	 * on the fresh, empty collection.
	 *
	 * @param string $collection The Qdrant collection name.
	 *
	 * @return void
	 */
	protected static function reset_payload_index_cache( string $collection ): void {
		delete_option( self::PAYLOAD_INDEX_OPTION_PREFIX . $collection );
	}

	/**
	 * Returns the term slugs for a given post and taxonomy.
	 *
	 * Used to populate the base payload fields 'categories' and 'tags' from
	 * standard WordPress taxonomies ('category', 'post_tag'). Plugins that
	 * support custom post types with different taxonomies can override the
	 * corresponding payload fields via the chunk/summary payload filter.
	 *
	 * @param int    $post_id  The post ID.
	 * @param string $taxonomy The taxonomy name (e.g. 'category', 'post_tag').
	 *
	 * @return string[] Array of term slugs, or an empty array if none found.
	 */
	protected static function get_term_slugs( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return array();
		}
		return wp_list_pluck( $terms, 'slug' );
	}
}
