<?php
/**
 * Server render — sweipe/stats.
 *
 * Attributes use the widget's control keys, so the settings array is the attribute
 * array; only `text_align` is renamed (WP reserves `align` for wide/full alignment).
 * The renderer is the same class StatsWidget::render() calls.
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @package Sweipe
 */

defined( 'ABSPATH' ) || exit;

$sweipe_settings = $attributes;

if ( isset( $sweipe_settings['text_align'] ) ) {
	$sweipe_settings['align'] = $sweipe_settings['text_align'];
}

echo \MobiusStudio\SweipeWidgets\Render\StatsRenderer::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped inside the renderer.
	$sweipe_settings,
	\MobiusStudio\SweipeWidgets\Render\StatsRenderer::inline_styles( $sweipe_settings )
);
