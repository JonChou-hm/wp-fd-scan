<?php
/**
 * Template variable replacement.
 *
 * @package EMIANO_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Resolves template variables. */
class EMIANO_SEO_Variables {
	/** Strip markup and normalize whitespace.
	 * @param string $text Input text.
	 */
	public static function clean( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
	}

	/** Return values for the query or an editor post.
	 * @param WP_Post|null $post Editor post, if any.
	 */
	public static function values( $post = null ) {
		$settings = EMIANO_SEO_Settings::get();
		$values   = array_fill_keys( array( '%title%', '%excerpt%', '%category%', '%term_description%', '%author%', '%date%', '%page%', '%search%' ), '' );
		$values['%sitename%'] = get_bloginfo( 'name' );
		$values['%catchphrase%'] = get_bloginfo( 'description' );
		$values['%tagline%'] = $values['%catchphrase%'];
		$values['%sep%'] = $settings['separator'];
		$editing = $post instanceof WP_Post;
		if ( ! $editing && ( is_singular() || ( is_home() && ! is_front_page() ) ) ) {
			$post = get_queried_object();
		}
		if ( $post instanceof WP_Post ) {
			$values['%title%'] = $post->post_title;
			$excerpt = $post->post_excerpt;
			if ( '' === trim( $excerpt ) ) {
				$excerpt = self::clean( strip_shortcodes( $post->post_content ) );
				$limit = '' === $settings['description_length'] ? EMIANO_SEO_Settings::length_defaults()['description_length'] : $settings['description_length'];
				$excerpt = function_exists( 'mb_substr' ) ? mb_substr( $excerpt, 0, $limit, 'UTF-8' ) : implode( '', array_slice( preg_split( '//u', $excerpt, -1, PREG_SPLIT_NO_EMPTY ), 0, $limit ) );
			}
			$values['%excerpt%'] = $excerpt;
			$categories = get_the_category( $post->ID );
			if ( $categories ) {
				usort( $categories, static function ( $a, $b ) { return $a->term_id <=> $b->term_id; } );
				$values['%category%'] = $categories[0]->name;
			}
			$values['%author%'] = get_the_author_meta( 'display_name', EMIANO_SEO_Settings::effective_author_id( $post ) );
			$values['%date%'] = get_the_date( get_option( 'date_format' ), $post );
		} elseif ( ! $editing ) {
			$object = get_queried_object();
			if ( is_category() || is_tag() || is_tax() ) {
				$values['%title%'] = $object->name;
				$values['%term_description%'] = wp_strip_all_tags( $object->description );
				$values['%category%'] = is_category() ? $object->name : '';
			} elseif ( is_author() ) {
				$values['%title%'] = $object->display_name;
				$values['%author%'] = $object->display_name;
			} elseif ( is_post_type_archive() ) {
				$values['%title%'] = $object->labels->name;
			} elseif ( is_date() ) {
				add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
				$values['%title%'] = wp_strip_all_tags( get_the_archive_title() );
				remove_filter( 'get_the_archive_title_prefix', '__return_empty_string' );
			} elseif ( is_front_page() ) {
				$values['%title%'] = get_bloginfo( 'name' );
			}
		}
		if ( ! $editing ) {
			$page = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
			/* translators: %d: Page number. */
			$values['%page%'] = $page > 1 ? sprintf( __( 'Page %d', 'emiano-seo' ), $page ) : '';
			$values['%search%'] = is_search() ? get_search_query( false ) : '';
		}
		return $values;
	}

	/** Replace known variables only.
	 * @param string $template Template.
	 * @param array|null $values Optional prepared values.
	 */
	public static function replace( $template, $values = null ) {
		$values = null === $values ? self::values() : $values;
		$text = self::clean( strtr( $template, $values ) );
		$separator = isset( $values['%sep%'] ) ? $values['%sep%'] : '';
		if ( '' !== $separator ) {
			$pattern = preg_quote( $separator, '/' );
			$text = preg_replace_callback( '/(?:' . $pattern . ')(?:\s*(?:' . $pattern . '))+/u', static function () use ( $separator ) { return $separator; }, $text );
			$text = preg_replace( '/^(?:' . $pattern . ')\s*|\s*(?:' . $pattern . ')$/u', '', $text );
		}
		return trim( $text );
	}
}
