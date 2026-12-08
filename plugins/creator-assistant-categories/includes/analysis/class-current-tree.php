<?php
/**
 * The categories the plugin manages now, as the naming model sees them.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Protected_Branches;
use WP_Post;
use WP_Query;
use WP_Term;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the trees of categories the naming model gets besides the new
 * groups: the categories the plugin applied last time, the ones made by hand
 * and the protected ones.
 *
 * Design decisions (agreed with the user): a new analysis must not reshuffle
 * the categories with small changes, because a category deleted and created
 * again loses its address, description, SEO data and menu items. The model
 * sees the current categories and points a group to one of them when they
 * mean the same thing (Tree_Namer, existing_id). A category made by hand and
 * not protected is offered the same way, as a suggestion: the model may adopt
 * it as a topic or leave it, and then it is deleted. The protected ones are
 * listed with name and structure but no id: they are service categories, and
 * the model must neither use them as a group nor name a group after them.
 */
final class Current_Tree {

	public const MAX_TITLES = 5;
	// Hand-made categories offered to the model: the request and its queries
	// (one per category) must not grow with a site's old categories.
	public const MAX_MANUAL = 100;

	/**
	 * The managed categories as nested nodes, each with its term ID as a
	 * string, its name, the titles of a few of its articles and its children.
	 *
	 * The default category is never offered: the plugin never marks it as
	 * managed (Category_Applier::create_terms()), and the query leaves it out
	 * even if another tool did.
	 *
	 * @param callable $title_of fn( int $post_id ): string.
	 *
	 * @return array<int, array{id: string, name: string, sample_titles: string[], children: array}>
	 */
	public static function build( callable $title_of ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'meta_key'   => Config::MANAGED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the categories of one tree, read once per analysis.
			)
		);

		return self::tree_of( self::without( $terms, array( (int) get_option( 'default_category' ) ) ), $title_of );
	}

	/**
	 * The categories made by hand that are not protected, as nested nodes
	 * shaped like build()'s: suggestions for the analysis.
	 *
	 * @param callable $title_of fn( int $post_id ): string.
	 *
	 * @return array<int, array{id: string, name: string, sample_titles: string[], children: array}>
	 */
	public static function build_manual( callable $title_of ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);

		$managed = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_key'   => Config::MANAGED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the categories of one tree, read once per analysis.
			)
		);

		$left_out = array_merge(
			is_array( $managed ) ? array_map( 'intval', $managed ) : array(),
			Protected_Branches::all(),
			array( (int) get_option( 'default_category' ) )
		);

		$offered = self::without( $terms, $left_out );

		// The ones with most articles: the others cannot be adopted, and go like
		// any hand-made category the model does not keep.
		if ( count( $offered ) > self::MAX_MANUAL ) {
			uasort(
				$offered,
				static function ( WP_Term $a, WP_Term $b ): int {
					return $b->count <=> $a->count;
				}
			);

			$offered = array_slice( $offered, 0, self::MAX_MANUAL, true );
		}

		return self::tree_of( $offered, $title_of );
	}

	/**
	 * The protected categories as nested nodes with their name and children
	 * only: no id and no titles, since the model cannot use them.
	 *
	 * @return array<int, array{name: string, children: array}>
	 */
	public static function build_protected(): array {
		$protected = Protected_Branches::all();

		if ( array() === $protected ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'include'    => $protected,
			)
		);

		return self::tree_of( self::without( $terms, array() ), null );
	}

	/**
	 * The terms of a query by ID, without the ones left out.
	 *
	 * @param mixed $terms    get_terms() result.
	 * @param int[] $left_out Term IDs to skip.
	 *
	 * @return array<int, WP_Term>
	 */
	private static function without( $terms, array $left_out ): array {
		$left_out = array_flip( $left_out );
		$by_id    = array();

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( $term instanceof WP_Term && ! isset( $left_out[ $term->term_id ] ) ) {
				$by_id[ $term->term_id ] = $term;
			}
		}

		return $by_id;
	}

	/**
	 * Nested nodes from a flat list of categories.
	 *
	 * @param array<int, WP_Term> $by_id    Categories by ID.
	 * @param callable|null       $title_of fn( int $post_id ): string, null for nodes without id and titles.
	 *
	 * @return array
	 */
	private static function tree_of( array $by_id, ?callable $title_of ): array {
		// Before the first application there is nothing to keep, and the post
		// types below need not be read.
		if ( array() === $by_id ) {
			return array();
		}

		$children = array();

		foreach ( $by_id as $term_id => $term ) {
			// A category whose parent is not in the list (one of another kind)
			// is shown at the top: the model only needs its meaning.
			$parent                = isset( $by_id[ $term->parent ] ) ? (int) $term->parent : 0;
			$children[ $parent ][] = $term_id;
		}

		$context = array(
			'children' => $children,
			'terms'    => $by_id,
			'title_of' => $title_of,
			// Read once: the list goes through a Hub filter.
			'types'    => null === $title_of ? array() : Config::category_post_types(),
		);

		return self::nodes( 0, $context, array() );
	}

	/**
	 * The nodes under one parent.
	 *
	 * @param int              $parent_id Parent term ID, 0 at the top.
	 * @param array            $context   children (parent ID => child IDs), terms (by ID), title_of (null for no ids and titles), types.
	 * @param array<int, bool> $visited   Term IDs on the current path.
	 *
	 * @return array
	 */
	private static function nodes( int $parent_id, array $context, array $visited ): array {
		$nodes = array();

		foreach ( $context['children'][ $parent_id ] ?? array() as $term_id ) {
			// A broken hierarchy (a loop written by another plugin) must not
			// hang the naming.
			if ( isset( $visited[ $term_id ] ) ) {
				continue;
			}

			// Decoded like the titles: WordPress stores "&" as "&amp;".
			$name     = html_entity_decode( $context['terms'][ $term_id ]->name, ENT_QUOTES, 'UTF-8' );
			$children = self::nodes( $term_id, $context, $visited + array( $term_id => true ) );

			if ( null === $context['title_of'] ) {
				$nodes[] = array(
					'name'     => $name,
					'children' => $children,
				);
				continue;
			}

			$nodes[] = array(
				'id'            => (string) $term_id,
				'name'          => $name,
				'sample_titles' => array_map( $context['title_of'], self::sample_ids( $term_id, $context['types'] ) ),
				'children'      => $children,
			);
		}

		return $nodes;
	}

	/**
	 * The latest articles directly in a category (not in its children, which
	 * they describe), to tell the model what the category is about.
	 *
	 * @param int      $term_id Term ID.
	 * @param string[] $types   Post types the plugin categorizes.
	 *
	 * @return int[]
	 */
	private static function sample_ids( int $term_id, array $types ): array {
		// An empty list would make WP_Query fall back to posts.
		if ( array() === $types ) {
			return array();
		}

		// One query per category: a blog's tree has a few dozen of them, and
		// the naming runs once per analysis, in a cron job. Whole posts, not
		// IDs: the query fills the post cache the titles are read from.
		$query = new WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'category__in'           => array( $term_id ),
				'posts_per_page'         => self::MAX_TITLES,
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$ids = array();

		foreach ( $query->posts as $post ) {
			if ( $post instanceof WP_Post ) {
				$ids[] = $post->ID;
			}
		}

		return $ids;
	}
}
