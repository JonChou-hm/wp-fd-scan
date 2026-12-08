<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Articles created with Elementor widgets already show their title in a
 * Heading widget (H1). This class removes the title printed by the theme, so
 * that the page has a single H1.
 *
 * Only the articles created by this plugin with Elementor are concerned.
 */
class Theme_Title {

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'maybe_hide' ) );
	}

	private static function applies( $post_id ) {
		return $post_id
			&& Elementor_Builder::is_active()
			&& metadata_exists( 'post', $post_id, '_flow_assistant_seo_language' )
			&& metadata_exists( 'post', $post_id, '_elementor_data' );
	}

	public static function maybe_hide() {
		if ( is_admin() || ! is_singular( 'post' ) || ! Settings::get()['hide_theme_title'] ) {
			return;
		}
		if ( ! self::applies( (int) get_queried_object_id() ) ) {
			return;
		}

		// OceanWP: the title inside the post, and the page header bar.
		add_filter(
			'ocean_blog_single_elements_positioning',
			function ( $elements ) {
				return is_array( $elements ) ? array_values( array_diff( $elements, array( 'title' ) ) ) : $elements;
			}
		);
		add_filter( 'ocean_display_page_header', '__return_false' );

		// Astra, GeneratePress, Hello Elementor.
		add_filter( 'astra_the_title_enabled', '__return_false' );
		add_filter( 'generate_show_title', '__return_false' );
		add_filter( 'hello_elementor_page_title', '__return_false' );

		// Other themes: hide the usual title elements.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_css' ), 99 );
	}

	public static function enqueue_css() {
		wp_register_style( 'flow-assistant-seo-title', false, array(), FLOW_ASSISTANT_SEO_VERSION );
		wp_enqueue_style( 'flow-assistant-seo-title' );
		wp_add_inline_style(
			'flow-assistant-seo-title',
			'.single .entry-header > .entry-title,'
			. '.single .entry-header > h1.entry-title,'
			. '.single .single-post-title,'
			. '.single .wp-block-post-title'
			. '{display:none !important;}'
		);
	}
}
