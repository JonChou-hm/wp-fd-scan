<?php
/**
 * Functions for theme developers.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'creator_assistant_categories_get_primary' ) ) {
	/**
	 * The primary category of a post: the topic category Creator Assistant
	 * Categories chose for it (or the one set in Yoast SEO, when it is active).
	 *
	 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
	 *
	 * @return WP_Term|null The category, null when the post has none.
	 */
	function creator_assistant_categories_get_primary( $post = null ): ?WP_Term {
		return CreatorAssistantCategories\Categories\Primary_Category::get_term( $post );
	}
}
