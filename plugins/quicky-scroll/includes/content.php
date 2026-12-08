<?php
/**
 * Ready-made content: block patterns for the inserter, and the starter page that
 * "Use in a new page" / "Create a page with a hero" open with the hero already in place.
 */

namespace Quicky_Scroll;

defined( 'ABSPATH' ) || exit;

/** A parsed block that serialize_block() can turn into editor markup. */
function block( $name, array $attrs = [], $html = '', array $inner = [] ) {
	return [
		'blockName'    => $name,
		'attrs'        => $attrs,
		'innerBlocks'  => $inner,
		'innerHTML'    => $html,
		'innerContent' => [ $html ],
	];
}

/** A block whose only content is its inner blocks (the hero and the caption save nothing else). */
function wrapper_block( $name, array $attrs, array $inner ) {
	$content = [ "\n" ];
	foreach ( $inner as $unused ) {
		$content[] = null;
		$content[] = "\n";
	}
	return [
		'blockName'    => $name,
		'attrs'        => $attrs,
		'innerBlocks'  => $inner,
		'innerHTML'    => str_repeat( "\n", count( $content ) - count( $inner ) ),
		'innerContent' => $content,
	];
}

function heading_block( $text ) {
	return block( 'core/heading', [], "\n" . '<h2 class="wp-block-heading">' . esc_html( $text ) . '</h2>' . "\n" );
}

function paragraph_block( $text ) {
	return block( 'core/paragraph', [], "\n" . '<p>' . esc_html( $text ) . '</p>' . "\n" );
}

function button_block( $text ) {
	$button = block( 'core/button', [], "\n" . '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button">' . esc_html( $text ) . '</a></div>' . "\n" );
	return [
		'blockName'    => 'core/buttons',
		'attrs'        => [],
		'innerBlocks'  => [ $button ],
		'innerHTML'    => "\n" . '<div class="wp-block-buttons"></div>' . "\n",
		'innerContent' => [ "\n" . '<div class="wp-block-buttons">', null, '</div>' . "\n" ],
	];
}

/**
 * Hero markup from a list of captions.
 *
 * @param array $attrs    Hero attributes.
 * @param array $captions Each [ label, heading, text, button text or '' ].
 */
function hero_markup( array $attrs, array $captions ) {
	$inner = [];
	foreach ( $captions as $caption ) {
		$blocks = [ heading_block( $caption[1] ), paragraph_block( $caption[2] ) ];
		if ( ! empty( $caption[3] ) ) {
			$blocks[] = button_block( $caption[3] );
		}
		$inner[] = wrapper_block( 'quicky-scroll/caption', '' !== $caption[0] ? [ 'label' => $caption[0] ] : [], $blocks );
	}
	return serialize_block( wrapper_block( 'quicky-scroll/hero', $attrs, $inner ) );
}

/** The captions of the "scroll story" layout, also used for starter pages. */
function story_captions() {
	return [
		[ __( 'Begin', 'quicky-scroll' ), __( 'A story told by scrolling', 'quicky-scroll' ), __( 'Visitors move through your footage at their own pace, one caption at a time.', 'quicky-scroll' ), '' ],
		[ __( 'Closer', 'quicky-scroll' ), __( 'Every detail, in sequence', 'quicky-scroll' ), __( 'Show the moments that matter: a route, a process, a place coming into view.', 'quicky-scroll' ), '' ],
		[ __( 'Arrive', 'quicky-scroll' ), __( 'Ready when they are', 'quicky-scroll' ), __( 'Finish with the one thing you want visitors to do next.', 'quicky-scroll' ), __( 'Get started', 'quicky-scroll' ) ],
	];
}

add_action( 'init', function () {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}
	register_block_pattern_category( 'quicky-scroll', [
		'label'       => __( 'Quicky Scroll', 'quicky-scroll' ),
		'description' => __( 'Full-screen scroll animations. Pick your frames after inserting.', 'quicky-scroll' ),
	] );

	$patterns = [
		'quicky-scroll/scroll-story'      => [
			'title'       => __( 'Scroll story: three captions', 'quicky-scroll' ),
			'description' => __( 'Captions in the bottom left that slide in one after another, with progress steps on the right.', 'quicky-scroll' ),
			'content'     => hero_markup( [], story_captions() ),
		],
		'quicky-scroll/title-reveal'      => [
			'title'       => __( 'Title reveal: centred', 'quicky-scroll' ),
			'description' => __( 'A large centred title that zooms in, then a second caption with a button.', 'quicky-scroll' ),
			'content'     => hero_markup(
				[ 'captionPosition' => 'center', 'captionEffect' => 'zoom', 'showRail' => false ],
				[
					[ '', __( 'Make an entrance', 'quicky-scroll' ), __( 'Keep scrolling to see more.', 'quicky-scroll' ), '' ],
					[ '', __( 'Worth the scroll', 'quicky-scroll' ), __( 'Say what makes this place, product or idea special.', 'quicky-scroll' ), __( 'Find out more', 'quicky-scroll' ) ],
				]
			),
		],
		'quicky-scroll/product-spotlight' => [
			'title'       => __( 'Product spotlight', 'quicky-scroll' ),
			'description' => __( 'The whole frame stays in view, with frosted-glass captions on the left. Made for a product turning on a plain background.', 'quicky-scroll' ),
			'content'     => hero_markup(
				[ 'fit' => 'contain', 'captionStyle' => 'glass', 'captionPosition' => 'center-left', 'smoothing' => 'high', 'captionEffect' => 'fade' ],
				[
					[ __( 'Design', 'quicky-scroll' ), __( 'Designed from every angle', 'quicky-scroll' ), __( 'Scroll to turn it around and see the details that set it apart.', 'quicky-scroll' ), '' ],
					[ __( 'Materials', 'quicky-scroll' ), __( 'Built to last', 'quicky-scroll' ), __( 'Materials and finishes that hold up to everyday use.', 'quicky-scroll' ), '' ],
					[ __( 'Order', 'quicky-scroll' ), __( 'Yours in two days', 'quicky-scroll' ), __( 'Free delivery and returns on every order.', 'quicky-scroll' ), __( 'Shop now', 'quicky-scroll' ) ],
				]
			),
		],
	];
	foreach ( $patterns as $name => $pattern ) {
		register_block_pattern( $name, $pattern + [
			'categories'    => [ 'quicky-scroll' ],
			'blockTypes'    => [ 'quicky-scroll/hero' ],
			'keywords'      => [ 'quicky-scroll', 'scroll', 'hero', 'animation' ],
			'viewportWidth' => 1400,
		] );
	}
} );

/**
 * New pages opened from the guide (?quicky_scroll_starter=1) or the converter
 * (?quicky_scroll_set=ID) start with a hero, using that frame set when given.
 */
add_filter( 'default_content', function ( $content, $post ) {
	// phpcs:disable WordPress.Security.NonceVerification -- only pre-fills an unsaved draft
	$set_id  = isset( $_GET['quicky_scroll_set'] ) ? sanitize_key( wp_unslash( $_GET['quicky_scroll_set'] ) ) : '';
	$starter = ! empty( $_GET['quicky_scroll_starter'] );
	// phpcs:enable
	if ( '' !== trim( (string) $content ) || ( '' === $set_id && ! $starter ) || ! current_user_can( 'edit_posts' ) ) {
		return $content;
	}
	if ( ! $post || ! use_block_editor_for_post_type( $post->post_type ) ) {
		return $content;
	}

	$attrs = [];
	$set   = '' !== $set_id ? get_frame_set( $set_id ) : null;
	if ( $set && $set['frames'] ) {
		$attrs['frames'] = $set['frames'];
	}
	return hero_markup( $attrs, story_captions() ) . "\n\n" . serialize_block( paragraph_block( '' ) );
}, 10, 2 );
