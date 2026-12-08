<?php
/**
 * Plugin Name:       Latest Posts by Author with content
 * Plugin URI:        https://wordpress.org/plugins/latest-posts-by-author-with-content/
 * Description:       List an author's latest posts with a short piece of each post's content, using the [latestbyauthor] shortcode.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            OpenSource Technologies
 * Author URI:        https://ost.agency/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       latest-posts-by-author-with-content
 *
 * @package LatestPostsByAuthorWithContent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve the author attribute (logins, IDs or nicenames, comma-separated) to user IDs.
 *
 * @param string $authors Raw attribute.
 * @return int[]
 */
function lpbawc_author_ids( $authors ) {
	$ids = array();
	foreach ( array_filter( array_map( 'trim', explode( ',', (string) $authors ) ) ) as $author ) {
		$user = get_user_by( 'login', $author );
		if ( ! $user ) {
			$user = get_user_by( 'slug', sanitize_title( $author ) );
		}
		if ( ! $user && ctype_digit( $author ) ) {
			$user = get_user_by( 'id', (int) $author );
		}
		if ( $user ) {
			$ids[] = (int) $user->ID;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Short plain-text preview of the current post's content.
 *
 * @param int $length Maximum characters.
 * @return string
 */
function lpbawc_preview( $length ) {
	$text = excerpt_remove_blocks( get_the_content( null, false ) );
	$text = wp_strip_all_tags( strip_shortcodes( $text ) );
	$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $text, ENT_QUOTES, get_bloginfo( 'charset' ) ) ) );
	return wp_html_excerpt( $text, $length, '…' );
}

/**
 * [latestbyauthor] shortcode.
 *
 * Attributes: author (login or list of logins), show (number of posts),
 * excerpt (true to also show the manual excerpt), length (characters of content).
 *
 * @param array|string $atts Attributes.
 * @return string
 */
function latest_posts_by_author( $atts ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- function name kept from 1.x for themes that call it.
	$current = get_post();
	$default = '';
	if ( $current && ( in_the_loop() || is_singular() ) ) {
		// Inside a post, default to that post's author, as in 1.x.
		$default = get_the_author_meta( 'user_login', $current->post_author );
	}

	$atts = shortcode_atts(
		array(
			'author'  => $default,
			'show'    => 5,
			'excerpt' => 'false',
			'length'  => 200,
		),
		$atts,
		'latestbyauthor'
	);

	$author_ids = lpbawc_author_ids( $atts['author'] );
	if ( ! $author_ids ) {
		return '';
	}

	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'has_password'        => false,
		'author__in'          => $author_ids,
		'posts_per_page'      => min( max( absint( $atts['show'] ), 1 ), 50 ),
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);
	if ( $current && is_singular() ) {
		$args['post__not_in'] = array( $current->ID ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- one ID.
	}

	$query = new WP_Query( $args );
	if ( ! $query->have_posts() ) {
		return '';
	}

	$length       = min( max( absint( $atts['length'] ), 20 ), 2000 );
	$show_excerpt = in_array( strtolower( trim( (string) $atts['excerpt'] ) ), array( 'true', 'yes', '1' ), true );

	wp_enqueue_style( 'latestbyauthor' );

	$html = '<ul class="latestbyauthor">';
	while ( $query->have_posts() ) {
		$query->the_post();
		$title = get_the_title();
		$link  = get_permalink();

		$html .= '<li>';
		$html .= '<h4><a href="' . esc_url( $link ) . '">' . esc_html( wp_strip_all_tags( $title ) ) . '</a></h4>';

		$preview = lpbawc_preview( $length );
		if ( '' !== $preview ) {
			$html .= '<p>' . esc_html( $preview ) . ' <a class="latestbyauthor-more" href="' . esc_url( $link ) . '">'
				. esc_html__( 'Read more', 'latest-posts-by-author-with-content' )
				. '<span class="screen-reader-text"> ' . esc_html( wp_strip_all_tags( $title ) ) . '</span></a></p>';
		}
		if ( $show_excerpt && has_excerpt() ) {
			$html .= '<p class="latestbyauthor-excerpt">' . esc_html( get_the_excerpt() ) . '</p>';
		}
		$html .= '</li>';
	}
	wp_reset_postdata();

	return $html . '</ul>';
}
add_shortcode( 'latestbyauthor', 'latest_posts_by_author' );

/**
 * Minimal styles so the hidden "Read more" context stays hidden in any theme.
 */
function lpbawc_register_styles() {
	wp_register_style( 'latestbyauthor', false, array(), '2.0.0' );
	wp_add_inline_style( 'latestbyauthor', '.latestbyauthor .screen-reader-text{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(1px,1px,1px,1px);clip-path:inset(50%);white-space:nowrap}' );
}
add_action( 'init', 'lpbawc_register_styles' );
