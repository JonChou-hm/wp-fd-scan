<?php
/**
 * Module: front page preload hints for resources the browser cannot discover early
 * (CSS background images, web fonts). Uses the core wp_preload_resources filter.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the configured URLs to the front page preload list.
 *
 * @param array $resources Preload resources.
 * @return array
 */
function gk360_preload_resources( $resources ) {
	if ( is_admin() || is_feed() || ! is_front_page() ) {
		return $resources;
	}
	$s = gk360_settings();
	foreach ( array_filter( array_map( 'trim', explode( "\n", (string) $s['preload_urls'] ) ) ) as $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( preg_match( '/\.woff2$/i', $path ) ) {
			$resources[] = array(
				'href'        => $url,
				'as'          => 'font',
				'type'        => 'font/woff2',
				'crossorigin' => 'anonymous',
			);
		} else {
			$resources[] = array(
				'href'          => $url,
				'as'            => 'image',
				'fetchpriority' => 'high',
			);
		}
	}
	return $resources;
}
add_filter( 'wp_preload_resources', 'gk360_preload_resources' );
