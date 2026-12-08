<?php
/**
 * Front-end output of the Slide block. Only the inner blocks are saved, so
 * the wrapper can change without making existing slides invalid.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array  $attributes Block attributes.
 * @var string $content    The rendered inner blocks.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// `swiper-slide` is the class Swiper looks for.
printf(
	'<div %1$s>%2$s</div>',
	get_block_wrapper_attributes( array( 'class' => 'swiper-slide' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes().
	$content // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered inner blocks.
);
