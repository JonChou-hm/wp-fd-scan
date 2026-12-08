<?php
/**
 * Instructor Registration Form block.
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo \Academy\Helper::kses_rendered( \Academy\Blocks::render_shortcode_block( 'academy_instructor_registration_form', [], $block ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped with wp_kses() in kses_rendered().
