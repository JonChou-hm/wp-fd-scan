<?php
/**
 * Server render — sweipe/call-to-action.
 *
 * Attributes use the widget's control keys; the renderer is the same class
 * CallToActionWidget::render() calls. Styling the widget hands to Elementor's
 * `selectors` is emitted inline here (root min-height, overlay background, the
 * title/description bottom margins, the ribbon offset).
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @package Sweipe
 */

defined( 'ABSPATH' ) || exit;

$sweipe_settings = $attributes;

echo \MobiusStudio\SweipeWidgets\Render\CallToActionRenderer::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped inside the renderer.
	$sweipe_settings,
	\MobiusStudio\SweipeWidgets\Render\CallToActionRenderer::inline_styles( $sweipe_settings )
);
