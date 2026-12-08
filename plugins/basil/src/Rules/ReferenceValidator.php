<?php
/**
 * Rule reference validation boundary.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Validates WordPress objects referenced by rule leaves.
 */
interface ReferenceValidator {

	/**
	 * Determine whether an ID identifies public singular content.
	 *
	 * @param int $content_id Content object ID.
	 */
	public function is_public_content( int $content_id ): bool;

	/**
	 * Determine whether a post type is public.
	 *
	 * @param string $post_type Post type name.
	 */
	public function is_public_post_type( string $post_type ): bool;

	/**
	 * Determine whether an ID identifies a built-in category.
	 *
	 * @param int $category_id Category term ID.
	 */
	public function is_category( int $category_id ): bool;
}
