<?php
/**
 * WordPress object reference validation for cache rules.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use WP_Post;
use WP_Post_Type;
use WP_Term;

/**
 * Confirms that stored rule references target public WordPress objects.
 */
final class WordPressReferenceValidator implements ReferenceValidator {

	/**
	 * Determine whether an ID identifies published public content.
	 *
	 * @param int $content_id Content object ID.
	 */
	public function is_public_content( int $content_id ): bool {
		$post = get_post( $content_id );

		return $post instanceof WP_Post
			&& 'publish' === $post->post_status
			&& $this->is_public_post_type( $post->post_type );
	}

	/**
	 * Determine whether a post type is publicly queryable.
	 *
	 * @param string $post_type Post type name.
	 */
	public function is_public_post_type( string $post_type ): bool {
		$type = get_post_type_object( $post_type );

		return $type instanceof WP_Post_Type
			&& ( true === $type->public || true === $type->publicly_queryable );
	}

	/**
	 * Determine whether an ID identifies a built-in category term.
	 *
	 * @param int $category_id Category term ID.
	 */
	public function is_category( int $category_id ): bool {
		$term = get_term( $category_id, 'category' );

		return $term instanceof WP_Term && 'category' === $term->taxonomy;
	}
}
