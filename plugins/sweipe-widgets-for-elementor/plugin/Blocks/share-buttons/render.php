<?php
/**
 * Server render — sweipe/share-buttons.
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @package Sweipe
 */

defined( 'ABSPATH' ) || exit;

echo \MobiusStudio\SweipeWidgets\Render\ShareButtonsRenderer::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped inside the renderer.
	$attributes,
	\MobiusStudio\SweipeWidgets\Render\ShareButtonsRenderer::inline_styles( $attributes )
);
