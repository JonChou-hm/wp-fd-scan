<?php
/**
 * Z-Index: choose which block appears on top when blocks overlap.
 *
 * Off by default for every block. Without a saved value, the block's output is
 * not touched and it follows core.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOSB_Z_INDEX_MAX', 9999 );

/**
 * Returns the blocks that offer the option.
 *
 * @return string[] Block names.
 */
function dosb_z_index_blocks() {
	return array(
		'core/navigation',
		'core/group',
		'core/cover',
		'core/columns',
		'core/column',
		'core/image',
	);
}

/**
 * Registers the attribute on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_z_index_attribute( $args, $name ) {
	if ( in_array( $name, dosb_z_index_blocks(), true ) ) {
		$args['attributes']['dosbZIndex'] = array( 'type' => 'number' );
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_z_index_attribute', 10, 2 );

/**
 * Tells the editor script which blocks offer the option.
 */
function dosb_z_index_editor_data() {
	wp_add_inline_script(
		'dosb-extension-z-index',
		'window.dosbZIndexBlocks = ' . wp_json_encode( dosb_z_index_blocks() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'dosb_z_index_editor_data', 11 );

/**
 * Moves the processor to the element that takes the z-index.
 *
 * On Navigation that is the inner list: the overlay is not inside it, so an
 * open overlay is never held down to the value chosen for the dropdowns.
 *
 * @param WP_HTML_Tag_Processor $tags Tag processor.
 * @param string                $name Block name.
 * @return bool Whether the element was found.
 */
function dosb_z_index_find_target( $tags, $name ) {
	if ( 'core/navigation' !== $name ) {
		return $tags->next_tag();
	}

	while ( $tags->next_tag() ) {
		if ( $tags->has_class( 'wp-block-navigation__container' ) || $tags->has_class( 'wp-block-page-list' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Adds the inline style on the front end.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_z_index_render( $content, $block ) {
	$attrs = $block['attrs'];

	if ( ! isset( $attrs['dosbZIndex'] ) || ! is_numeric( $attrs['dosbZIndex'] ) ) {
		return $content;
	}

	$z_index = min( DOSB_Z_INDEX_MAX, max( 0, (int) $attrs['dosbZIndex'] ) );
	$tags    = new WP_HTML_Tag_Processor( $content );

	if ( ! dosb_z_index_find_target( $tags, $block['blockName'] ) ) {
		return $content;
	}

	$style = 'z-index:' . $z_index;

	// z-index needs a positioned element, but Sticky and Fixed already are.
	$position = isset( $attrs['style']['position']['type'] ) ? $attrs['style']['position']['type'] : '';

	if ( ! in_array( $position, array( 'sticky', 'fixed' ), true ) ) {
		$style .= ';position:relative';
	}

	$existing = rtrim( trim( (string) $tags->get_attribute( 'style' ) ), ';' );

	$tags->set_attribute( 'style', '' === $existing ? $style : $existing . ';' . $style );

	return $tags->get_updated_html();
}

foreach ( dosb_z_index_blocks() as $dosb_z_index_block ) {
	add_filter( 'render_block_' . $dosb_z_index_block, 'dosb_z_index_render', 10, 2 );
}
unset( $dosb_z_index_block );
