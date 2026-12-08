<?php
/**
 * Responsive Aspect Ratio: an aspect ratio per screen size for Image and Post
 * Featured Image blocks. Their ratio is a block attribute, which core's
 * Responsive styles cannot change per viewport. Cover's ratio is a style, so
 * core already covers it.
 *
 * Off by default for every block. Without saved ratios, the block gets no class
 * and no CSS, and follows core, including core's own aspect ratio setting.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once DOSB_DIR . 'includes/aspect-ratios.php';

/**
 * Returns the blocks that offer the option and how each one is styled.
 *
 * @return array[] CSS details, keyed by block name.
 */
function dosb_aspect_ratio_blocks() {
	$image = array(
		'target'       => ' img',
		'declarations' => 'height:auto!important;object-fit:cover',
	);

	return array(
		'core/image'               => array_merge(
			$image,
			array(
				'class'  => 'wp-block-image',
				'editor' => ' .components-resizable-box__container',
			)
		),
		'core/post-featured-image' => array_merge( $image, array( 'class' => 'wp-block-post-featured-image' ) ),
	);
}

/**
 * Checks that a saved value is `auto` or a number or ratio such as `4/3.5`.
 *
 * @param mixed $value Saved value.
 * @return bool Whether it is safe to output.
 */
function dosb_aspect_ratio_is_valid( $value ) {
	return is_string( $value ) && 1 === preg_match( '#^(auto|\d+(\.\d+)?(/\d+(\.\d+)?)?)\z#', $value );
}

/**
 * Registers the attribute on the server.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_aspect_ratio_attribute( $args, $name ) {
	if ( isset( dosb_aspect_ratio_blocks()[ $name ] ) ) {
		$args['attributes']['dosbAspectRatio'] = array( 'type' => 'object' );
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_aspect_ratio_attribute', 10, 2 );

/**
 * Tells the editor script the widths, blocks and ratios to offer.
 */
function dosb_aspect_ratio_editor_data() {
	$handle = 'dosb-extension-aspect-ratio';

	wp_add_inline_script( $handle, 'window.dosbBreakpoints = ' . wp_json_encode( dosb_get_breakpoints() ) . ';', 'before' );
	wp_add_inline_script(
		$handle,
		'window.dosbAspectRatio = ' . wp_json_encode(
			array(
				'blocks' => array_keys( dosb_aspect_ratio_blocks() ),
				'ratios' => dosb_get_aspect_ratios(),
			)
		) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'dosb_aspect_ratio_editor_data', 11 );

/**
 * Returns the CSS for the given blocks and screen sizes.
 *
 * Smallest width first, so a larger screen size overrides a smaller one. Core
 * writes the ratio as an inline style, so `!important` is the only way to
 * replace it.
 *
 * @param bool[]|null $used `block name|size` in use as keys, or null for all.
 * @return string CSS.
 */
function dosb_aspect_ratio_css( $used = null ) {
	$css = '';

	foreach ( dosb_get_min_widths() as $size => $width ) {
		$rules = '';

		foreach ( dosb_aspect_ratio_blocks() as $name => $config ) {
			if ( null !== $used && ! isset( $used[ $name . '|' . $size ] ) ) {
				continue;
			}

			$block    = '.' . $config['class'] . '.dosb-ratio-' . $size;
			$selector = $block . $config['target'];

			if ( null === $used && isset( $config['editor'] ) ) {
				$selector .= ',' . $block . $config['editor'];
			}

			$rules .= $selector . '{aspect-ratio:var(--dosb-ratio-' . $size . ')!important;' . $config['declarations'] . '}';
		}

		if ( '' !== $rules ) {
			$css .= $width > 0 ? '@media (min-width:' . (int) $width . 'px){' . $rules . '}' : $rules;
		}
	}

	return $css;
}

/**
 * Adds every rule to the editor, where any size can be chosen.
 */
function dosb_aspect_ratio_editor_css() {
	if ( is_admin() ) {
		dosb_output_responsive_css( 'dosb-aspect-ratio', dosb_aspect_ratio_css() );
	}
}
add_action( 'enqueue_block_assets', 'dosb_aspect_ratio_editor_css' );

/**
 * Adds the classes and ratio values to the block on the front end.
 *
 * Done here rather than in saved markup, so removing the plugin can never make
 * a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_aspect_ratio_render( $content, $block ) {
	static $used = array();

	$saved = isset( $block['attrs']['dosbAspectRatio'] ) ? $block['attrs']['dosbAspectRatio'] : null;

	if ( ! is_array( $saved ) ) {
		return $content;
	}

	$sizes = array();
	$style = '';

	foreach ( array_keys( dosb_get_min_widths() ) as $size ) {
		if ( isset( $saved[ $size ] ) && dosb_aspect_ratio_is_valid( $saved[ $size ] ) ) {
			$sizes[] = $size;
			$style  .= '--dosb-ratio-' . $size . ':' . $saved[ $size ] . ';';
		}
	}

	$tags = new WP_HTML_Tag_Processor( $content );

	if ( ! $sizes || ! $tags->next_tag() ) {
		return $content;
	}

	foreach ( $sizes as $size ) {
		$tags->add_class( 'dosb-ratio-' . $size );
		$used[ $block['blockName'] . '|' . $size ] = true;
	}

	$existing = rtrim( trim( (string) $tags->get_attribute( 'style' ) ), ';' );

	$tags->set_attribute( 'style', '' === $existing ? $style : $existing . ';' . $style );

	dosb_output_responsive_css( 'dosb-aspect-ratio', dosb_aspect_ratio_css( $used ) );

	return $tags->get_updated_html();
}

foreach ( array_keys( dosb_aspect_ratio_blocks() ) as $dosb_aspect_ratio_block ) {
	add_filter( 'render_block_' . $dosb_aspect_ratio_block, 'dosb_aspect_ratio_render', 10, 2 );
}
unset( $dosb_aspect_ratio_block );
