<?php
/**
 * Eligible post type discovery, shared by Free and Pro.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\FeaturedImage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discovers which post types can receive a default featured image. Kept
 * separate from Module so Pro (or any extension needing the same list —
 * e.g. to add per-post-type settings) can reuse it instead of
 * re-implementing the discovery logic.
 */
final class PostTypes {

	/**
	 * Eligible public post types that support thumbnails.
	 *
	 * @return array<string,string> post_type => label
	 */
	public static function eligible(): array {

		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$eligible   = array();

		foreach ( $post_types as $post_type ) {
			if ( post_type_supports( $post_type->name, 'thumbnail' ) ) {
				$eligible[ $post_type->name ] = $post_type->labels->singular_name;
			}
		}

		/**
		 * Filters which post types are eligible for the default featured image.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string,string> $eligible post_type => label.
		 */
		return apply_filters( 'aiou_featured_image_eligible_post_types', $eligible );
	}
}
