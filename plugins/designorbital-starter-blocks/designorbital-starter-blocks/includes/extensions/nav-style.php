<?php
/**
 * Navigation Style: a polished full-menu dropdown and default overlay.
 *
 * Off by default for every block. Without a saved style, the block gets no
 * class, the stylesheet does not load, and the block follows core.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the attributes on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_nav_style_attributes( $args, $name ) {
	if ( 'core/navigation' === $name ) {
		$attribute = array(
			'type'    => 'string',
			'default' => '',
		);

		$args['attributes']['dosbDropdownStyle'] = $attribute;
		$args['attributes']['dosbOverlayStyle']  = $attribute;
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_nav_style_attributes', 10, 2 );

/**
 * Enqueues the stylesheet.
 */
function dosb_nav_style_enqueue() {
	$asset_file = DOSB_DIR . 'build/extensions/nav-style/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;

	wp_enqueue_style(
		'dosb-nav-style',
		plugin_dir_url( DOSB_FILE ) . 'build/extensions/nav-style/style-index.css',
		array(),
		$asset['version']
	);
	wp_style_add_data( 'dosb-nav-style', 'rtl', 'replace' );
}

/**
 * Loads the stylesheet in the editor, where a style can be chosen at any time.
 */
function dosb_nav_style_editor_css() {
	if ( is_admin() ) {
		dosb_nav_style_enqueue();
	}
}
add_action( 'enqueue_block_assets', 'dosb_nav_style_editor_css' );

/**
 * Returns the block's classes for the styles that apply to it.
 *
 * @param array $attrs Saved block attributes.
 * @return string[] Class names.
 */
function dosb_nav_style_classes( $attrs ) {
	$styles       = array( 'light', 'light-bordered', 'dark', 'dark-bordered' );
	$dropdown     = isset( $attrs['dosbDropdownStyle'] ) ? $attrs['dosbDropdownStyle'] : '';
	$overlay      = isset( $attrs['dosbOverlayStyle'] ) ? $attrs['dosbOverlayStyle'] : '';
	$overlay_menu = isset( $attrs['overlayMenu'] ) ? $attrs['overlayMenu'] : 'mobile';
	$classes      = array();

	// "Always" never shows the full menu, so it has no dropdowns.
	if ( 'always' !== $overlay_menu && in_array( $dropdown, $styles, true ) ) {
		$classes[] = 'dosb-nav-dropdown-' . $dropdown;
	}

	// "Off" has no overlay, and a custom overlay is designed in the editor.
	if ( 'never' !== $overlay_menu && empty( $attrs['overlay'] ) && in_array( $overlay, $styles, true ) ) {
		$classes[] = 'dosb-nav-overlay-' . $overlay;
	}

	return $classes;
}

/**
 * Adds the style classes to the block on the front end.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_nav_style_render( $content, $block ) {
	$classes = dosb_nav_style_classes( $block['attrs'] );

	if ( ! $classes ) {
		return $content;
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $tags->next_tag( 'nav' ) ) {
		return $content;
	}

	foreach ( $classes as $class ) {
		$tags->add_class( $class );
	}

	dosb_nav_style_enqueue();

	return $tags->get_updated_html();
}
add_filter( 'render_block_core/navigation', 'dosb_nav_style_render', 10, 2 );
