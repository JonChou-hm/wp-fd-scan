<?php
/**
 * List settings: defaults, reading the saved `wpsp_` post meta, sanitizing.
 *
 * Lists are stored exactly like WP Show Posts stored them: one post of type
 * `wp_show_posts` per list, one post meta row per setting, keys prefixed
 * `wpsp_`. PostShelf reads and writes the same keys with the same defaults.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default value for every free setting (same values as WP Show Posts 1.1.6).
 *
 * The legacy `wpsp_defaults` filter is applied too, so custom code written
 * for WP Show Posts keeps working.
 *
 * @return array Meta key => default value.
 */
function postshelf_get_defaults() {
	$defaults = array(
		'wpsp_author'                 => '',
		'wpsp_author_location'        => 'below-post',
		'wpsp_columns'                => 'col-6',
		'wpsp_columns_gutter'         => '2em',
		'wpsp_content_type'           => 'excerpt',
		'wpsp_date_location'          => 'below-title',
		'wpsp_exclude_current'        => false,
		'wpsp_excerpt_length'         => 30,
		'wpsp_post_id'                => '',
		'wpsp_exclude_post_id'        => '',
		'wpsp_ignore_sticky_posts'    => false,
		'wpsp_image'                  => true,
		'wpsp_image_alignment'        => 'center',
		'wpsp_image_height'           => '',
		'wpsp_image_location'         => 'below-title',
		'wpsp_image_width'            => '',
		'wpsp_include_title'          => true,
		'wpsp_title_element'          => 'h2',
		'wpsp_include_terms'          => false,
		'wpsp_include_author'         => false,
		'wpsp_include_date'           => true,
		'wpsp_include_comments'       => false,
		'wpsp_comments_location'      => 'below-post',
		'wpsp_inner_wrapper'          => 'article',
		'wpsp_inner_wrapper_class'    => '',
		'wpsp_inner_wrapper_style'    => '',
		'wpsp_itemtype'               => 'CreativeWork',
		'wpsp_meta_key'               => '',
		'wpsp_meta_value'             => '',
		'wpsp_offset'                 => 0,
		'wpsp_order'                  => 'DESC',
		'wpsp_orderby'                => 'date',
		'wpsp_pagination'             => false,
		'wpsp_post_meta_bottom_style' => 'stack',
		'wpsp_post_meta_top_style'    => 'inline',
		'wpsp_post_status'            => 'publish',
		'wpsp_post_type'              => 'post',
		'wpsp_posts_per_page'         => 10,
		'wpsp_read_more_text'         => '',
		'wpsp_tax_operator'           => 'IN',
		'wpsp_tax_term'               => '',
		'wpsp_taxonomy'               => 'category',
		'wpsp_terms_location'         => 'below-post',
		'wpsp_wrapper'                => 'section',
		'wpsp_wrapper_class'          => '',
		'wpsp_wrapper_style'          => '',
		'wpsp_no_results'             => __( 'Sorry, no posts were found.', 'postshelf' ),
		'wpsp_read_more_class'        => 'wp-show-posts-read-more',
	);

	$defaults = apply_filters( 'wpsp_defaults', $defaults ); // Legacy filter name, kept on purpose.
	return apply_filters( 'postshelf_defaults', $defaults );
}

/**
 * Read one saved setting, falling back to its default.
 *
 * Same rule as the original: if the meta row exists its value is used (even
 * an empty string), otherwise the default.
 *
 * @param int    $list_id List (post) ID.
 * @param string $key     Meta key, e.g. `wpsp_columns`.
 * @return mixed
 */
function postshelf_get_setting( $list_id, $key ) {
	$defaults = postshelf_get_defaults();

	if ( ! array_key_exists( $key, $defaults ) ) {
		return false;
	}

	return metadata_exists( 'post', $list_id, $key ) ? get_post_meta( $list_id, $key, true ) : $defaults[ $key ];
}

/**
 * Collect the raw (unsanitized) settings of a list, keyed without the prefix.
 *
 * Note: the original read `include_title`, `image`, `include_date` and
 * `include_comments` straight from post meta with no default, so a list that
 * never saved them shows them as "off". This is kept for identical output.
 *
 * @param int $list_id List ID.
 * @return array
 */
function postshelf_get_raw_settings( $list_id ) {
	$raw = array();

	foreach ( array_keys( postshelf_get_defaults() ) as $meta_key ) {
		$raw[ substr( $meta_key, 5 ) ] = postshelf_get_setting( $list_id, $meta_key );
	}

	foreach ( array( 'include_title', 'image', 'include_date', 'include_comments' ) as $key ) {
		$raw[ $key ] = get_post_meta( $list_id, 'wpsp_' . $key, true );
	}

	return $raw;
}

/**
 * Keep only characters that are safe inside a CSS length (e.g. `2em`, `calc(1em + 2px)`).
 *
 * @param string $value Raw value.
 * @return string
 */
function postshelf_sanitize_css_length( $value ) {
	return trim( preg_replace( '/[^a-zA-Z0-9.%()+\-*\/ ]/', '', (string) $value ) );
}

/**
 * Column values the stylesheet knows: `col-1` ... `col-12` and `col-20` (5 columns).
 *
 * The edit screen offers 1-5 columns, but lists edited with custom code may use any of these.
 *
 * @return array
 */
function postshelf_column_classes() {
	$classes = array( 'col-20' );
	for ( $i = 1; $i <= 12; $i++ ) {
		$classes[] = 'col-' . $i;
	}
	return $classes;
}

/**
 * Return $value if it is one of $allowed, otherwise $fallback.
 *
 * @param mixed $value    Value to check.
 * @param array $allowed  Allowed values.
 * @param mixed $fallback Fallback value.
 * @return mixed
 */
function postshelf_pick( $value, $allowed, $fallback ) {
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

/**
 * Allowed "order by" values. Comparison ignores case so `ID` and `id` both work.
 *
 * @param string $value Raw value.
 * @return string
 */
function postshelf_sanitize_orderby( $value ) {
	$allowed = array( 'none', 'ID', 'author', 'title', 'name', 'type', 'date', 'modified', 'parent', 'rand', 'comment_count', 'menu_order', 'meta_value', 'meta_value_num', 'post__in' );

	foreach ( $allowed as $option ) {
		if ( 0 === strcasecmp( (string) $value, $option ) ) {
			return $option;
		}
	}

	return 'date';
}

/**
 * Turn a space separated class string into a clean array of class names.
 *
 * @param string|array $value Classes.
 * @return array
 */
function postshelf_sanitize_classes( $value ) {
	$classes = is_array( $value ) ? $value : explode( ' ', (string) $value );
	return array_values( array_filter( array_map( 'sanitize_html_class', $classes ) ) );
}

/**
 * Sanitize a full raw settings array so it is safe to use for the query and output.
 *
 * @param array $raw     Raw settings (keys without the `wpsp_` prefix).
 * @param int   $list_id List ID.
 * @return array
 */
function postshelf_sanitize_settings( $raw, $list_id ) {
	$d   = postshelf_get_defaults();
	$raw = wp_parse_args( $raw, postshelf_get_raw_settings( $list_id ) );

	$locations = array( 'below-title', 'below-post' );
	$tags      = array( 'section', 'div', 'article', 'aside', 'ul', 'ol', 'li', 'main', 'header', 'footer', 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );

	$tax_term = $raw['tax_term'];
	if ( is_array( $tax_term ) ) {
		$tax_term = array_values( array_filter( array_map( 'sanitize_title', $tax_term ) ) );
	} else {
		$tax_term = sanitize_text_field( (string) $tax_term );
	}

	return array(
		'list_id'                => absint( $list_id ),
		'author'                 => sanitize_text_field( (string) $raw['author'] ),
		'columns'                => postshelf_pick( $raw['columns'], postshelf_column_classes(), $d['wpsp_columns'] ),
		'columns_gutter'         => postshelf_sanitize_css_length( $raw['columns_gutter'] ),
		'content_type'           => postshelf_pick( $raw['content_type'], array( 'excerpt', 'full', 'none' ), 'excerpt' ),
		'exclude_current'        => wp_validate_boolean( $raw['exclude_current'] ),
		'excerpt_length'         => absint( $raw['excerpt_length'] ),
		'post_id'                => sanitize_text_field( (string) $raw['post_id'] ),
		'exclude_post_id'        => sanitize_text_field( (string) $raw['exclude_post_id'] ),
		'ignore_sticky_posts'    => wp_validate_boolean( $raw['ignore_sticky_posts'] ),
		'include_title'          => wp_validate_boolean( $raw['include_title'] ),
		'title_element'          => postshelf_pick( $raw['title_element'], array( 'p', 'span', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), 'h2' ),
		'image'                  => wp_validate_boolean( $raw['image'] ),
		'image_location'         => postshelf_pick( $raw['image_location'], array( 'below-title', 'above-title' ), 'below-title' ),
		'image_alignment'        => postshelf_pick( $raw['image_alignment'], array( 'left', 'center', 'right' ), 'center' ),
		'image_height'           => absint( $raw['image_height'] ),
		'image_width'            => absint( $raw['image_width'] ),
		'include_author'         => wp_validate_boolean( $raw['include_author'] ),
		'author_location'        => postshelf_pick( $raw['author_location'], $locations, 'below-post' ),
		'include_terms'          => wp_validate_boolean( $raw['include_terms'] ),
		'terms_location'         => postshelf_pick( $raw['terms_location'], $locations, 'below-post' ),
		'include_date'           => wp_validate_boolean( $raw['include_date'] ),
		'date_location'          => postshelf_pick( $raw['date_location'], $locations, 'below-title' ),
		'include_comments'       => wp_validate_boolean( $raw['include_comments'] ),
		'comments_location'      => postshelf_pick( $raw['comments_location'], $locations, 'below-post' ),
		'inner_wrapper'          => postshelf_pick( $raw['inner_wrapper'], $tags, 'article' ),
		'inner_wrapper_class'    => postshelf_sanitize_classes( $raw['inner_wrapper_class'] ),
		'inner_wrapper_style'    => sanitize_text_field( (string) $raw['inner_wrapper_style'] ),
		'itemtype'               => preg_replace( '/[^A-Za-z]/', '', (string) $raw['itemtype'] ),
		'meta_key'               => sanitize_text_field( (string) $raw['meta_key'] ), // phpcs:ignore WordPress.DB.SlowDBQuery -- Setting name, not a query.
		'meta_value'             => sanitize_text_field( (string) $raw['meta_value'] ), // phpcs:ignore WordPress.DB.SlowDBQuery -- Setting name, not a query.
		'offset'                 => absint( $raw['offset'] ),
		'order'                  => postshelf_pick( strtoupper( (string) $raw['order'] ), array( 'ASC', 'DESC' ), 'DESC' ),
		'orderby'                => postshelf_sanitize_orderby( $raw['orderby'] ),
		'pagination'             => wp_validate_boolean( $raw['pagination'] ),
		'post_type'              => sanitize_key( $raw['post_type'] ),
		'post_status'            => sanitize_text_field( (string) $raw['post_status'] ),
		'posts_per_page'         => intval( $raw['posts_per_page'] ),
		'tax_operator'           => postshelf_pick( $raw['tax_operator'], array( 'IN', 'NOT IN', 'AND' ), 'IN' ),
		'tax_term'               => $tax_term,
		'taxonomy'               => sanitize_key( $raw['taxonomy'] ),
		'read_more_text'         => wp_kses_post( (string) $raw['read_more_text'] ),
		'wrapper'                => postshelf_pick( $raw['wrapper'], $tags, 'section' ),
		'wrapper_class'          => postshelf_sanitize_classes( $raw['wrapper_class'] ),
		'wrapper_style'          => sanitize_text_field( (string) $raw['wrapper_style'] ),
		'no_results'             => wp_kses_post( (string) $raw['no_results'] ),
		'post_meta_bottom_style' => postshelf_pick( $raw['post_meta_bottom_style'], array( 'stack', 'inline' ), 'stack' ),
		'post_meta_top_style'    => postshelf_pick( $raw['post_meta_top_style'], array( 'stack', 'inline' ), 'inline' ),
		'read_more_class'        => implode( ' ', postshelf_sanitize_classes( $raw['read_more_class'] ) ),
	);
}

/**
 * Build the final, sanitized settings for a list, including shortcode overrides.
 *
 * @param int          $list_id   List ID.
 * @param array|string $overrides Optional overrides, as array or query string
 *                                (`settings="columns=col-4&posts_per_page=3"`).
 * @return array
 */
function postshelf_get_list_settings( $list_id, $overrides = array() ) {
	$settings = postshelf_sanitize_settings( array(), $list_id );
	$settings = apply_filters( 'wpsp_settings', $settings ); // Legacy filter name.
	$settings = apply_filters( 'postshelf_settings', $settings, $list_id );

	if ( is_string( $overrides ) && '' !== $overrides ) {
		$parsed = array();
		wp_parse_str( html_entity_decode( $overrides ), $parsed );
		$overrides = $parsed;
	}

	if ( is_array( $overrides ) && $overrides ) {
		// Only known keys may be overridden, and they go through the same sanitizing.
		$overrides = array_intersect_key( $overrides, $settings );
		unset( $overrides['list_id'] );
		if ( $overrides ) {
			$clean    = postshelf_sanitize_settings( $overrides, $list_id );
			$settings = array_merge( $settings, array_intersect_key( $clean, $overrides ) );
		}
	}

	return $settings;
}
