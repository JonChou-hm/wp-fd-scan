<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Shared WPInsight block inserter category.
 *
 * Other WPInsight plugins may define wpinsight_register_block_category().
 * This plugin does not declare that name. Its own callback is prefixed.
 *
 * @package WPInsight
 */

if ( ! defined( 'WPINSIGHT_BLOCK_CATEGORY_SLUG' ) ) {
	define( 'WPINSIGHT_BLOCK_CATEGORY_SLUG', 'wpinsight' );
}

if ( ! function_exists( 'dvply_register_block_category' ) ) {
	/**
	 * Register the WPInsight category once.
	 *
	 * @param mixed $categories Block categories from core.
	 * @return mixed
	 */
	function dvply_register_block_category( $categories ) {
		if ( ! is_array( $categories ) ) {
			return $categories;
		}

		$slug = defined( 'WPINSIGHT_BLOCK_CATEGORY_SLUG' ) ? WPINSIGHT_BLOCK_CATEGORY_SLUG : 'wpinsight';

		foreach ( $categories as $category ) {
			if ( is_array( $category ) && isset( $category['slug'] ) && $slug === $category['slug'] ) {
				return $categories;
			}
		}

		array_unshift(
			$categories,
			array(
				'slug'  => $slug,
				'title' => 'WPInsight',
				'icon'  => null,
			)
		);

		return $categories;
	}

	add_filter( 'block_categories_all', 'dvply_register_block_category', 5 );
}
