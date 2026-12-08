<?php
/**
 * Responsive Order: the order of a Group inside a Row, per screen size.
 *
 * Core's Responsive styles cover a Row's alignment, justification, wrap and
 * child widths, but not order. Off by default for every block. Without saved
 * values, the block gets no class and no CSS, and follows core.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the order values on offer. Must match ORDERS in
 * src/extensions/responsive-order/index.js.
 *
 * @return string[] Values.
 */
function dosb_responsive_order_values() {
	return array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
}

/**
 * Registers the attribute on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_responsive_order_attribute( $args, $name ) {
	if ( 'core/group' === $name ) {
		$args['attributes']['dosbResponsiveOrder'] = array( 'type' => 'object' );
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_responsive_order_attribute', 10, 2 );

/**
 * Tells the editor script the site's breakpoint widths.
 */
function dosb_responsive_order_editor_data() {
	wp_add_inline_script(
		'dosb-extension-responsive-order',
		'window.dosbBreakpoints = ' . wp_json_encode( dosb_get_breakpoints() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'dosb_responsive_order_editor_data', 11 );

/**
 * Returns the CSS for the given classes, smallest width first so a larger
 * screen size wins.
 *
 * @param bool[]|null $used Classes in use as keys, or null for every class.
 * @return string CSS.
 */
function dosb_responsive_order_css( $used = null ) {
	$css = '';

	foreach ( dosb_get_min_widths() as $size => $width ) {
		$rules = '';

		foreach ( dosb_responsive_order_values() as $value ) {
			$class = 'dosb-order-' . $size . '-' . $value;

			if ( null === $used || isset( $used[ $class ] ) ) {
				$rules .= '.wp-block-group.' . $class . '{order:' . $value . '}';
			}
		}

		if ( '' !== $rules ) {
			$css .= $width > 0 ? '@media (min-width:' . (int) $width . 'px){' . $rules . '}' : $rules;
		}
	}

	return $css;
}

/**
 * Adds every class's CSS to the editor, where any value can be chosen.
 */
function dosb_responsive_order_editor_css() {
	if ( is_admin() ) {
		dosb_output_responsive_css( 'dosb-responsive-order', dosb_responsive_order_css() );
	}
}
add_action( 'enqueue_block_assets', 'dosb_responsive_order_editor_css' );

/**
 * Adds the classes to the block on the front end and records their CSS.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_responsive_order_render( $content, $block ) {
	static $used = array();

	$saved = isset( $block['attrs']['dosbResponsiveOrder'] ) ? $block['attrs']['dosbResponsiveOrder'] : null;

	if ( ! is_array( $saved ) ) {
		return $content;
	}

	$classes = array();

	foreach ( array_keys( dosb_get_min_widths() ) as $size ) {
		if ( isset( $saved[ $size ] ) && in_array( $saved[ $size ], dosb_responsive_order_values(), true ) ) {
			$classes[] = 'dosb-order-' . $size . '-' . $saved[ $size ];
		}
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $classes || ! $tags->next_tag() ) {
		return $content;
	}

	foreach ( $classes as $class ) {
		$tags->add_class( $class );
		$used[ $class ] = true;
	}

	dosb_output_responsive_css( 'dosb-responsive-order', dosb_responsive_order_css( $used ) );

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/group', 'dosb_responsive_order_render', 10, 2 );
