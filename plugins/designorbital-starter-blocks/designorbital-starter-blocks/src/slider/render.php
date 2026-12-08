<?php
/**
 * Front-end output of the Slider block. The settings are read here, not saved
 * in the post, so they can change without making existing blocks invalid.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array  $attributes Block attributes.
 * @var string $content    The rendered slides.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' === trim( $content ) ) {
	return;
}

$dosb_settings = dosb_slider_sanitize( $attributes['settings'] ?? array() );

echo dosb_slider_markup( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(); the slides are rendered blocks.
	get_block_wrapper_attributes( dosb_slider_wrapper_attributes( $dosb_settings ) ),
	'<div class="swiper-wrapper dosb-slider__track">' . $content . '</div>',
	$dosb_settings
);
