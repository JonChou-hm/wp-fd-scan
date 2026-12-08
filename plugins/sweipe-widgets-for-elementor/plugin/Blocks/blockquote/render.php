<?php
/**
 * Server render — sweipe/blockquote.
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @package Sweipe
 */

defined( 'ABSPATH' ) || exit;

echo \MobiusStudio\SweipeWidgets\Render\BlockquoteRenderer::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped inside the renderer.
	$attributes,
	\MobiusStudio\SweipeWidgets\Render\BlockquoteRenderer::inline_styles( $attributes )
);
