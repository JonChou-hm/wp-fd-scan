<?php
/**
 * The page links at the bottom of the admin page's cards.
 *
 * One central list: each block or extension can have a Live Preview page and a
 * Documentation page on designorbital.com. A link left empty is not shown, so a
 * card without pages ends after its description.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the page links of each card.
 *
 * Blocks are keyed by block name, extensions by slug.
 *
 * @return array[] Arrays with `preview` and `docs` URLs, keyed by block name or extension slug.
 */
function dosb_get_card_link_list() {
	$links = array(
		// Blocks.
		'designorbital-starter-blocks/slider'           => array(
			'preview' => 'https://designorbital.com/wordpress-block/slider-block-wordpress/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/countdown'        => array(
			'preview' => 'https://designorbital.com/wordpress-block/countdown-timer-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/number-counter'   => array(
			'preview' => 'https://designorbital.com/wordpress-block/number-counter-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/image-comparison' => array(
			'preview' => 'https://designorbital.com/wordpress-block/image-comparison-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/search-popup'     => array(
			'preview' => 'https://designorbital.com/wordpress-block/search-popup-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/back-to-top'      => array(
			'preview' => 'https://designorbital.com/wordpress-block/back-to-top-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/progress-bar'     => array(
			'preview' => 'https://designorbital.com/wordpress-block/progress-bar-block-wordpress/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/rotating-badge'   => array(
			'preview' => 'https://designorbital.com/wordpress-block/rotating-badge-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/video-popup'      => array(
			'preview' => 'https://designorbital.com/wordpress-block/video-popup-block/',
			'docs'    => '',
		),
		'designorbital-starter-blocks/marquee'          => array(
			'preview' => 'https://designorbital.com/wordpress-block/marquee-block-wordpress/',
			'docs'    => '',
		),

		// Extensions, keyed by slug, e.g. 'z-index' => array( 'preview' => '', 'docs' => '' ).
		'post-slider'                                   => array(
			'preview' => 'https://designorbital.com/wordpress-block/post-slider-block/',
			'docs'    => '',
		),
		'fill-height'                                   => array(
			'preview' => '',
			'docs'    => '',
		),
		'todays-date'                                   => array(
			'preview' => '',
			'docs'    => '',
		),
		'post-marquee'                                  => array(
			'preview' => 'https://designorbital.com/wordpress-block/post-marquee-block/',
			'docs'    => '',
		),
		'term-marquee'                                  => array(
			'preview' => 'https://designorbital.com/wordpress-block/term-marquee-block/',
			'docs'    => '',
		),
	);

	/**
	 * Filters the page links of each card.
	 *
	 * @param array[] $links Arrays with `preview` and `docs` URLs, keyed by block name or extension slug.
	 */
	return (array) apply_filters( 'dosb_card_links', $links );
}

/**
 * Returns the non-empty page links of one card.
 *
 * @param string $id Block name or extension slug.
 * @return string[] URLs keyed by `preview` and `docs`; empty when the card has none.
 */
function dosb_get_card_links( $id ) {
	static $list = null;

	if ( null === $list ) {
		$list = dosb_get_card_link_list();
	}

	$links = array();

	foreach ( array( 'preview', 'docs' ) as $type ) {
		if ( ! empty( $list[ $id ][ $type ] ) ) {
			$links[ $type ] = esc_url_raw( $list[ $id ][ $type ] );
		}
	}

	return $links;
}
