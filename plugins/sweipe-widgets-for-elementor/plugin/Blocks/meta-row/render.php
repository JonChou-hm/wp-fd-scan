<?php
/**
 * Server render — sweipe/meta-row.
 *
 * Attributes use the widget's control keys except `variant`, which maps to the widget's
 * `style` setting — WP reserves `style` for block supports.
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @package Sweipe
 */

defined( 'ABSPATH' ) || exit;

$sweipe_settings = $attributes;

if ( isset( $sweipe_settings['variant'] ) ) {
	$sweipe_settings['style'] = $sweipe_settings['variant'];
}

echo \MobiusStudio\SweipeWidgets\Render\MetaRowRenderer::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped inside the renderer.
	$sweipe_settings,
	\MobiusStudio\SweipeWidgets\Render\MetaRowRenderer::inline_styles( $sweipe_settings )
);
