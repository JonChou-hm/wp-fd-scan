<?php
/**
 * Canonical link: when the user is KEEPING Substack (link_intent = 'keep'), point
 * search engines at the original Substack post so the WordPress copy isn't treated
 * as duplicate content. When REPLACING Substack, canonical stays on WordPress and
 * the 301 redirect map (redirects.php) handles old links instead.
 *
 * Integrates with WordPress core and the two dominant SEO plugins (Yoast, Rank
 * Math), which otherwise own the canonical tag.
 *
 * @package toposeo-importer-for-substack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'toposub_canonical_url_for' ) ) {
	/**
	 * The Substack canonical URL for a post, when "keep Substack" is selected.
	 *
	 * @param int $post_id Post ID.
	 * @return string URL, or '' when not applicable.
	 */
	function toposub_canonical_url_for( $post_id ) {
		$s = toposub_settings();
		if ( 'keep' !== $s['link_intent'] ) {
			return '';
		}
		$url = get_post_meta( (int) $post_id, '_substack_url', true );
		return $url ? esc_url( $url ) : '';
	}
}

// WordPress core canonical (rel_canonical / wp_get_canonical_url).
add_filter(
	'get_canonical_url',
	function ( $canonical_url, $post ) {
		if ( $post && 'post' === $post->post_type ) {
			$url = toposub_canonical_url_for( $post->ID );
			if ( $url ) {
				return $url;
			}
		}
		return $canonical_url;
	},
	10,
	2
);

// Yoast SEO.
add_filter(
	'wpseo_canonical',
	function ( $canonical ) {
		if ( is_singular( 'post' ) ) {
			$url = toposub_canonical_url_for( get_queried_object_id() );
			if ( $url ) {
				return $url;
			}
		}
		return $canonical;
	}
);

// Rank Math.
add_filter(
	'rank_math/frontend/canonical',
	function ( $canonical ) {
		if ( is_singular( 'post' ) ) {
			$url = toposub_canonical_url_for( get_queried_object_id() );
			if ( $url ) {
				return $url;
			}
		}
		return $canonical;
	}
);
