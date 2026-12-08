<?php
/**
 * Plugin Name:       Quicky Scroll - 3D Interactive Scrolling Animations
 * Description:       Turn a short video into a full-screen animation that plays as visitors scroll, with captions, phone frames and a built-in Video to Frames converter.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Mosshive
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quicky-scroll
 */

namespace Quicky_Scroll;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';

/** Admin page slugs: Quicky Scroll (the guide) and Quicky Scroll > Video to Frames. */
const PAGE           = 'quicky-scroll';
const CONVERTER_PAGE = 'quicky-scroll-video';

/** Where the frame sets are stored. */
const SETS_OPTION = 'quicky_scroll_frame_sets';

/** Widest screen treated as a phone, in px. Matches the point where WordPress stacks columns. */
const PHONE_MAX = 781;

/** Scroll length per caption, in vh. */
const SPEEDS = [
	'slow'   => 200,
	'normal' => 150,
	'fast'   => 100,
];

/** How much the animation trails the scroll bar: the share of the remaining distance covered each frame. */
const SMOOTHING = [
	'none'   => 1,
	'low'    => 0.25,
	'medium' => 0.14,
	'high'   => 0.07,
];

/** Allowed choices; the first of each is the default. */
const CAPTION_POSITIONS        = [ 'bottom-left', 'bottom-center', 'center-left', 'center', 'top-left' ];
const MOBILE_CAPTION_POSITIONS = [ '', 'bottom', 'center', 'top' ];
const CAPTION_STYLES           = [ 'plain', 'panel', 'glass' ];
const CAPTION_EFFECTS          = [ 'slide', 'fade', 'zoom', 'blur' ];
const FITS                     = [ 'cover', 'contain' ];

register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );

require __DIR__ . '/includes/frame-sets.php';
require __DIR__ . '/includes/admin.php';
require __DIR__ . '/includes/guide.php';
require __DIR__ . '/includes/content.php';

add_action( 'init', function () {
	// One editor script for both blocks; plain JS against the editor's globals, no build step.
	wp_register_script(
		'quicky-scroll-editor',
		plugins_url( 'assets/editor.js', __FILE__ ),
		[ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-core-data', 'wp-element', 'wp-i18n', 'wp-api-fetch' ],
		VERSION,
		true
	);
	wp_set_script_translations( 'quicky-scroll-editor', 'quicky-scroll' );

	wp_add_inline_script(
		'quicky-scroll-editor',
		'window.quickyScrollEditor = ' . wp_json_encode( [
			'converterUrl' => admin_url( 'admin.php?page=' . CONVERTER_PAGE ),
			'guideUrl'     => admin_url( 'admin.php?page=' . PAGE ),
			'restPath'     => '/' . REST_NAMESPACE . '/frame-sets',
			'phoneMax'     => PHONE_MAX,
		] ) . ';',
		'before'
	);

	register_block_type( __DIR__ . '/blocks/hero' );
	register_block_type( __DIR__ . '/blocks/caption' );
} );

/** The blocks get their own group in the inserter. */
add_filter( 'block_categories_all', function ( $categories ) {
	foreach ( $categories as $category ) {
		if ( PAGE === $category['slug'] ) {
			return $categories;
		}
	}
	array_unshift( $categories, [
		'slug'  => PAGE,
		'title' => __( 'Quicky Scroll', 'quicky-scroll' ),
		'icon'  => null,
	] );
	return $categories;
} );

/** On activation: create the (unautoloaded) frame set list and offer the guide. */
function activate() {
	add_option( SETS_OPTION, [], '', false );
	set_transient( 'quicky_scroll_welcome', 1, DAY_IN_SECONDS );
}

/**
 * Where "Create a page with a hero" and "Use in a new page" go: a new page, or a
 * new post for people who can't make pages (Authors and Contributors).
 */
function new_hero_url( array $args = [] ) {
	$url = current_user_can( 'edit_pages' ) ? admin_url( 'post-new.php?post_type=page' ) : admin_url( 'post-new.php' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * The hero's settings, normalised.
 *
 * @param array $attributes Block attributes (defaults applied).
 * @return array
 */
function hero_settings( array $attributes ) {
	$a    = $attributes;
	$step = SPEEDS[ $a['scrollSpeed'] ?? '' ] ?? SPEEDS['normal'];
	return [
		'frames'                => ids( $a['frames'] ?? [] ),
		'mobileFrames'          => ids( $a['mobileFrames'] ?? [] ),
		'footageDescription'    => trim( (string) ( $a['footageDescription'] ?? '' ) ),
		'scrollHint'            => trim( (string) ( $a['scrollHint'] ?? '' ) ),
		'step'                  => $step,
		'mobileStep'            => SPEEDS[ $a['mobileScrollSpeed'] ?? '' ] ?? $step,
		'mobileFocus'           => percent( $a['mobileFocus'] ?? 50, 50 ),
		'mobileLite'            => flag( $a['mobileLite'] ?? false ),
		'mobileCaptionPosition' => choice( $a['mobileCaptionPosition'] ?? '', MOBILE_CAPTION_POSITIONS ),
		'captionPosition'       => choice( $a['captionPosition'] ?? '', CAPTION_POSITIONS ),
		'captionStyle'          => choice( $a['captionStyle'] ?? '', CAPTION_STYLES ),
		'captionEffect'         => choice( $a['captionEffect'] ?? '', CAPTION_EFFECTS ),
		'fit'                   => choice( $a['fit'] ?? '', FITS ),
		'smoothing'             => SMOOTHING[ $a['smoothing'] ?? '' ] ?? SMOOTHING['medium'],
		'reverse'               => flag( $a['reverse'] ?? false ),
		'overlay'               => percent( $a['overlay'] ?? 100, 100 ),
		'accentColor'           => (string) ( $a['accentColor'] ?? '' ),
		'showRail'              => flag( $a['showRail'] ?? true ),
		'fadeOut'               => flag( $a['fadeOut'] ?? true ),
		'stickyOffset'          => max( 0, (int) ( $a['stickyOffset'] ?? 0 ) ),
	];
}

/** Positive attachment IDs, in order. */
function ids( $value ) {
	return array_values( array_filter( array_map( 'absint', (array) $value ) ) );
}

/** A whole number from 0 to 100. */
function percent( $value, $default ) {
	return is_numeric( $value ) ? max( 0, min( 100, (int) round( $value ) ) ) : $default;
}

/** $value when it is one of $allowed, otherwise the first allowed value. */
function choice( $value, array $allowed ) {
	return in_array( $value, $allowed, true ) ? $value : $allowed[0];
}

/** Boolean from a block attribute; "0", 0 and "" count as false. */
function flag( $value ) {
	return ! in_array( $value, [ false, 0, '0', '', null ], true );
}

/**
 * Full-size URLs for attachment IDs, in order. Missing attachments are skipped.
 *
 * @param int[] $ids
 * @return string[]
 */
function frame_urls( array $ids ) {
	$urls = [];
	foreach ( $ids as $id ) {
		$url = wp_get_attachment_image_url( $id, 'full' );
		if ( $url ) {
			$urls[] = $url;
		}
	}
	return $urls;
}

/**
 * A CSS colour from a block's preset slug or custom value ('' when neither is set).
 *
 * @param string $slug   e.g. backgroundColor attribute.
 * @param string $custom e.g. style.color.background, or "var:preset|color|slug".
 */
function color_value( $slug, $custom ) {
	if ( is_string( $slug ) && '' !== $slug ) {
		return 'var(--wp--preset--color--' . sanitize_key( $slug ) . ')';
	}
	if ( ! is_string( $custom ) || '' === $custom ) {
		return '';
	}
	if ( 0 === strpos( $custom, 'var:preset|color|' ) ) {
		return 'var(--wp--preset--color--' . sanitize_key( substr( $custom, 17 ) ) . ')';
	}
	return preg_match( '/^[#a-zA-Z0-9(),.%\s-]+$/', $custom ) ? $custom : '';
}

/** "name:value;" pairs for an inline style attribute, skipping empty values. */
function css_vars( array $vars ) {
	$css = '';
	foreach ( $vars as $name => $value ) {
		if ( '' !== (string) $value ) {
			$css .= $name . ':' . $value . ';';
		}
	}
	return $css;
}

/** The Quicky Scroll mark (three stacked frames and a play triangle) as SVG markup. */
function icon_svg( $fill = 'currentColor' ) {
	return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="' . esc_attr( $fill ) . '" fill-rule="evenodd" aria-hidden="true">'
		. '<path d="M2 9h14v12H2zm1.5 1.5v9h11v-9z"/><path d="M5 6h14v12h-1.5V7.5H5z"/><path d="M8 3h14v12h-1.5V4.5H8z"/><path d="M7.5 12.5v5l4.25-2.5z"/></svg>';
}
