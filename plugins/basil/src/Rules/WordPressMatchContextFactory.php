<?php
/**
 * WordPress query adapter for rule matching.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use InvalidArgumentException;
use WP_Post;
use WP_Post_Type;
use WP_Term;

/**
 * Translates the resolved main query into pure matching facts.
 */
final class WordPressMatchContextFactory {

	/**
	 * Create request facts after WordPress has resolved the main query.
	 *
	 * Invalid or incomplete request state returns null so callers can bypass
	 * caching safely.
	 */
	public function create(): ?MatchContext {
		$path = $this->request_path();
		if ( null === $path ) {
			return null;
		}

		$content_id      = null;
		$post_type       = null;
		$category_depths = array();
		$queried_object  = get_queried_object();

		if ( is_singular() && $queried_object instanceof WP_Post ) {
			$content_id = (int) $queried_object->ID;
			$post_type  = $queried_object->post_type;
			$this->add_post_categories( $content_id, $post_type, $category_depths );
		} elseif ( is_post_type_archive() && $queried_object instanceof WP_Post_Type ) {
			$post_type = $queried_object->name;
		} elseif ( is_home() ) {
			$post_type = 'post';
		}

		if (
			is_category()
			&& $queried_object instanceof WP_Term
			&& 'category' === $queried_object->taxonomy
		) {
			$this->add_category( (int) $queried_object->term_id, $category_depths );
		}

		try {
			return new MatchContext( $path, $content_id, $post_type, $category_depths );
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * Read and validate the queryless request path.
	 */
	private function request_path(): ?string {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return null;
		}

		$request_uri = sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		if (
			! hash_equals( wp_unslash( $_SERVER['REQUEST_URI'] ), $request_uri )
			|| str_contains( $request_uri, '\\' )
		) {
			return null;
		}

		$path = wp_parse_url( $request_uri, PHP_URL_PATH );

		if ( ! is_string( $path ) ) {
			return null;
		}

		return '' === $path ? '/' : $path;
	}

	/**
	 * Add directly assigned categories and each of their ancestors.
	 *
	 * @param int             $content_id     Singular content ID.
	 * @param string          $post_type      Singular post type.
	 * @param array<int, int> $category_depths Accumulated category depths.
	 */
	private function add_post_categories(
		int $content_id,
		string $post_type,
		array &$category_depths
	): void {
		if ( ! is_object_in_taxonomy( $post_type, 'category' ) ) {
			return;
		}

		$terms = get_the_terms( $content_id, 'category' );
		if ( ! is_array( $terms ) ) {
			return;
		}

		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term && 'category' === $term->taxonomy ) {
				$this->add_category( (int) $term->term_id, $category_depths );
			}
		}
	}

	/**
	 * Add a category and its hierarchy with root-relative depths.
	 *
	 * @param int             $category_id     Direct or queried category ID.
	 * @param array<int, int> $category_depths Accumulated category depths.
	 */
	private function add_category( int $category_id, array &$category_depths ): void {
		if ( 1 > $category_id ) {
			return;
		}

		$ancestors                       = get_ancestors( $category_id, 'category', 'taxonomy' );
		$category_depths[ $category_id ] = count( $ancestors );
		$ancestor_count                  = count( $ancestors );

		foreach ( $ancestors as $index => $ancestor_id ) {
			$ancestor_id = (int) $ancestor_id;
			if ( 1 > $ancestor_id ) {
				continue;
			}

			$category_depths[ $ancestor_id ] = $ancestor_count - $index - 1;
		}
	}
}
