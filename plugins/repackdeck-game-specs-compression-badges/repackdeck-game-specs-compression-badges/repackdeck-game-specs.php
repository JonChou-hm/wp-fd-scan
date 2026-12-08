<?php
/**
 * Plugin Name: RepackDeck Game Specs & Compression Badges
 * Plugin URI:  https://repackdeck.com/en/embed
 * Description: Embed live auto-updating PC, PS5, Xbox, and clean mobile game compression badges and release widgets from RepackDeck.
 * Version:     1.0.0
 * Author:      RepackDeck
 * Author URI:  https://repackdeck.com/en
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: repackdeck-game-specs-compression-badges
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode: [repackdeck_badge slug="cyberpunk-2077" style="repack"]
 */
function repackdeck_badge_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'slug'  => 'cyberpunk-2077',
			'style' => 'repack',
			'link'  => 'false',
		),
		$atts,
		'repackdeck_badge'
	);

	$slug  = sanitize_title( $atts['slug'] );
	$style = in_array( $atts['style'], array( 'repack', 'savings', 'compression', 'deck', 'steamdeck', 'trainer', 'hltb', 'safety' ), true ) ? $atts['style'] : 'repack';
	if ( empty( $slug ) ) {
		return '';
	}

	$badge_url = esc_url( 'https://repackdeck.com/api/badge/' . rawurlencode( $slug ) . '?style=' . rawurlencode( $style ) );
	$img_html  = sprintf(
		'<img src="%s" alt="%s" loading="lazy" decoding="async" style="height:22px;width:auto;vertical-align:middle;" />',
		$badge_url,
		esc_attr( ucwords( str_replace( '-', ' ', $slug ) ) . ' Specs Badge' )
	);

	if ( 'true' === strtolower( (string) $atts['link'] ) ) {
		$game_url = esc_url( 'https://repackdeck.com/en/game/' . rawurlencode( $slug ) );
		return sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', $game_url, $img_html );
	}

	return $img_html;
}
add_shortcode( 'repackdeck_badge', 'repackdeck_badge_shortcode' );

/**
 * Shortcode: [repackdeck_releases platform="all" theme="dark" limit="8"]
 */
function repackdeck_releases_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'platform' => 'all',
			'theme'    => 'dark',
			'limit'    => '8',
			'height'   => '360',
		),
		$atts,
		'repackdeck_releases'
	);

	$platform = in_array( $atts['platform'], array( 'all', 'ps5', 'xbox', 'mobile' ), true ) ? $atts['platform'] : 'all';
	$theme    = 'light' === strtolower( (string) $atts['theme'] ) ? 'light' : 'dark';
	$limit    = max( 3, min( 20, intval( $atts['limit'] ) ) );
	$height   = max( 220, min( 760, intval( $atts['height'] ) ) );

	$src = esc_url(
		add_query_arg(
			array(
				'platform' => $platform,
				'theme'    => $theme,
				'limit'    => $limit,
			),
			'https://repackdeck.com/api/widget/repacks'
		)
	);

	return sprintf(
		'<iframe src="%s" title="%s" width="100%%" height="%d" loading="lazy" sandbox="allow-popups allow-popups-to-escape-sandbox" style="border:0;border-radius:12px;overflow:hidden;"></iframe>',
		$src,
		esc_attr__( 'RepackDeck Live Game Specs Widget', 'repackdeck-game-specs-compression-badges' ),
		$height
	);
}
add_shortcode( 'repackdeck_releases', 'repackdeck_releases_shortcode' );
