<?php
/**
 * Taxonomy archive query (#547).
 *
 * A CPT here is registered with `exclude_from_search => true` — a portfolio item has no
 * business turning up among blog results — and its taxonomy is registered `public`, so
 * `/portfolio-category/residential/` is a real URL that returns 200.
 *
 * Those two facts fight. On a taxonomy archive with no `post_type` of its own, `WP_Query`
 * resolves the type list with `get_post_types( array( 'exclude_from_search' => false ) )`,
 * which is precisely the set this post type has just been left out of. The archive
 * therefore renders its title, its description, and nothing else — a term page that says
 * "Direct" over an empty state while six posts carry the term.
 *
 * Measured on Waypoint: `portfolio_categories=direct` returned 6 with an explicit
 * `post_type`, and 0 without.
 *
 * The fix is the smallest true one: on the main query, on a taxonomy archive, where the
 * taxonomy belongs to post types and the query named none, name them. Search is untouched
 * — that is what `exclude_from_search` is for and it keeps meaning it.
 *
 * @package MobiusStudio\SweipeWidgets\PostTypes
 */

namespace MobiusStudio\SweipeWidgets\PostTypes;

/**
 * Class TaxonomyArchiveQuery
 */
class TaxonomyArchiveQuery {

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'pre_get_posts', array( self::class, 'include_owning_post_types' ) );
	}

	/**
	 * Name the taxonomy's own post types on its archive.
	 *
	 * @param \WP_Query $query The query.
	 * @return void
	 */
	public static function include_owning_post_types( $query ): void {
		if ( is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || ! $query->is_tax() ) {
			return;
		}

		// A query that states its own post type has already answered the question.
		if ( ! empty( $query->get( 'post_type' ) ) ) {
			return;
		}

		$taxonomy = '';

		foreach ( (array) $query->get( 'tax_query' ) as $clause ) {
			if ( is_array( $clause ) && ! empty( $clause['taxonomy'] ) ) {
				$taxonomy = (string) $clause['taxonomy'];
				break;
			}
		}

		if ( '' === $taxonomy ) {
			$queried = $query->get_queried_object();

			if ( $queried instanceof \WP_Term ) {
				$taxonomy = $queried->taxonomy;
			}
		}

		$object = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : null;

		if ( ! $object || empty( $object->object_type ) ) {
			return;
		}

		/**
		 * Filter the post types a taxonomy archive lists.
		 *
		 * @param array<int, string> $post_types The taxonomy's own object types.
		 * @param string             $taxonomy   Taxonomy name.
		 */
		$post_types = apply_filters( 'sweipe_taxonomy_archive_post_types', array_values( $object->object_type ), $taxonomy );

		if ( ! empty( $post_types ) ) {
			$query->set( 'post_type', $post_types );
		}
	}
}
