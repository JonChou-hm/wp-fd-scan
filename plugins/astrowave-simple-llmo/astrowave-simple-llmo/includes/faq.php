<?php
/**
 * FAQ data (one set per page) and the shortcode that displays it.
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the post types of the site's own content types: public custom post types
 * with their own pages, such as products or works. Blog posts, pages and media are not included.
 * Post types left out of search (such as page builder templates) are internal, so they are left out too.
 *
 * @return string[]
 */
function simple_llmo_custom_post_types() {
	$types = get_post_types(
		array(
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => false,
			'_builtin'            => false,
		)
	);

	/**
	 * Filters the custom post types that get the FAQ editor and are listed in llms.txt.
	 *
	 * @param string[] $types Post type names. Default: all public custom post types.
	 */
	$types = apply_filters( 'simple_llmo_custom_post_types', array_values( $types ) );
	return array_values( array_diff( array_map( 'strval', (array) $types ), array( 'post', 'page', 'attachment' ) ) );
}

/**
 * Returns the post types that can have an FAQ: pages and the custom post types.
 * Blog posts are left out on purpose (they get BlogPosting).
 *
 * @return string[]
 */
function simple_llmo_faq_post_types() {
	return array_merge( array( 'page' ), simple_llmo_custom_post_types() );
}

/**
 * Returns the FAQ items registered for a page.
 *
 * @param int $post_id Page ID.
 * @return array<int, array{q:string,a:string}>
 */
function simple_llmo_get_faq( $post_id ) {
	$raw = get_post_meta( $post_id, '_simple_llmo_faq', true );
	if ( ! is_array( $raw ) ) {
		return array();
	}

	$items = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) || empty( $row['q'] ) || empty( $row['a'] ) ) {
			continue;
		}
		if ( ! is_string( $row['q'] ) || ! is_string( $row['a'] ) ) {
			continue;
		}
		$items[] = array(
			'q' => $row['q'],
			'a' => $row['a'],
		);
	}
	return $items;
}

/**
 * Returns the FAQ title (heading shown above the list) of a page.
 *
 * @param int $post_id Page ID.
 * @return string Empty when no title is set.
 */
function simple_llmo_get_faq_title( $post_id ) {
	$title = get_post_meta( $post_id, '_simple_llmo_faq_title', true );
	return is_string( $title ) ? $title : '';
}

/**
 * Whether the FAQ of a page is temporarily hidden (both on the page and in the structured data).
 *
 * @param int $post_id Page ID.
 * @return bool
 */
function simple_llmo_is_faq_hidden( $post_id ) {
	return (bool) get_post_meta( $post_id, '_simple_llmo_faq_hidden', true );
}

/**
 * Builds the visible FAQ (title + list) of a page.
 * The visible text and the structured data come from the same saved data.
 *
 * @param int $post_id Page ID.
 * @return string HTML, or an empty string when there is nothing to show.
 */
function simple_llmo_render_faq_html( $post_id ) {
	if ( ! $post_id || post_password_required( $post_id ) || simple_llmo_is_faq_hidden( $post_id ) ) {
		return '';
	}

	$items = simple_llmo_get_faq( $post_id );
	if ( ! $items ) {
		return '';
	}

	// Loaded only on pages that show an FAQ (printed in the footer).
	wp_enqueue_style( 'simple-llmo-faq', plugins_url( 'assets/faq.css', SIMPLE_LLMO_FILE ), array(), SIMPLE_LLMO_VERSION );

	$html  = '<div class="simple-llmo-faq-wrap">';
	$title = simple_llmo_get_faq_title( $post_id );
	if ( '' !== $title ) {
		$html .= '<h2 class="simple-llmo-faq-title">' . esc_html( $title ) . '</h2>';
	}
	$html .= '<dl class="simple-llmo-faq">';
	foreach ( $items as $item ) {
		$html .= '<dt>' . esc_html( $item['q'] ) . '</dt>';
		$html .= '<dd>' . nl2br( esc_html( $item['a'] ) ) . '</dd>';
	}
	$html .= '</dl></div>';

	return $html;
}

/**
 * Shortcode [simple_llmo_faq]: shows the FAQ where the shortcode is placed.
 *
 * @return string
 */
function simple_llmo_faq_shortcode() {
	return simple_llmo_render_faq_html( (int) get_the_ID() );
}
add_shortcode( 'simple_llmo_faq', 'simple_llmo_faq_shortcode' );

/**
 * Shows the FAQ at the end of the page automatically.
 * When the content has [simple_llmo_faq], the FAQ is shown there instead, so it appears only once.
 *
 * @param string $content Page content.
 * @return string
 */
function simple_llmo_append_faq( $content ) {
	if ( ! is_singular( simple_llmo_faq_post_types() ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}

	$post = get_post();
	if ( ! $post || (int) $post->ID !== (int) get_queried_object_id() ) {
		return $content;
	}
	if ( has_shortcode( $post->post_content, 'simple_llmo_faq' ) ) {
		return $content;
	}

	return $content . simple_llmo_render_faq_html( (int) $post->ID );
}
// After wpautop (10) and do_shortcode (11), so the FAQ markup is not altered.
add_filter( 'the_content', 'simple_llmo_append_faq', 20 );
