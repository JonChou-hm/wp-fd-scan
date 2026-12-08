<?php
/**
 * Puts new posts in a category.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Categories;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Protected_Branches;
use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Post_Vectorizer;
use CreatorAssistantHub\Features\Post_Vectorizer\Post_Summary;
use CreatorAssistantHub\Features\Settings as Hub_Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When Hub has vectorized a post that has no category of this plugin yet,
 * gives it the topic category of its nearest neighbour that has one, as its
 * primary category. Design decisions (agreed with the user): a post changes
 * category only with a new full analysis; between analyses a new post simply
 * joins the topic of the most similar post, and only one: the neighbour's
 * primary category, never its protected categories (they are not topics).
 * The post keeps its own protected categories.
 */
final class New_Post_Assigner {

	public const NEIGHBOURS = 10;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'creator_assistant_hub_post_vectorized', array( self::class, 'maybe_assign' ) );
		add_filter( 'creator_assistant_planner_pro_can_set_categories', array( self::class, 'planner_can_set_categories' ), 10, 2 );
	}

	/**
	 * Handles creator_assistant_planner_pro_can_set_categories: tells Planner
	 * Pro to leave the categories of a new article to this plugin.
	 *
	 * Design decision (user, 2026-10-09): false only when this plugin can
	 * really assign a category once the article is published (Hub's service
	 * active with the terms accepted, a tree already applied, a post type it
	 * places), not just because it is active: otherwise the article would
	 * stay in the default category. Planner Pro sets the categories on the
	 * draft, before this plugin acts: a category it picks outside the tree of
	 * this plugin would be replaced anyway.
	 *
	 * @param mixed $can_set What Planner Pro, or another plugin, decided.
	 * @param mixed $post    The article (WP_Post), or null for new articles in general.
	 *
	 * @return mixed False when this plugin assigns the categories, the received value otherwise.
	 */
	public static function planner_can_set_categories( $can_set, $post = null ) {
		if ( null !== $post && ! $post instanceof WP_Post ) {
			return $can_set;
		}

		$post_type = $post instanceof WP_Post ? $post->post_type : 'post';

		if ( ! in_array( $post_type, Config::category_post_types(), true ) || ! self::has_managed_categories() || ! Hub_Settings::is_service_active() ) {
			return $can_set;
		}

		return false;
	}

	/**
	 * Handles creator_assistant_hub_post_vectorized.
	 *
	 * @param mixed $post The vectorized post (any value another plugin passes).
	 *
	 * @return void
	 */
	public static function maybe_assign( $post ): void {
		if ( ! $post instanceof WP_Post || ! Config::is_categorizable_post( $post->ID ) ) {
			return;
		}

		// Hub fires this hook even when the summary failed or was skipped.
		if ( '' === (string) get_post_meta( $post->ID, Post_Vectorizer::get_post_meta_key( Post_Summary::class ), true ) ) {
			return;
		}

		if ( array() !== self::managed_categories( $post->ID ) || ! self::has_managed_categories() ) {
			return;
		}

		$collection = Config::summary_collection();
		$point      = Qdrant_Client::get_point( $collection, $post->ID );
		$vector     = is_array( $point['vector'] ?? null ) ? $point['vector'] : null;

		if ( null === $vector ) {
			return;
		}

		$neighbours = Qdrant_Client::query_points(
			$collection,
			$vector,
			self::NEIGHBOURS,
			false,
			array(
				'must'     => array(
					array(
						'key'   => 'post_type',
						'match' => array( 'any' => Config::category_post_types() ),
					),
				),
				'must_not' => array( array( 'has_id' => array( $post->ID ) ) ),
			)
		);

		$protected = Protected_Branches::all();

		foreach ( $neighbours as $neighbour ) {
			$neighbour_id = (int) ( $neighbour['id'] ?? 0 );
			$categories   = self::managed_categories( $neighbour_id );

			if ( array() === $categories ) {
				continue;
			}

			// One topic: the neighbour's primary category, or its first one
			// when it has no primary (a second category added by hand).
			$primary = Primary_Category::get( $neighbour_id );
			$topic   = in_array( $primary, $categories, true ) ? $primary : $categories[0];

			// The topic replaces the other categories, but the protected ones
			// (Category_Protection) stay: the owner put the post there.
			$kept = array_intersect( array_map( 'intval', wp_get_post_categories( $post->ID ) ), $protected );

			$set = wp_set_post_categories( $post->ID, array_values( array_unique( array_merge( array( $topic ), $kept ) ) ) );

			if ( false !== $set && ! is_wp_error( $set ) ) {
				Primary_Category::set( $post->ID, $topic );
			}

			return;
		}
	}

	/**
	 * The post's topic categories created by this plugin.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return int[]
	 */
	private static function managed_categories( int $post_id ): array {
		$managed = array();
		$default = (int) get_option( 'default_category' );

		foreach ( wp_get_post_categories( $post_id ) as $term_id ) {
			// WordPress gives every new post the default category: it never
			// means the post was placed by this plugin, even when an older
			// version marked it as managed. A protected category is never
			// managed, so a post that has only protected categories still
			// gets its topic.
			if ( $default !== (int) $term_id && '' !== (string) get_term_meta( (int) $term_id, Config::MANAGED_META, true ) ) {
				$managed[] = (int) $term_id;
			}
		}

		return $managed;
	}

	/**
	 * Whether categories were ever applied on this site.
	 *
	 * @return bool
	 */
	private static function has_managed_categories(): bool {
		// Two rows: one of them may be the default category, which never
		// counts as managed (see managed_categories()).
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 2,
				'meta_key'   => Config::MANAGED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- two rows, cached by WordPress.
			)
		);

		return is_array( $terms ) && array() !== array_diff( array_map( 'intval', $terms ), array( (int) get_option( 'default_category' ) ) );
	}
}
