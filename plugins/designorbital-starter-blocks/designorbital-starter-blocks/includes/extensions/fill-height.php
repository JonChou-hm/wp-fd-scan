<?php
/**
 * Fill Height: a Query Loop takes the height of the block it sits in, such as
 * a grid cell stretched by taller neighbours, and so do its Post Template and
 * the single block in each post (a Cover or a Group).
 *
 * Off by default for every block. Without the switch, the block's output is
 * not touched and it follows core. Where nothing around the Query Loop is
 * taller, the heights resolve to auto and the posts keep their own height.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the attribute on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_fill_height_attribute( $args, $name ) {
	if ( 'core/query' === $name ) {
		$args['attributes']['dosbFillHeight'] = array( 'type' => 'boolean' );
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_fill_height_attribute', 10, 2 );

/**
 * Returns the CSS. Must match the editor preview in
 * src/extensions/fill-height/index.js, which uses the same class.
 *
 * @return string CSS.
 */
function dosb_fill_height_css() {
	$query    = '.wp-block-query.dosb-fill-height';
	$template = $query . '>.wp-block-post-template';

	return $query . '{display:flex;flex-direction:column;height:100%}'
		. $template . '{flex:1 1 auto}'
		. $template . ':not(.is-layout-grid){display:flex;flex-direction:column}'
		. $template . ':not(.is-layout-grid)>li{flex:1 1 auto}'
		. $template . '>li{display:flex;flex-direction:column}'
		. $template . '>li>:only-child{flex-grow:1}';
}

/**
 * Sets the CSS on the page, once.
 */
function dosb_fill_height_output_css() {
	if ( wp_style_is( 'dosb-fill-height', 'enqueued' ) ) {
		return;
	}

	wp_register_style( 'dosb-fill-height', false, array(), DOSB_VERSION );
	wp_enqueue_style( 'dosb-fill-height' );
	wp_add_inline_style( 'dosb-fill-height', dosb_fill_height_css() );
}

/**
 * Adds the CSS to the editor, where the switch can be turned on at any time.
 */
function dosb_fill_height_editor_css() {
	if ( is_admin() ) {
		dosb_fill_height_output_css();
	}
}
add_action( 'enqueue_block_assets', 'dosb_fill_height_editor_css' );

/**
 * Adds the class on the front end and sets the CSS.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_fill_height_render( $content, $block ) {
	if ( empty( $block['attrs']['dosbFillHeight'] ) ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $tags->next_tag() ) {
		return $content;
	}

	$tags->add_class( 'dosb-fill-height' );
	dosb_fill_height_output_css();

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/query', 'dosb_fill_height_render', 10, 2 );
