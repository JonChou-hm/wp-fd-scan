<?php
/**
 * The Pro-only blocks and extensions shown as locked cards on the admin page.
 *
 * A listed item that is not installed gets a locked card with an upgrade link.
 * The Pro plugin has the real item, so it shows its normal card instead.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOSB_UPGRADE_URL', 'https://designorbital.com/wordpress-plugin/designorbital-starter-blocks-plugin/' );

/**
 * Returns the Pro-only blocks to promote.
 *
 * @return array[] Cards with `name`, `title`, `description` and `group`.
 */
function dosb_get_promo_blocks() {
	$blocks = array(
		array(
			'name'        => 'designorbital-starter-blocks/search-popup',
			'title'       => __( 'Search Popup', 'designorbital-starter-blocks' ),
			'description' => __( 'Show a search icon that opens the WordPress search form in a popup.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Navigation', 'designorbital-starter-blocks' ),
		),
		array(
			'name'        => 'designorbital-starter-blocks/video-popup',
			'title'       => __( 'Video Popup', 'designorbital-starter-blocks' ),
			'description' => __( 'Show a play button that opens a video in a popup: a YouTube or Vimeo link, or a video from the Media Library.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Content', 'designorbital-starter-blocks' ),
		),
		array(
			'name'        => 'designorbital-starter-blocks/marquee',
			'title'       => __( 'Marquee', 'designorbital-starter-blocks' ),
			'description' => __( 'Move logos, text or any blocks across the screen in an endless loop, sideways or up and down.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Content', 'designorbital-starter-blocks' ),
		),
	);

	/**
	 * Filters the Pro-only blocks to promote.
	 *
	 * @param array[] $blocks Cards with `name`, `title`, `description` and `group`.
	 */
	return (array) apply_filters( 'dosb_promo_blocks', $blocks );
}

/**
 * Returns the Pro-only extensions to promote.
 *
 * @return array[] Cards with `slug`, `title`, `description` and `group`.
 */
function dosb_get_promo_extensions() {
	$extensions = array(
		array(
			'slug'        => 'post-slider',
			'title'       => __( 'Post Slider', 'designorbital-starter-blocks' ),
			'description' => __( 'Turn the posts of a Query Loop, of any post type, into a slider.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Query Loop', 'designorbital-starter-blocks' ),
		),
		array(
			'slug'        => 'post-marquee',
			'title'       => __( 'Post Marquee', 'designorbital-starter-blocks' ),
			'description' => __( 'Move the posts of a Query Loop, of any post type, across the screen in an endless marquee.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Query Loop', 'designorbital-starter-blocks' ),
		),
		array(
			'slug'        => 'term-marquee',
			'title'       => __( 'Term Marquee', 'designorbital-starter-blocks' ),
			'description' => __( 'Move the categories, tags or other terms of a Terms Query across the screen in an endless marquee.', 'designorbital-starter-blocks' ),
			'group'       => __( 'Query Loop', 'designorbital-starter-blocks' ),
		),
	);

	/**
	 * Filters the Pro-only extensions to promote.
	 *
	 * @param array[] $extensions Cards with `slug`, `title`, `description` and `group`.
	 */
	return (array) apply_filters( 'dosb_promo_extensions', $extensions );
}

/**
 * Returns the items of a promo list that are not installed, as locked cards.
 *
 * @param array[]  $promos    Promo items.
 * @param string   $key       The field that identifies an item.
 * @param string[] $installed Identifiers of the installed items.
 * @return array[] Locked cards.
 */
function dosb_get_locked_cards( $promos, $key, $installed ) {
	$cards = array();

	foreach ( $promos as $promo ) {
		if ( ! in_array( $promo[ $key ], $installed, true ) ) {
			$cards[] = array_merge(
				array( 'group' => __( 'General', 'designorbital-starter-blocks' ) ),
				$promo,
				array(
					'enabled' => false,
					'locked'  => true,
					'links'   => dosb_get_card_links( $promo[ $key ] ),
				)
			);
		}
	}

	return $cards;
}

/**
 * Returns the URL of the "Upgrade to Pro" links on the admin page and the
 * Plugins screen, or an empty string where they are not shown.
 *
 * @return string Upgrade URL, or an empty string.
 */
function dosb_get_upgrade_link() {
	/**
	 * Filters the URL of the "Upgrade to Pro" links. Empty hides them.
	 *
	 * @param string $url Upgrade URL.
	 */
	return (string) apply_filters( 'dosb_upgrade_link', DOSB_UPGRADE_URL );
}

/**
 * Adds a bold "Upgrade to Pro" link to the plugin's row on the Plugins screen.
 *
 * @param string[] $links Action links of the plugin's row.
 * @return string[] Action links.
 */
function dosb_plugin_upgrade_link( $links ) {
	$url = dosb_get_upgrade_link();

	if ( '' === $url ) {
		return $links;
	}

	$links['dosb-upgrade'] = sprintf(
		'<a href="%1$s" target="_blank" rel="noopener noreferrer" style="font-weight:700">%2$s<span class="screen-reader-text"> %3$s</span></a>',
		esc_url( $url ),
		esc_html__( 'Upgrade to Pro', 'designorbital-starter-blocks' ),
		esc_html__( '(opens in a new tab)', 'designorbital-starter-blocks' )
	);

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( DOSB_FILE ), 'dosb_plugin_upgrade_link' );
