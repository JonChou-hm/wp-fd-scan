<?php
/**
 * Rotating Badge block: text on a circle that turns around a block in the
 * middle. The ring is SVG and turns with CSS, so the block needs no script.
 *
 * Other code can add rings, classes and styles through the filters below.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the badge and centre sizes, keyed by screen size, from the saved
 * per-size values (the base size always has one).
 *
 * @param mixed $saved    Saved sizes, keyed by screen size.
 * @param int   $fallback Base size when none is saved.
 * @param int   $min      Smallest size.
 * @return int[] Sizes in pixels, keyed by screen size.
 */
function dosb_rotating_badge_sizes( $saved, $fallback, $min ) {
	$sizes = array();

	foreach ( array_keys( dosb_get_min_widths() ) as $size ) {
		if ( is_array( $saved ) && isset( $saved[ $size ] ) && is_numeric( $saved[ $size ] ) ) {
			$sizes[ $size ] = max( $min, min( 1200, (int) $saved[ $size ] ) );
		}
	}

	if ( ! isset( $sizes['base'] ) ) {
		$sizes = array( 'base' => $fallback ) + $sizes;
	}

	return $sizes;
}

/**
 * Returns the CSS that picks each badge's size for the screen: a chain of
 * variables, where a size without its own value takes the one below it.
 *
 * @return string CSS.
 */
function dosb_rotating_badge_size_css() {
	$block = '.wp-block-designorbital-starter-blocks-rotating-badge';
	$css   = '';
	$names = array(
		'size'   => '200px',
		'center' => '100px',
	);
	$chain = $names;

	foreach ( dosb_get_min_widths() as $screen => $width ) {
		$rules = '';

		foreach ( $names as $name => $default ) {
			$chain[ $name ] = 'var(--dosb-rb-' . $name . '-' . $screen . ',' . $chain[ $name ] . ')';
			$rules         .= '--dosb-rb-' . $name . ':' . $chain[ $name ] . ';';
		}

		$rules = $block . '{' . $rules . '}';
		$css  .= $width > 0 ? '@media (min-width:' . (int) $width . 'px){' . $rules . '}' : $rules;
	}

	return $css;
}

/**
 * Sets the size CSS on the page, once.
 */
function dosb_rotating_badge_output_css() {
	if ( wp_style_is( 'dosb-rotating-badge-sizes', 'enqueued' ) ) {
		return;
	}

	dosb_output_responsive_css( 'dosb-rotating-badge-sizes', dosb_rotating_badge_size_css() );
}

/**
 * Adds the size CSS to the editor, and tells the block's editor script the
 * site's breakpoint widths.
 */
function dosb_rotating_badge_editor_assets() {
	$handle = generate_block_asset_handle( 'designorbital-starter-blocks/rotating-badge', 'editorScript' );

	if ( wp_script_is( $handle, 'registered' ) ) {
		wp_add_inline_script( $handle, 'window.dosbBreakpoints = ' . wp_json_encode( dosb_get_breakpoints() ) . ';', 'before' );
	}
}
add_action( 'enqueue_block_editor_assets', 'dosb_rotating_badge_editor_assets' );

/**
 * Adds the size CSS inside the editor canvas.
 */
function dosb_rotating_badge_editor_css() {
	if ( is_admin() ) {
		dosb_rotating_badge_output_css();
	}
}
add_action( 'enqueue_block_assets', 'dosb_rotating_badge_editor_css' );

/**
 * Returns a color value safe for an inline style: a hex, rgb() or hsl()
 * color, or a preset slug as its variable. Anything else gives ''.
 *
 * @param mixed $value Saved color.
 * @return string CSS color, or ''.
 */
function dosb_rotating_badge_color( $value ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return '';
	}

	if ( preg_match( '/^var:preset\|color\|([a-z0-9-]+)\z/', $value, $preset ) ) {
		return 'var(--wp--preset--color--' . $preset[1] . ')';
	}

	return preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([0-9., %]+\)|hsla?\([0-9., %deg]+\))\z/i', $value ) ? $value : '';
}

/**
 * Returns a circle path that starts at the top and runs clockwise. Must match
 * circlePath() in src/rotating-badge/ring.js.
 *
 * @param float $center Centre, in the badge's own units.
 * @param float $radius Radius.
 * @return string SVG path data.
 */
function dosb_rotating_badge_circle_path( $center, $radius ) {
	$top    = $center - $radius;
	$bottom = $center + $radius;

	return sprintf( 'M%1$s %2$s A%3$s %3$s 0 1 1 %1$s %4$s A%3$s %3$s 0 1 1 %1$s %2$s', dosb_rotating_badge_number( $center ), dosb_rotating_badge_number( $top ), dosb_rotating_badge_number( $radius ), dosb_rotating_badge_number( $bottom ) );
}

/**
 * Returns a number for SVG, with at most two decimals.
 *
 * @param float $value Number.
 * @return string Number.
 */
function dosb_rotating_badge_number( $value ) {
	return rtrim( rtrim( number_format( (float) $value, 2, '.', '' ), '0' ), '.' );
}

/**
 * Returns the ring's layout: radius, length of each repeat and of the gap
 * that holds the separator. Must match ringLayout() in src/rotating-badge/ring.js.
 *
 * @param array $ring {
 *     Ring settings.
 *
 *     @type int    $view      Badge size in its own units (the base size).
 *     @type int    $text_size Text size in those units.
 *     @type int    $repeat    How many times the text goes around.
 *     @type bool   $separated Whether a separator sits between the repeats.
 *     @type float  $inset     Extra distance from the edge, in units.
 * }
 * @return array Layout: `center`, `radius`, `segment`, `gap`.
 */
function dosb_rotating_badge_ring_layout( $ring ) {
	$center = $ring['view'] / 2;
	$radius = max( 4, $center - $ring['text_size'] * 0.8 - 2 - $ring['inset'] );
	$repeat = max( 1, $ring['repeat'] );

	return array(
		'center'  => $center,
		'radius'  => $radius,
		'segment' => 2 * M_PI * $radius / $repeat,
		'gap'     => $ring['text_size'] * ( $ring['separated'] ? 1.6 : 0.6 ),
	);
}

/**
 * Returns the SVG of one ring of text. Each repeat fills its share of the
 * circle exactly, and the separators sit in the gaps between them.
 *
 * @param array $ring {
 *     Ring settings.
 *
 *     @type string $id        Unique id for the circle path.
 *     @type string $text      Text.
 *     @type string $separator Separator text.
 *     @type int    $repeat    How many times the text goes around.
 *     @type int    $view      Badge size in its own units.
 *     @type int    $text_size Text size in those units.
 *     @type float  $inset     Extra distance from the edge, in units.
 *     @type int    $start     Start angle, in degrees.
 *     @type string $class     Extra class on the ring.
 *     @type bool   $fit       Whether each repeat fills its share of the circle.
 * }
 * @return string SVG markup.
 */
function dosb_rotating_badge_ring_svg( $ring ) {
	$ring = wp_parse_args(
		$ring,
		array(
			'separator' => '',
			'repeat'    => 2,
			'inset'     => 0,
			'start'     => 0,
			'class'     => '',
			'fit'       => true,
		)
	);

	$separator = trim( (string) $ring['separator'] );

	/**
	 * Filters the separator markup drawn in each gap, for example an image.
	 * An empty string draws the separator text.
	 *
	 * @param string $markup SVG markup for one gap, or ''.
	 * @param array  $ring   Ring settings.
	 */
	$separator_markup = (string) apply_filters( 'dosb_rotating_badge_separator', '', $ring );
	$layout           = dosb_rotating_badge_ring_layout( $ring + array( 'separated' => '' !== $separator || '' !== $separator_markup ) );
	$view             = dosb_rotating_badge_number( $ring['view'] );
	$text_length      = max( 1, $layout['segment'] - $layout['gap'] );
	$texts            = '';

	$repeat = max( 1, (int) $ring['repeat'] );

	for ( $i = 0; $i < $repeat; $i++ ) {
		$offset = $i * $layout['segment'];

		// Fill: the repeat is stretched over its share of the circle. Not
		// filling: it keeps its own letter spacing, centred in its share.
		$texts .= $ring['fit']
			? '<text><textPath href="#' . esc_attr( $ring['id'] ) . '" startOffset="' . dosb_rotating_badge_number( $offset ) . '" textLength="' . dosb_rotating_badge_number( $text_length ) . '" lengthAdjust="spacing">' . esc_html( $ring['text'] ) . '</textPath></text>'
			: '<text text-anchor="middle"><textPath href="#' . esc_attr( $ring['id'] ) . '" startOffset="' . dosb_rotating_badge_number( $offset + $text_length / 2 ) . '">' . esc_html( $ring['text'] ) . '</textPath></text>';

		$gap_middle = $offset + $layout['segment'] - $layout['gap'] / 2;

		if ( '' !== $separator_markup ) {
			$angle  = $gap_middle / $layout['radius'] - M_PI / 2;
			$texts .= '<g transform="translate(' . dosb_rotating_badge_number( $layout['center'] + cos( $angle ) * $layout['radius'] ) . ' ' . dosb_rotating_badge_number( $layout['center'] + sin( $angle ) * $layout['radius'] ) . ') rotate(' . dosb_rotating_badge_number( rad2deg( $angle ) + 90 ) . ')">' . $separator_markup . '</g>';
		} elseif ( '' !== $separator ) {
			$texts .= '<text text-anchor="middle"><textPath href="#' . esc_attr( $ring['id'] ) . '" startOffset="' . dosb_rotating_badge_number( $gap_middle ) . '">' . esc_html( $separator ) . '</textPath></text>';
		}
	}

	return '<span class="' . esc_attr( trim( 'dosb-rotating-badge__ring ' . $ring['class'] ) ) . '">'
		. '<svg viewBox="0 0 ' . $view . ' ' . $view . '" font-size="' . dosb_rotating_badge_number( $ring['text_size'] ) . '" aria-hidden="true" focusable="false">'
		. '<g transform="rotate(' . (int) $ring['start'] . ' ' . dosb_rotating_badge_number( $layout['center'] ) . ' ' . dosb_rotating_badge_number( $layout['center'] ) . ')">'
		. '<path id="' . esc_attr( $ring['id'] ) . '" d="' . esc_attr( dosb_rotating_badge_circle_path( $layout['center'], $layout['radius'] ) ) . '" fill="none"/>'
		. $texts
		. '</g></svg></span>';
}
