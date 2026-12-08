<?php
/**
 * Back to Top block: the button's markup. Must match the editor's markup in
 * src/back-to-top/edit.js.
 *
 * Other code can change the icon area, classes, styles and the front-end
 * context through the filters below.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the built-in icons (Phosphor Icons, MIT), viewBox 0 0 256 256.
 * Must match src/back-to-top/icons.js.
 *
 * @return string[] SVG paths, keyed by icon name.
 */
function dosb_back_to_top_icons() {
	return array(
		'arrow-up'        => 'M205.66,117.66a8,8,0,0,1-11.32,0L136,59.31V216a8,8,0,0,1-16,0V59.31L61.66,117.66a8,8,0,0,1-11.32-11.32l72-72a8,8,0,0,1,11.32,0l72,72A8,8,0,0,1,205.66,117.66Z',
		'arrow-line-up'   => 'M205.66,138.34a8,8,0,0,1-11.32,11.32L136,91.31V224a8,8,0,0,1-16,0V91.31L61.66,149.66a8,8,0,0,1-11.32-11.32l72-72a8,8,0,0,1,11.32,0ZM216,32H40a8,8,0,0,0,0,16H216a8,8,0,0,0,0-16Z',
		'caret-up'        => 'M213.66,165.66a8,8,0,0,1-11.32,0L128,91.31,53.66,165.66a8,8,0,0,1-11.32-11.32l80-80a8,8,0,0,1,11.32,0l80,80A8,8,0,0,1,213.66,165.66Z',
		'caret-double-up' => 'M213.66,201.66a8,8,0,0,1-11.32,0L128,127.31,53.66,201.66a8,8,0,0,1-11.32-11.32l80-80a8,8,0,0,1,11.32,0l80,80A8,8,0,0,1,213.66,201.66Zm-160-56L128,71.31l74.34,74.35a8,8,0,0,0,11.32-11.32l-80-80a8,8,0,0,0-11.32,0l-80,80a8,8,0,0,0,11.32,11.32Z',
	);
}

/**
 * Returns a color value safe for an inline style, or ''.
 *
 * @param mixed $value Saved color or gradient.
 * @return string CSS value, or ''.
 */
function dosb_back_to_top_css_value( $value ) {
	return is_string( $value ) && '' !== $value && preg_match( '/^[a-z0-9#%.,() \-]+\z/i', $value ) ? $value : '';
}

/**
 * Returns the whole block's markup.
 *
 * @param array $attributes Block attributes.
 * @return string HTML.
 */
function dosb_back_to_top_render( $attributes ) {
	$a         = $attributes;
	$number    = static function ( $name, $fallback, $max ) use ( $a ) {
		return isset( $a[ $name ] ) && is_numeric( $a[ $name ] ) ? max( 0, min( $max, (int) $a[ $name ] ) ) : $fallback;
	};
	$is_fixed  = 'static' !== ( isset( $a['backToTopPlacement'] ) ? $a['backToTopPlacement'] : 'fixed' );
	$position  = 'left' === ( isset( $a['backToTopPosition'] ) ? $a['backToTopPosition'] : 'right' ) ? 'left' : 'right';
	$display   = isset( $a['backToTopDisplay'] ) && in_array( $a['backToTopDisplay'], array( 'icon', 'icon-text', 'text' ), true ) ? $a['backToTopDisplay'] : 'icon';
	$has_icon  = 'text' !== $display;
	$has_text  = 'icon' !== $display;
	$icon_pos  = isset( $a['backToTopIconPosition'] ) && in_array( $a['backToTopIconPosition'], array( 'before', 'after', 'above', 'below' ), true ) ? $a['backToTopIconPosition'] : 'before';
	$icons     = dosb_back_to_top_icons();
	$icon      = isset( $a['backToTopIcon'], $icons[ $a['backToTopIcon'] ] ) ? $a['backToTopIcon'] : 'arrow-up';
	$icon_size = $number( 'backToTopIconSize', 20, 200 );
	$text      = isset( $a['backToTopText'] ) ? (string) $a['backToTopText'] : '';
	$label     = trim( isset( $a['backToTopLabel'] ) ? (string) $a['backToTopLabel'] : '' );
	$label     = '' !== $label ? $label : trim( wp_strip_all_tags( $text ) );
	$label     = '' !== $label ? $label : __( 'Back to top', 'designorbital-starter-blocks' );

	$classes = array(
		'dosb-back-to-top-' . ( $is_fixed ? 'fixed' : 'static' ),
		'dosb-back-to-top-display-' . $display,
		$is_fixed ? 'dosb-back-to-top-position-' . $position : '',
		$has_icon && $has_text && 'before' !== $icon_pos ? 'dosb-back-to-top-icon-' . $icon_pos : '',
	);

	$styles = array(
		'--dosb-back-to-top-size'      => $has_icon ? $number( 'backToTopSize', 48, 400 ) . 'px' : '',
		'--dosb-back-to-top-icon-size' => $has_icon ? $icon_size . 'px' : '',
		'--dosb-back-to-top-gap'       => $has_icon && $has_text ? $number( 'backToTopGap', 8, 200 ) . 'px' : '',
		'--dosb-back-to-top-offset-x'  => $is_fixed ? $number( 'backToTopOffsetX', 24, 1000 ) . 'px' : '',
		'--dosb-back-to-top-offset-y'  => $is_fixed ? $number( 'backToTopOffsetY', 24, 1000 ) . 'px' : '',
	);

	$context = array(
		'fixed'     => $is_fixed,
		'showAfter' => $number( 'backToTopShowAfter', 300, 100000 ),
	);

	$media = '';

	if ( $has_icon ) {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . esc_attr( $icon_size ) . '" height="' . esc_attr( $icon_size ) . '" class="dosb-back-to-top-icon" viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path d="' . esc_attr( $icons[ $icon ] ) . '"></path></svg>';

		/**
		 * Filters what sits in the round icon area, for example a progress
		 * ring, the scrolled percentage or an image instead of the icon.
		 *
		 * @param string $inner      Inner HTML: the built-in icon.
		 * @param array  $attributes Block attributes.
		 * @param string $svg        The built-in icon's SVG.
		 */
		$inner = (string) apply_filters( 'dosb_back_to_top_media', $svg, $a, $svg );
		$color = dosb_back_to_top_css_value( isset( $a['backToTopIconColor'] ) ? $a['backToTopIconColor'] : '' );
		$media = '<span class="dosb-back-to-top-media"' . ( '' !== $color ? ' style="' . esc_attr( '--dosb-back-to-top-icon-color:' . $color ) . '"' : '' ) . '>' . $inner . '</span>';
	}

	/**
	 * Filters the wrapper's classes, CSS variables and front-end context.
	 *
	 * @param array $wrapper    `classes`, `styles` and `context`.
	 * @param array $attributes Block attributes.
	 */
	$wrapper = (array) apply_filters(
		'dosb_back_to_top_wrapper',
		array(
			'classes' => $classes,
			'styles'  => $styles,
			'context' => $context,
		),
		$a
	);

	$style = '';

	foreach ( $wrapper['styles'] as $property => $css ) {
		if ( '' !== $css ) {
			$style .= $property . ':' . $css . ';';
		}
	}

	$wrapper_attributes = get_block_wrapper_attributes(
		array(
			'class'               => implode( ' ', array_filter( $wrapper['classes'] ) ),
			'style'               => $style,
			'data-wp-interactive' => 'designorbital-starter-blocks/back-to-top',
			'data-wp-context'     => wp_json_encode( $wrapper['context'] ),
			'data-wp-init'        => 'callbacks.init',
		)
	);

	return '<div ' . $wrapper_attributes . '>'
		. $media
		. ( $has_text ? '<span class="dosb-back-to-top-text" aria-hidden="true">' . wp_kses(
			$text,
			array(
				'strong' => array(),
				'em'     => array(),
			)
		) . '</span>' : '' )
		// One real button over the whole block, so an image icon or text stays valid inside.
		. '<button type="button" class="dosb-back-to-top-button" aria-label="' . esc_attr( $label ) . '" data-wp-on--click="actions.toTop"></button>'
		. '</div>';
}
