<?php
/**
 * Navigation Breakpoint: choose where the Navigation block shows its full menu.
 *
 * Off by default for every block. Without a saved breakpoint, the block gets no
 * class and no CSS, and follows core.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The width where core switches between the overlay and the full menu.
define( 'DOSB_NAV_CORE_BREAKPOINT', 600 );

/**
 * Registers the attribute on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_nav_breakpoint_attribute( $args, $name ) {
	if ( 'core/navigation' === $name ) {
		$args['attributes']['dosbFullMenuFrom'] = array(
			'type'    => 'string',
			'default' => '',
		);
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_nav_breakpoint_attribute', 10, 2 );

/**
 * Tells the editor script the site's breakpoint widths.
 */
function dosb_nav_breakpoint_editor_data() {
	wp_add_inline_script(
		'dosb-extension-nav-breakpoint',
		'window.dosbBreakpoints = ' . wp_json_encode( dosb_get_breakpoints() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'dosb_nav_breakpoint_editor_data', 11 );

/**
 * Returns the CSS for one breakpoint.
 *
 * @param string $name  Breakpoint name.
 * @param int    $width Breakpoint width in pixels.
 * @return string CSS, empty when the width is the same as core's.
 */
function dosb_nav_breakpoint_css( $name, $width ) {
	$block     = '.dosb-nav-from-' . $name;
	$open      = $block . ' .wp-block-navigation__responsive-container-open:not(.always-shown)';
	$container = $block . ' .wp-block-navigation__responsive-container:not(.hidden-by-default):not(.is-menu-open)';

	// Above core's width: keep the overlay menu for longer.
	if ( $width > DOSB_NAV_CORE_BREAKPOINT ) {
		return sprintf(
			'@media (min-width:%1$dpx) and (max-width:%2$.2Fpx){%3$s{display:flex}%4$s{display:none}}',
			DOSB_NAV_CORE_BREAKPOINT,
			$width - 0.02,
			$open,
			$container
		);
	}

	// Below core's width: show the full menu sooner.
	if ( $width < DOSB_NAV_CORE_BREAKPOINT ) {
		return sprintf(
			'@media (min-width:%1$dpx) and (max-width:%2$.2Fpx){%3$s{display:none}%4$s{display:block;position:relative;width:100%%;z-index:auto;background-color:inherit}%4$s .wp-block-navigation__responsive-container-close{display:none}}',
			$width,
			DOSB_NAV_CORE_BREAKPOINT - 0.02,
			$open,
			$container
		);
	}

	return '';
}

/**
 * Adds the CSS for the given breakpoints to the page.
 *
 * Checks the stored CSS rather than remembering what was added, because the
 * editor collects its canvas styles from a separate copy of the style queue.
 *
 * @param string[] $names Breakpoint names.
 */
function dosb_nav_breakpoint_add_css( $names ) {
	$handle = 'dosb-nav-breakpoint';
	$widths = dosb_get_breakpoints();

	wp_register_style( $handle, false, array(), DOSB_VERSION );
	wp_enqueue_style( $handle );

	foreach ( $names as $name ) {
		$css   = dosb_nav_breakpoint_css( $name, $widths[ $name ] );
		$added = (array) wp_styles()->get_data( $handle, 'after' );

		if ( '' !== $css && ! in_array( $css, $added, true ) ) {
			wp_add_inline_style( $handle, $css );
		}
	}
}

/**
 * Adds every breakpoint's CSS to the editor, where any of them can be chosen.
 */
function dosb_nav_breakpoint_editor_css() {
	if ( is_admin() ) {
		dosb_nav_breakpoint_add_css( array_keys( dosb_get_breakpoints() ) );
	}
}
add_action( 'enqueue_block_assets', 'dosb_nav_breakpoint_editor_css' );

/**
 * Adds the breakpoint class to the block on the front end.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_nav_breakpoint_render( $content, $block ) {
	$name    = isset( $block['attrs']['dosbFullMenuFrom'] ) ? $block['attrs']['dosbFullMenuFrom'] : '';
	$overlay = isset( $block['attrs']['overlayMenu'] ) ? $block['attrs']['overlayMenu'] : 'mobile';

	if ( 'mobile' !== $overlay || ! is_string( $name ) || ! array_key_exists( $name, dosb_get_breakpoints() ) ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $tags->next_tag( 'nav' ) ) {
		return $content;
	}

	$tags->add_class( 'dosb-nav-from-' . $name );
	dosb_nav_breakpoint_add_css( array( $name ) );

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/navigation', 'dosb_nav_breakpoint_render', 10, 2 );
