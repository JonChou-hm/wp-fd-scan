<?php
/**
 * PDF Viewer block.
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $attributes['src'] ) ) {
	return;
}

// A plain number ("800") means px, the same as in the shortcode.
$academy_height = \Academy\Shortcode\AcademyPDF::css_size( $attributes['height'] ?? '', [ 'px', 'vh', 'em', 'rem' ], '600px' );

$academy_width = \Academy\Blocks::css_width( $attributes['width'] ?? '' );

$academy_html = \Academy\Blocks::render_shortcode_block(
	'academy_pdf',
	[
		'src'    => esc_url_raw( $attributes['src'] ),
		'width'  => $academy_width ? $academy_width : '100%',
		'height' => $academy_height,
	],
	$block
);

echo \Academy\Helper::kses_rendered( $academy_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
