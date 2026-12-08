<?php
/**
 * The central list of breakpoints used by the extensions.
 *
 * These only affect blocks where an extension has been switched on. Core's own
 * widths are left alone.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOSB_BREAKPOINT_MIN', 320 );
define( 'DOSB_BREAKPOINT_MAX', 2560 );

/**
 * Returns the default widths, smallest first.
 *
 * @return int[] Widths in pixels, keyed by breakpoint name.
 */
function dosb_get_default_breakpoints() {
	return array(
		'small'  => 600,
		'medium' => 782,
		'large'  => 960,
		'xlarge' => 1080,
		'wide'   => 1280,
		'huge'   => 1440,
	);
}

/**
 * Returns the site's widths, smallest first.
 *
 * @return int[] Widths in pixels, keyed by breakpoint name.
 */
function dosb_get_breakpoints() {
	$defaults = dosb_get_default_breakpoints();
	$saved    = array_intersect_key( (array) get_option( 'dosb_breakpoints', array() ), $defaults );

	return array_map( 'intval', array_merge( $defaults, $saved ) );
}

/**
 * Returns the minimum widths, smallest first. `base` applies at every width.
 *
 * @return int[] Widths in pixels, keyed by screen size.
 */
function dosb_get_min_widths() {
	return array_merge( array( 'base' => 0 ), dosb_get_breakpoints() );
}

/**
 * Sets an extension's inline CSS on the page.
 *
 * Replaced as a whole, because new rules must slot in by width.
 *
 * @param string $handle Style handle.
 * @param string $css    CSS.
 */
function dosb_output_responsive_css( $handle, $css ) {
	wp_register_style( $handle, false, array(), DOSB_VERSION );
	wp_enqueue_style( $handle );
	wp_styles()->add_data( $handle, 'after', array( $css ) );
}

/**
 * Returns a Block spacing value as CSS, horizontal side first.
 *
 * Mirrors toCssGap() in src/extensions/shared/gap.js.
 *
 * @param mixed  $gap      Saved Block spacing: a string, or top/left values.
 * @param string $fallback CSS to use when there is no valid value.
 * @return string CSS value.
 */
function dosb_gap_to_css( $gap, $fallback ) {
	if ( is_array( $gap ) ) {
		$gap = isset( $gap['left'] ) ? $gap['left'] : ( isset( $gap['top'] ) ? $gap['top'] : null );
	}

	if ( ! is_string( $gap ) || '' === $gap ) {
		return $fallback;
	}

	if ( preg_match( '/^var:preset\|spacing\|([a-z0-9-]+)\z/', $gap, $preset ) ) {
		return 'var(--wp--preset--spacing--' . $preset[1] . ')';
	}

	return preg_match( '#^[a-z0-9.%() ,+*/-]+\z#i', $gap ) ? $gap : $fallback;
}

/**
 * Returns a block's horizontal gap as CSS, from its own Block spacing.
 *
 * @param array  $attrs    Block attributes.
 * @param string $fallback CSS to use when the block has no gap of its own.
 * @return string CSS value.
 */
function dosb_get_block_gap( $attrs, $fallback ) {
	return dosb_gap_to_css( isset( $attrs['style']['spacing']['blockGap'] ) ? $attrs['style']['spacing']['blockGap'] : null, $fallback );
}
