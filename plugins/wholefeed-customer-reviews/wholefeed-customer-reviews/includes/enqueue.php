<?php
/**
 * Front-end assets: registered on every page, only enqueued where the
 * shortcode is actually rendered.
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register (not enqueue) the stylesheet and script.
 */
function wholefeed_register_assets() {

	if ( wp_style_is( 'wholefeed-style', 'registered' ) ) {
		return;
	}

	wp_register_style(
		'wholefeed-style',
		WHOLEFEED_URL . 'assets/css/reviews.css',
		array(),
		wholefeed_asset_version( 'assets/css/reviews.css' )
	);

	wp_register_script(
		'wholefeed-script',
		WHOLEFEED_URL . 'assets/js/reviews.js',
		array(),
		wholefeed_asset_version( 'assets/js/reviews.js' ),
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}
// On init (not wp_enqueue_scripts) so the block editor can reference the
// style handle from block.json as well.
add_action( 'init', 'wholefeed_register_assets', 5 );

/**
 * Enqueue the assets plus the settings-driven inline CSS. Safe to call
 * more than once and from inside the shortcode (late styles are printed
 * in the footer by WordPress).
 */
function wholefeed_enqueue_assets() {

	static $done = false;

	if ( $done ) {
		return;
	}

	$done = true;

	wholefeed_register_assets();

	wp_enqueue_style( 'wholefeed-style' );
	wp_add_inline_style( 'wholefeed-style', wholefeed_build_dynamic_css() );
	wp_enqueue_script( 'wholefeed-script' );
}

/**
 * When the current post's content contains the shortcode, enqueue early
 * so the stylesheet lands in <head> and the widget never flashes unstyled.
 * Shortcodes placed elsewhere (widgets, templates) are picked up by the
 * fallback call inside the shortcode handler.
 */
function wholefeed_maybe_enqueue_assets() {

	if ( ! is_singular() ) {
		return;
	}

	$post = get_post();

	if ( ! $post instanceof WP_Post ) {
		return;
	}

	$shortcodes = array( 'wholefeed_reviews', 'wholefeed_buttons', 'wholefeed_review', 'wholefeed_rating' );
	$blocks     = array( 'wholefeed/reviews', 'wholefeed/featured', 'wholefeed/rating' );
	$found      = false;

	// Pages written with an earlier version's names.
	if ( wholefeed_is_legacy_site() ) {
		$shortcodes = array_merge( $shortcodes, array_keys( wholefeed_legacy_shortcodes() ) );
		$blocks     = array_merge( $blocks, array( 'if-reviews/reviews', 'if-reviews/featured', 'if-reviews/rating' ) );
	}

	foreach ( $shortcodes as $tag ) {
		if ( has_shortcode( $post->post_content, $tag ) ) {
			$found = true;
			break;
		}
	}

	if ( ! $found ) {
		foreach ( $blocks as $block ) {
			if ( has_block( $block, $post ) ) {
				$found = true;
				break;
			}
		}
	}

	if ( $found ) {
		wholefeed_enqueue_assets();
	}
}
add_action( 'wp_enqueue_scripts', 'wholefeed_maybe_enqueue_assets' );

/**
 * Build the CSS variable block and the avatar colour cycle from settings.
 *
 * @return string
 */
function wholefeed_build_dynamic_css() {

	$options = wholefeed_get_options();

	$css  = '.if-reviews-wrap{';
	$css .= '--if-accent-color:' . esc_attr( $options['accent_color'] ) . ';';
	$css .= '--if-card-bg-color:' . esc_attr( $options['card_bg_color'] ) . ';';
	$css .= '--if-border-color:' . esc_attr( $options['border_color'] ) . ';';
	$css .= '--if-border-radius:' . absint( $options['border_radius'] ) . 'px;';
	$css .= '--if-text-color:' . esc_attr( $options['text_color'] ) . ';';
	$css .= '--if-meta-color:' . esc_attr( $options['meta_color'] ) . ';';
	$css .= '--if-accent-contrast:' . esc_attr( wholefeed_contrast_text( $options['accent_color'] ) ) . ';';

	if ( '' !== $options['star_color'] ) {
		$css .= '--if-star-color:' . esc_attr( $options['star_color'] ) . ';';
	}
	$css .= '}';

	// Dark card colours: always for the Dark scheme, and on dark devices for
	// "following the visitor's device". Printed for every site, since one
	// widget can pick a scheme of its own.
	$dark = '--if-card-bg-color:' . esc_attr( $options['dark_card_bg_color'] ) . ';'
		. '--if-border-color:' . esc_attr( $options['dark_border_color'] ) . ';'
		. '--if-text-color:' . esc_attr( $options['dark_text_color'] ) . ';'
		. '--if-meta-color:' . esc_attr( $options['dark_meta_color'] ) . ';';

	// Dark accent and star colours; blank ones inherit the light ones above.
	$dark_marks = '';
	if ( '' !== $options['dark_accent_color'] ) {
		$dark_marks .= '--if-accent-color:' . esc_attr( $options['dark_accent_color'] ) . ';'
			. '--if-accent-contrast:' . esc_attr( wholefeed_contrast_text( $options['dark_accent_color'] ) ) . ';';
	}
	if ( '' !== $options['dark_star_color'] ) {
		$dark_marks .= '--if-star-color:' . esc_attr( $options['dark_star_color'] ) . ';';
	}
	$dark .= $dark_marks;

	$css .= '.if-reviews-wrap.if-scheme-dark{' . $dark . '}';
	$css .= '@media (prefers-color-scheme: dark){.if-reviews-wrap.if-scheme-auto{' . $dark . '}}';

	// "Match my theme" takes its card colours from the page, but the dark
	// accent and star colours need to know when the theme is dark: when an
	// ancestor matches the dark-mode selectors (:is() skips any it can't
	// read), or with none set, when the device is in dark mode.
	if ( '' !== $dark_marks ) {
		$selector = wholefeed_sanitize_selector( $options['theme_dark_selector'] );
		$css     .= '' !== $selector
			? ':is(' . $selector . ') .if-reviews-wrap.if-scheme-theme{' . $dark_marks . '}'
			: '@media (prefers-color-scheme: dark){.if-reviews-wrap.if-scheme-theme{' . $dark_marks . '}}';
	}

	// One class per palette colour. Each card picks its class from a hash
	// of the reviewer's name (see wholefeed_avatar_index()).
	foreach ( wholefeed_get_avatar_colors( $options ) as $index => $hex ) {
		$css .= sprintf(
			'.if-reviews-wrap .if-avatar-color-%1$d{background:linear-gradient(135deg,#%2$s,%3$s);color:%4$s;}',
			$index,
			$hex,
			wholefeed_darken_hex( $hex, 0.15 ),
			wholefeed_contrast_text( $hex )
		);
	}

	return $css;
}
