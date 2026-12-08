<?php
/**
 * Shared helper functions.
 *
 * @package RankProSEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'rank_pro_seo_get_option' ) ) {
	/**
	 * Read a Rank Pro SEO option.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	function rank_pro_seo_get_option( string $key, $default = null ) {
		$options = get_option( 'rank_pro_seo_options', array() );
		return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
	}
}

if ( ! function_exists( 'rank_pro_seo_update_option' ) ) {
	/**
	 * Update a Rank Pro SEO option.
	 *
	 * @param string $key   Option key.
	 * @param mixed  $value Option value.
	 * @return void
	 */
	function rank_pro_seo_update_option( string $key, $value ): void {
		$options         = get_option( 'rank_pro_seo_options', array() );
		$options[ $key ] = $value;
		update_option( 'rank_pro_seo_options', $options, false );
	}
}

if ( ! function_exists( 'rank_pro_seo_is_module_enabled' ) ) {
	/**
	 * Whether a module is enabled.
	 *
	 * @param string $module Module slug.
	 * @return bool
	 */
	function rank_pro_seo_is_module_enabled( string $module ): bool {
		$modules = rank_pro_seo_get_option( 'modules', array() );
		if ( empty( $modules ) ) {
			return true;
		}

		return ! empty( $modules[ $module ] );
	}
}

if ( ! function_exists( 'rank_pro_seo_replace_vars' ) ) {
	/**
	 * Replace SEO template variables.
	 *
	 * @param string  $template Template.
	 * @param WP_Post $post     Post object.
	 * @return string
	 */
	function rank_pro_seo_replace_vars( string $template, WP_Post $post ): string {
		$category = '';
		$terms    = get_the_terms( $post, 'category' );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$category = $terms[0]->name;
		}

		$vars = array(
			'%title%'     => get_the_title( $post ),
			'%sitename%'  => get_bloginfo( 'name' ),
			'%separator%' => rank_pro_seo_get_option( 'separator', '-' ),
			'%category%'  => $category,
			'%author%'    => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'%date%'      => get_the_date( '', $post ),
			'%excerpt%'   => wp_strip_all_tags( get_the_excerpt( $post ) ),
			'%term%'      => $category,
		);

		return trim( strtr( $template, $vars ) );
	}
}

if ( ! function_exists( 'rank_pro_seo_breadcrumbs' ) ) {
	/**
	 * Render breadcrumbs.
	 *
	 * @return string
	 */
	function rank_pro_seo_breadcrumbs(): string {
		return \RankProSEO\Frontend\Breadcrumbs::render();
	}
}
