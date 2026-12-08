<?php
/**
 * Module: image loading in post content.
 *
 * First image: no lazy loading, fetchpriority="high" (likely LCP).
 * Following images: loading="lazy" and decoding="async" unless already set.
 * Only attributes are added at display time; the stored content is never changed.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adjusts <img> loading attributes.
 *
 * @param string $content Post content.
 * @return string
 */
function gk360_image_loading( $content ) {
	if ( is_admin() || is_feed() || ! is_string( $content ) || false === stripos( $content, '<img' ) ) {
		return $content;
	}
	$n = 0;
	return (string) preg_replace_callback(
		'/<img\b[^>]*>/i',
		function ( $m ) use ( &$n ) {
			$img = $m[0];
			++$n;
			if ( 1 === $n ) {
				$img = (string) preg_replace( '/\s+loading\s*=\s*(["\'])lazy\1/i', '', $img );
				if ( ! preg_match( '/\bfetchpriority\s*=/i', $img ) ) {
					$img = (string) preg_replace( '/^<img\b/i', '<img fetchpriority="high"', $img );
				}
				return $img;
			}
			if ( ! preg_match( '/\bloading\s*=/i', $img ) ) {
				$img = (string) preg_replace( '/^<img\b/i', '<img loading="lazy"', $img );
			}
			if ( ! preg_match( '/\bdecoding\s*=/i', $img ) ) {
				$img = (string) preg_replace( '/^<img\b/i', '<img decoding="async"', $img );
			}
			return $img;
		},
		$content
	);
}
add_filter( 'the_content', 'gk360_image_loading', 999 );
