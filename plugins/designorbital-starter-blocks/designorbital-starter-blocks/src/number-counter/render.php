<?php
/**
 * Front-end output of the Number Counter block. The end number is printed
 * here, so search engines, visitors without JavaScript and visitors who
 * prefer reduced motion see the real number.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dosb_settings = dosb_number_counter_settings( $attributes, $block );
$dosb_context  = dosb_number_counter_context( $dosb_settings, $attributes );
$dosb_tags     = array( 'div', 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );
$dosb_tag      = isset( $attributes['tagName'] ) && in_array( $attributes['tagName'], $dosb_tags, true ) ? $attributes['tagName'] : 'div';

$dosb_wrapper = dosb_number_counter_wrapper_attributes( $attributes );

$dosb_wrapper['data-wp-interactive'] = 'designorbital-starter-blocks/number-counter';
$dosb_wrapper['data-wp-context']     = (string) wp_json_encode( $dosb_context );
$dosb_wrapper['data-wp-init']        = 'callbacks.start';

$dosb_affix = static function ( $part, $text ) {
	return '' === $text ? '' : '<span class="dosb-number-counter__' . $part . '">' . esc_html( $text ) . '</span>';
};

// One line, so no spaces appear between the prefix, the number and the suffix.
printf(
	'<%1$s %2$s><span class="dosb-number-counter__value" aria-hidden="true">%3$s%4$s%5$s</span><span class="dosb-number-counter__label">%6$s</span></%1$s>',
	esc_html( $dosb_tag ),
	get_block_wrapper_attributes( $dosb_wrapper ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes().
	$dosb_affix( 'prefix', $dosb_settings['prefix'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	dosb_number_counter_number_html( $dosb_context['text'], $dosb_context, $attributes ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in dosb_number_counter_number_html() and its filters.
	$dosb_affix( 'suffix', $dosb_settings['suffix'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	esc_html( $dosb_settings['prefix'] . $dosb_context['text'] . $dosb_settings['suffix'] )
);
