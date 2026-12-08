<?php
/**
 * Plugin Name:       Economicium Widget
 * Plugin URI:        https://economicium.com/embed
 * Description:        Embed Economicium's free economic-news and live market-mood widgets with a simple [economicium] shortcode.
 * Version:           1.0.1
 * Requires at least: 5.0
 * Requires PHP:      7.2
 * Author:            Economicium
 * Author URI:        https://economicium.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       economicium-widget
 *
 * This plugin renders a small widget by loading a script (or iframe) from
 * economicium.com. It stores nothing and sends no personal data. See readme.txt
 * for the external-service disclosure required by the WordPress.org guidelines.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'ECONOMICIUM_ORIGIN', 'https://economicium.com' );

/**
 * Allowed category slugs (kept in sync with the site).
 *
 * @return string[]
 */
function economicium_categories() {
	return array(
		'markets', 'smart-money', 'tech', 'crypto', 'macro', 'banking',
		'energy', 'commodities', 'forex', 'real-estate', 'business',
	);
}

/**
 * Register the remote widget script so shortcodes can enqueue it on demand.
 *
 * The 5th argument is an array on WordPress 6.3+ (to request the `async`
 * loading strategy); on older versions it is read as a truthy `$in_footer`, so
 * the script simply loads in the footer without the async hint. Either way it
 * is enqueued the proper way via wp_enqueue_script().
 */
function economicium_register_assets() {
	wp_register_script(
		'economicium-embed',
		ECONOMICIUM_ORIGIN . '/embed.js',
		array(),
		'1.0.1',
		array(
			'in_footer' => true,
			'strategy'  => 'async',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'economicium_register_assets' );

/**
 * [economicium] shortcode.
 *
 * Attributes:
 *   type      "latest" (default) or "mood"
 *   category  a category slug (e.g. "crypto"); empty = all
 *   theme     "light" (default) or "dark"
 *   limit     1-8 stories (default 5); latest only
 *   title     custom heading
 *   mode      "script" (default, includes a link back) or "iframe" (most portable)
 *
 * @param array $atts Shortcode attributes.
 * @return string HTML.
 */
function economicium_widget_shortcode( $atts ) {
	$a = shortcode_atts(
		array(
			'type'     => 'latest',
			'category' => '',
			'theme'    => 'light',
			'limit'    => '5',
			'title'    => '',
			'mode'     => 'script',
		),
		$atts,
		'economicium'
	);

	$type     = ( 'mood' === $a['type'] ) ? 'mood' : 'latest';
	$theme    = ( 'dark' === $a['theme'] ) ? 'dark' : 'light';
	$limit    = max( 1, min( 8, (int) $a['limit'] ) );
	$category = preg_replace( '/[^a-z0-9\-]/', '', strtolower( $a['category'] ) );
	if ( $category && ! in_array( $category, economicium_categories(), true ) ) {
		$category = '';
	}
	$origin = esc_url( ECONOMICIUM_ORIGIN );

	// iframe mode: works even where scripts are stripped. The link lives inside
	// the frame (great for reach; no host-page link equity).
	if ( 'iframe' === $a['mode'] ) {
		$qs = array();
		if ( 'mood' === $type ) {
			$qs[] = 'type=mood';
		}
		if ( $category ) {
			$qs[] = 'category=' . rawurlencode( $category );
		}
		if ( 'dark' === $theme ) {
			$qs[] = 'theme=dark';
		}
		if ( 'latest' === $type && 5 !== $limit ) {
			$qs[] = 'limit=' . $limit;
		}
		$query  = $qs ? '?' . implode( '&', $qs ) : '';
		$height = ( 'mood' === $type ) ? 250 : ( 96 + $limit * 48 + 44 );

		return sprintf(
			'<iframe src="%s" width="360" height="%d" style="border:0;overflow:hidden;max-width:100%%" title="Economicium widget" loading="lazy"></iframe>',
			esc_url( ECONOMICIUM_ORIGIN . '/embed/widget' . $query ),
			(int) $height
		);
	}

	// Script mode (default): enqueue embed.js the WordPress way, and pass the
	// per-widget options as data-* attributes on the mount div (embed.js reads
	// them from there, so one enqueued script can power several widgets). The
	// <a> is a real, crawlable link back to Economicium.
	wp_enqueue_script( 'economicium-embed' );

	$attrs = ' data-type="' . esc_attr( $type ) . '"';
	if ( $category ) {
		$attrs .= ' data-category="' . esc_attr( $category ) . '"';
	}
	if ( 'dark' === $theme ) {
		$attrs .= ' data-theme="dark"';
	}
	if ( 'latest' === $type ) {
		$attrs .= ' data-limit="' . (int) $limit . '"';
	}
	if ( '' !== $a['title'] ) {
		$attrs .= ' data-title="' . esc_attr( wp_strip_all_tags( $a['title'] ) ) . '"';
	}

	return '<div class="economicium-embed"' . $attrs . '><a href="' . $origin . '">Economicium: economic news, in minutes</a></div>';
}
add_shortcode( 'economicium', 'economicium_widget_shortcode' );
