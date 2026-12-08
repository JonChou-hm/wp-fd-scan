<?php
/**
 * Server render — sweipe/switches.
 *
 * The renderer needs an instance id for the group label pair and the remember-key
 * fallback: the block's client id is stable for the authored block, which is what the
 * stored switch state should key on.
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @var WP_Block|null       $block      Block instance when core provides it.
 * @package Sweipe
 */

defined( 'ABSPATH' ) || exit;

$sweipe_id = isset( $block ) && ! empty( $block->client_id ) ? (string) $block->client_id : '';

echo \MobiusStudio\SweipeWidgets\Render\SwitchesRenderer::render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup is escaped inside the renderer.
	$attributes,
	\MobiusStudio\SweipeWidgets\Render\SwitchesRenderer::inline_styles( $attributes ),
	$sweipe_id
);
