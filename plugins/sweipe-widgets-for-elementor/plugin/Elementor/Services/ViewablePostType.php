<?php
/**
 * Post types a public widget may list.
 *
 * The query widgets' Post Type control offers the public post types, but the saved
 * value is only a string, and Elementor lets roles without `unfiltered_html` save
 * widget settings. Passed straight to WP_Query, `shop_coupon` lists coupon codes
 * (the coupon IS its title) and other private types disclose their titles the same
 * way. The render path therefore re-checks the saved value against what WordPress
 * itself considers viewable.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Services;

/**
 * Resolves a saved post-type setting to a viewable post type.
 */
final class ViewablePostType {

	/**
	 * The saved post type when it is viewable, otherwise the fallback.
	 *
	 * Attachments are refused as well: they are viewable, but no control offers them
	 * (`AbstractWidget::get_post_types()` and `PostRows::post_type_choices()` both drop
	 * them), so a saved `attachment` did not come from the UI.
	 *
	 * @param mixed  $post_type The saved setting.
	 * @param string $fallback  What to query instead. Default 'post'.
	 * @return string
	 */
	public static function resolve( $post_type, string $fallback = 'post' ): string {
		if (
			is_string( $post_type )
			&& '' !== $post_type
			&& 'attachment' !== $post_type
			&& post_type_exists( $post_type )
			&& is_post_type_viewable( $post_type )
		) {
			return $post_type;
		}

		return $fallback;
	}
}
