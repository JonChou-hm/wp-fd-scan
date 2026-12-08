<?php
/**
 * Post Vectorizer.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Features;

use Closure;
use CreatorAssistantHub\Features\Post_Vectorizer\Post_Chunk;
use CreatorAssistantHub\Features\Post_Vectorizer\Post_Summary;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Document;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates the post-vectorization process across all registered vectorizer strategies.
 *
 * Registers WordPress hooks for save/delete events, schedules cron jobs,
 * and delegates the actual embedding work to Post_Abstract subclasses.
 */
class Post_Vectorizer {

	const POST_META_PREFIX = '_creator_assistant_hub_post_vectorizer_';

	// Design decision: a post that could not be vectorized (no text, or the
	// vectorizer failed) gets the time of the attempt in a meta of its own, not
	// in the status meta: add-ons (Links, Categories) and the status column
	// read the status meta as "the vectors exist". Cron_Vectorizer leaves such
	// a post out of its batches for a day, so it no longer fills a batch and
	// keeps the catch-up runs going forever. A different prefix, so a LIKE on
	// POST_META_PREFIX never matches it.
	const ATTEMPT_META_PREFIX = '_creator_assistant_hub_vectorizer_attempt_';

	const CRON_HOOK = 'creator_assistant_hub_vectorize_post';

	/**
	 * Registers all WordPress hooks required by the vectorizer.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'save_post', Closure::fromCallable( array( __CLASS__, 'on_save_post' ) ), 10, 2 );
		add_action( 'before_delete_post', Closure::fromCallable( array( __CLASS__, 'on_before_delete_post' ) ), 10, 2 );

		add_action( self::CRON_HOOK, Closure::fromCallable( array( __CLASS__, 'handle_cron_vectorize_post' ) ) );
		add_action( 'creator_assistant_hub_embedding_model_changed', array( __CLASS__, 'reset_all_vectors' ) );

		// Design decision: the payload indexes add-ons declare are synced on every
		// admin page, cron request and WP-CLI command, not on activation. An
		// add-on's activation request never loads its hooks (they are registered
		// on creator_assistant_hub_loaded, which has already fired), and an update
		// runs no activation at all. Activating from the admin lands on an admin
		// page; automatic updates run from WP-Cron, where admin_init never fires;
		// `wp plugin activate|update` is followed by the next WP-CLI command, such
		// as the system cron of a site with DISABLE_WP_CRON
		// (`wp cron event run --due-now`).
		add_action( 'admin_init', array( __CLASS__, 'sync_payload_indexes' ) );
		add_action( 'init', array( __CLASS__, 'sync_payload_indexes_outside_admin' ) );
	}

	/**
	 * Creates on the existing collections the payload indexes declared since
	 * they were created, for every registered strategy.
	 *
	 * Hooked to `admin_init`, and called by sync_payload_indexes_outside_admin()
	 * on WP-Cron and WP-CLI requests. Makes no HTTP call while the required sets
	 * are unchanged (see Post_Abstract::sync_payload_indexes()).
	 *
	 * @return void
	 */
	public static function sync_payload_indexes(): void {
		foreach ( self::get_vectorizers() as $vectorizer ) {
			/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
			$vectorizer::sync_payload_indexes();
		}
	}

	/**
	 * Runs sync_payload_indexes() on the requests that update plugins without
	 * an admin page: WP-Cron and WP-CLI.
	 *
	 * Hooked to `init`, which fires on those requests too and after every plugin
	 * has registered its filters on plugins_loaded.
	 *
	 * @return void
	 */
	public static function sync_payload_indexes_outside_admin(): void {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			self::sync_payload_indexes();
		}
	}

	/**
	 * Returns the list of registered vectorizer strategies.
	 *
	 * @return array List of vectorizer classes.
	 */
	public static function get_vectorizers(): array {
		/**
		 * Filters the list of registered vectorizer strategies.
		 *
		 * An add-on registers its own Post_Abstract subclass here to get the whole
		 * vectorization lifecycle for a collection it owns: the save and delete
		 * hooks, the cron backlog, the status post meta, the admin column and the
		 * reset on an embedding-model change.
		 *
		 * @param mixed $vectorizers Fully-qualified class names extending Post_Abstract.
		 */
		$vectorizers = apply_filters(
			'creator_assistant_hub_vectorizers',
			array(
				Post_Chunk::class,
				Post_Summary::class,
			)
		);

		$valid = array();
		foreach ( (array) $vectorizers as $vectorizer ) {
			if ( is_string( $vectorizer ) && is_subclass_of( $vectorizer, Post_Vectorizer\Post_Abstract::class ) ) {
				$valid[] = $vectorizer;
				continue;
			}

			Plugin::log( 'creator_assistant_hub_vectorizers: ignoring an entry that is not a Post_Abstract subclass.' );
		}

		return array_values( array_unique( $valid ) );
	}

	/**
	 * Derives a short snake-case name from a vectorizer class name.
	 *
	 * @param string $vectorizer_class Fully-qualified vectorizer class name.
	 *
	 * @return string Lower-cased short class name (e.g. "post_chunk").
	 */
	public static function get_vectorizer_name( string $vectorizer_class ): string {
		$parts = explode( '\\', $vectorizer_class );

		return strtolower( end( $parts ) );
	}

	/**
	 * Returns a human-readable label for a vectorizer class.
	 *
	 * @param string $vectorizer Fully qualified vectorizer class name.
	 *
	 * @return string Label (e.g. "Summary", "Chunk").
	 */
	public static function get_vectorizer_label( string $vectorizer ): string {
		/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
		return $vectorizer::get_label();
	}

	/**
	 * Returns the post types supported by the given vectorizer strategy.
	 *
	 * @param string $vectorizer Fully-qualified vectorizer class name.
	 *
	 * @return string[] Supported post-type slugs.
	 */
	public static function get_supported_post_types( string $vectorizer ): array {
		/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
		return $vectorizer::get_supported_post_types();
	}

	/**
	 * Returns all public post types that support the editor.
	 *
	 * This is the broadest set of post types that could potentially be
	 * processed by any vectorizer. Individual vectorizers may apply
	 * additional criteria (e.g. `exclude_from_search`).
	 *
	 * @return string[] List of post-type slugs.
	 */
	public static function get_candidate_post_types(): array {
		$post_types = get_post_types( array( 'public' => true ) );

		return array_filter(
			$post_types,
			function ( $post_type ) {
				return post_type_supports( $post_type, 'editor' );
			}
		);
	}

	/**
	 * Collects all post-types supported by any vectorizer.
	 *
	 * @return string[] List of unique post-type slugs.
	 */
	public static function get_all_supported_post_types(): array {
		$post_types = array();

		foreach ( self::get_vectorizers() as $vectorizer ) {
			$post_types = array_merge( $post_types, self::get_supported_post_types( $vectorizer ) );
		}

		return array_unique( $post_types );
	}

	/**
	 * Deletes all vector collections and recreates them, then removes all
	 * vectorizer post meta so content can be re-vectorized from scratch.
	 *
	 * Hooked to `creator_assistant_hub_embedding_model_changed`.
	 *
	 * @return void
	 */
	public static function reset_all_vectors(): void {
		Plugin::log( 'Resetting all vector collections due to embedding model change.' );

		foreach ( self::get_vectorizers() as $vectorizer ) {
			/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
			$vectorizer::reset_collection();

			// Delete all post meta for this vectorizer.
			self::delete_all_post_meta( $vectorizer );
		}
	}

	/**
	 * Callback for the `save_post` hook. Schedules post vectorisation, skipping
	 * autosaves and revisions which should not trigger a full re-index.
	 *
	 * @param int     $post_id The post ID.
	 * @param WP_Post $post    The post object (unused, kept for hook signature).
	 *
	 * @return void
	 */
	private static function on_save_post( int $post_id, WP_Post $post ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- kept for WordPress hook signature.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		self::schedule_vectorize_post( $post_id );
	}

	/**
	 * Callback for the `before_delete_post` hook. Removes all vector data for
	 * the post before it is permanently erased from the database.
	 *
	 * @param int     $post_id The post ID.
	 * @param WP_Post $post    The post object (unused, kept for hook signature).
	 *
	 * @return void
	 */
	private static function on_before_delete_post( int $post_id, WP_Post $post ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- kept for WordPress hook signature.
		self::delete_post_vectors( $post_id );
	}

	/**
	 * Schedules an immediate WP-Cron single event to vectorize a post.
	 *
	 * If an event for the same post is already scheduled, it is not duplicated.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return void
	 */
	private static function schedule_vectorize_post( int $post_id ): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK, array( $post_id ) ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK, array( $post_id ) );
		}
	}

	/**
	 * WP-Cron callback: creates or deletes vectors for a post based on its
	 * current status.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return void
	 */
	private static function handle_cron_vectorize_post( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		// Design decision: a password-protected post has the 'publish' status,
		// so the status alone would index it. Its content is meant for the
		// people who know the password, not for OpenAI, Qdrant or the answers
		// an add-on shows to everyone, so it is treated like a post that is
		// not public: its vectors are deleted, which also covers a password
		// added after the post was indexed.
		if ( 'publish' === $post->post_status && '' === $post->post_password ) {
			self::create_post_vectors( $post );
		} else {
			self::delete_post_vectors( $post_id );
		}
	}


	/**
	 * Processes a given post by extracting its content, summarizing it, vectorizing the summary,
	 * and storing the resulting vector in a Qdrant collection.
	 *
	 * @param WP_Post $post The WordPress post to be processed.
	 *
	 * @return void
	 */
	public static function create_post_vectors( WP_Post $post ): void {
		// Design decision: checked here and not only in the cron callback,
		// because other callers (the backlog batch, Hub Pro's WP-CLI reindex,
		// Force reindex) reach this method directly and do not look at the
		// post status. Before the consent check on purpose: removing vectors
		// already sent must work whether or not consent is still given.
		if ( '' !== $post->post_password ) {
			self::delete_post_vectors( $post->ID );
			return;
		}

		// Design decision: TOS acceptance is consent to send post content to
		// OpenAI/Qdrant. Skip entirely (before even resolving post types)
		// while consent is withdrawn or the clients aren't configured, so no
		// content is ever sent without it. Deletion (delete_post_vectors)
		// stays unguarded on purpose: removing already-sent data must still
		// work regardless of consent status.
		if ( ! Settings::is_service_active() ) {
			return;
		}

		// Design decision: the vectorizers receive Markdown, not flat text,
		// so the summarizer can tell headings and sections apart and name
		// the subtopics a post covers.
		$content_markdown = Document::html_to_markdown( $post->post_content );

		foreach ( self::get_vectorizers() as $vectorizer ) {
			if ( self::skip_vectorizer( $vectorizer, $post->ID ) ) {
				// A post skipped by the filter (Hub Pro's per-post exclusion, Search
				// Pro's hidden products) is still a pending post for the cron query:
				// recorded like a failed attempt, so it does not fill every batch.
				// A post type the vectorizer does not support is never pending.
				/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
				if ( $vectorizer::is_supported_post_type( (string) get_post_type( $post->ID ) ) ) {
					self::record_attempt( $vectorizer, $post->ID, false );
				}
				continue;
			}

			/**
			 * Filters the text parts passed to a vectorizer strategy.
			 *
			 * The default part is the post content as lightweight Markdown
			 * (Document::html_to_markdown()); the returned parts are joined as
			 * separate paragraphs (Document::normalize_array()). If the result
			 * contains HTML, the unfiltered Markdown is used.
			 *
			 * @param string[] $parts The text parts, as Markdown.
			 * @param WP_Post  $post  The post being vectorized.
			 */
			$text_parts = apply_filters( 'creator_assistant_hub_post_vectorizer_text', array( $content_markdown ), $post );

			$text = Document::normalize_array( $text_parts );
			if ( Document::contains_html( $text ) ) {
				Plugin::log( 'creator_assistant_hub_post_vectorizer_text contains html - post id: ' . $post->ID );
				$text = $content_markdown;
			}

			if ( empty( $text ) ) {
				self::record_attempt( $vectorizer, $post->ID, false );
				continue;
			}

			/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
			$vectorizer::create_collection_if_not_exists();
			$vectorized = $vectorizer::create_post_vectors( $text, $post );
			self::create_or_delete_post_meta( $vectorizer, $post->ID, $vectorized ? gmdate( 'Y-m-d H:i:s' ) : null );
			self::record_attempt( $vectorizer, $post->ID, $vectorized );
		}

		/**
		 * Fires after every vectorizer has processed a post.
		 *
		 * Add-ons that read the vectors (Creator Assistant Links) wait for
		 * this instead of save_post, which fires before the vectors exist.
		 * It fires even when a vectorizer failed or skipped the post: check
		 * the vectorizer's post meta (get_post_meta_key()) before relying on
		 * its vectors.
		 *
		 * It also fires for posts no vectorizer supports, and, from Hub Pro's
		 * WP-CLI reindex, for posts in any status; it fires as well on full
		 * reindexes (Force reindex, embedding-model change). Listeners must
		 * check the post status and post type themselves and should not
		 * assume the content changed.
		 *
		 * @param WP_Post $post The post just processed.
		 */
		do_action( 'creator_assistant_hub_post_vectorized', $post );
	}

	/**
	 * Deletes the vector data associated with a specific post from the Qdrant collection.
	 *
	 * @param int $post_id The ID of the WordPress post whose vector data is to be deleted.
	 *
	 * @return void
	 */
	public static function delete_post_vectors( int $post_id ): void {
		foreach ( self::get_vectorizers() as $vectorizer ) {
			if ( self::skip_vectorizer( $vectorizer, $post_id ) ) {
				continue;
			}

			/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
			$vectorizer::delete_post_vectors( $post_id );
			self::create_or_delete_post_meta( $vectorizer, $post_id, null );
		}
	}

	/**
	 * Clears all vectorization post meta for every registered vectorizer,
	 * marking every post as pending re-indexing.
	 *
	 * Does not touch Qdrant: existing vectors stay in place and are replaced
	 * post by post as the hourly cron re-processes each one (Post_Chunk and
	 * Post_Summary both call delete_post_vectors() before inserting new points).
	 *
	 * @return void
	 */
	public static function clear_all_post_meta(): void {
		Plugin::log( '[creator-assistant-hub] Post_Vectorizer::clear_all_post_meta: clearing all vectorization post meta to schedule a full reindex.' );

		foreach ( self::get_vectorizers() as $vectorizer ) {
			self::delete_all_post_meta( $vectorizer );
		}
	}

	/**
	 * Clears the failed attempts of every registered vectorizer, so the cron
	 * tries those posts again at once (see ATTEMPT_META_PREFIX). The status
	 * meta stays: the posts already vectorized are not processed again.
	 *
	 * @return void
	 */
	public static function clear_all_attempts(): void {
		global $wpdb;

		foreach ( self::get_vectorizers() as $vectorizer ) {
			$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::get_attempt_meta_key( $vectorizer ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
	}

	/**
	 * Deletes all vectors for a specific post type.
	 *
	 * @param string $post_type The post type slug.
	 *
	 * @return void
	 */
	public static function delete_post_type_vectors( string $post_type ): void {
		global $wpdb;

		foreach ( self::get_vectorizers() as $vectorizer ) {
			/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
			// Delete vectors from Qdrant using the vectorizer's method.
			$vectorizer::delete_post_type_vectors( $post_type );

			// Delete all post meta for this post type and vectorizer.
			$meta_key = self::get_post_meta_key( $vectorizer );
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"DELETE pm FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
					WHERE p.post_type = %s AND pm.meta_key = %s",
					$post_type,
					$meta_key
				)
			);
		}

		Plugin::log( "Deleted all vectors for post type: {$post_type}" );
	}

	/**
	 * Returns the post meta key used to record the last-vectorized timestamp.
	 *
	 * @param string $vectorizer Fully-qualified vectorizer class name.
	 *
	 * @return string The meta key.
	 */
	public static function get_post_meta_key( string $vectorizer ): string {
		$vectorizer_name = self::get_vectorizer_name( $vectorizer );

		return self::POST_META_PREFIX . $vectorizer_name;
	}

	/**
	 * Returns the post meta key that records the last failed vectorization
	 * attempt (see ATTEMPT_META_PREFIX).
	 *
	 * @param string $vectorizer Fully-qualified vectorizer class name.
	 *
	 * @return string The meta key.
	 */
	public static function get_attempt_meta_key( string $vectorizer ): string {
		return self::ATTEMPT_META_PREFIX . self::get_vectorizer_name( $vectorizer );
	}

	/**
	 * Records the outcome of a vectorization attempt: the time of a failed
	 * one, or nothing after a success.
	 *
	 * @param string $vectorizer Fully-qualified vectorizer class name.
	 * @param int    $post_id    The post ID.
	 * @param bool   $succeeded  Whether the vectors were written.
	 *
	 * @return void
	 */
	private static function record_attempt( string $vectorizer, int $post_id, bool $succeeded ): void {
		if ( $succeeded ) {
			delete_post_meta( $post_id, self::get_attempt_meta_key( $vectorizer ) );
		} else {
			update_post_meta( $post_id, self::get_attempt_meta_key( $vectorizer ), gmdate( 'Y-m-d H:i:s' ) );
		}
	}

	/**
	 * Updates or removes the vectorizer meta for a given post.
	 *
	 * @param string      $vectorizer Fully-qualified vectorizer class name.
	 * @param int         $post_id    The post ID.
	 * @param string|null $value      ISO-8601 datetime string when vectorized, or null to delete.
	 *
	 * @return void
	 */
	private static function create_or_delete_post_meta( string $vectorizer, int $post_id, $value ): void {
		$meta_key = self::get_post_meta_key( $vectorizer );
		if ( null === $value ) {
			delete_post_meta( $post_id, $meta_key );
		} else {
			update_post_meta( $post_id, $meta_key, $value );
		}
	}

	/**
	 * Deletes all post meta entries for a given vectorizer.
	 *
	 * @param string $vectorizer The vectorizer class name.
	 *
	 * @return void
	 */
	private static function delete_all_post_meta( string $vectorizer ): void {
		global $wpdb;

		$meta_key = self::get_post_meta_key( $vectorizer );

		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => $meta_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		// A full reindex retries every post now, the failed ones included.
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::get_attempt_meta_key( $vectorizer ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Determines whether the given vectorizer should be skipped for a specific post.
	 *
	 * @param string $vectorizer Fully-qualified vectorizer class name.
	 * @param int    $post_id    The post ID to check.
	 *
	 * @return bool True if the vectorizer should be skipped, false otherwise.
	 */
	private static function skip_vectorizer( string $vectorizer, int $post_id ): bool {
		$post_type = get_post_type( $post_id );
		/* @var Post_Vectorizer\Post_Abstract $vectorizer */ // phpcs:ignore Squiz.PHP.CommentedOutCode.Found, Squiz.Commenting.BlockComment.NoNewLine -- inline type hint for static analysis.
		if ( ! $vectorizer::is_supported_post_type( $post_type ) ) {
			return true;
		}

		/**
		 * Filters whether a post should be skipped by a specific vectorizer.
		 *
		 * @param bool   $skip    Whether to skip. Default false.
		 * @param int    $post_id The post ID.
		 * @param string $vectorizer The vectorizer class name.
		 */
		return (bool) apply_filters( 'creator_assistant_hub_skip_vectorizer', false, $post_id, $vectorizer );
	}
}
