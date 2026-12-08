<?php
/**
 * Reading Time Text: write your own text on the Time to Read block, such as
 * "3 min read", in place of WordPress's fixed "3 minutes".
 *
 * Off by default for every block: nothing changes until a text is set. The
 * number is worked out exactly as the block does it, with WordPress's own word
 * count, reading speed and range settings; only the text around it changes.
 * The text shows on the site; the editor keeps showing the default text.
 *
 * @package DesignOrbital_Starter_Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The placeholder that stands for the number in the text.
 */
define( 'DOSB_READING_TIME_PLACEHOLDER', '{time}' );

/**
 * Adds the text attribute to the Time to Read block.
 *
 * @param array  $args Block type arguments.
 * @param string $name Block name.
 * @return array Block type arguments.
 */
function dosb_reading_time_text_attribute( $args, $name ) {
	if ( 'core/post-time-to-read' === $name ) {
		$args['attributes']['dosbReadingText'] = array( 'type' => 'string' );
	}

	return $args;
}
add_filter( 'register_block_type_args', 'dosb_reading_time_text_attribute', 10, 2 );

/**
 * Works out the number the block shows, the same way WordPress does.
 *
 * @param array $attributes Block attributes.
 * @return string The number, a range such as "2–4", or '' when it cannot be counted.
 */
function dosb_reading_time_text_number( $attributes ) {
	if ( ! function_exists( 'block_core_post_time_to_read_word_count' ) ) {
		return '';
	}

	$word_count_type = wp_get_word_count_type();
	$total_words     = block_core_post_time_to_read_word_count( get_the_content(), $word_count_type );

	if ( 'words' === ( $attributes['displayMode'] ?? 'time' ) ) {
		return number_format_i18n( $total_words );
	}

	$speed = (float) ( $attributes['averageReadingSpeed'] ?? 189 );
	$speed = $speed > 0 ? $speed : 189;

	if ( ! isset( $attributes['displayAsRange'] ) || ! empty( $attributes['displayAsRange'] ) ) {
		$min_minutes = max( 1, (int) round( $total_words / $speed * 0.8 ) );
		$max_minutes = max( 1, (int) round( $total_words / $speed * 1.2 ) );

		if ( $min_minutes === $max_minutes ) {
			$max_minutes = $min_minutes + 1;
		}

		return $min_minutes . '–' . $max_minutes;
	}

	return (string) max( 1, (int) round( $total_words / $speed ) );
}

/**
 * Builds the text: the number goes where {time} is, or before the text when
 * {time} is missing (so "Min Read" gives "3 Min Read").
 *
 * @param string $text   The text set on the block.
 * @param string $number The number.
 * @return string The text to show.
 */
function dosb_reading_time_text_build( $text, $number ) {
	if ( false === strpos( $text, DOSB_READING_TIME_PLACEHOLDER ) ) {
		$text = DOSB_READING_TIME_PLACEHOLDER . ' ' . $text;
	}

	return str_replace( DOSB_READING_TIME_PLACEHOLDER, $number, $text );
}

/**
 * Puts the text into the rendered block on the front end.
 *
 * The block's wrapper, classes and styles stay as WordPress renders them; only
 * the text inside changes. Done here rather than in saved markup, so removing
 * the plugin can never make a block invalid.
 *
 * @param string $content Rendered block.
 * @param array  $block   Parsed block.
 * @return string Rendered block.
 */
function dosb_reading_time_text_render( $content, $block ) {
	$text = isset( $block['attrs']['dosbReadingText'] ) ? sanitize_text_field( $block['attrs']['dosbReadingText'] ) : '';

	if ( '' === $text || '' === $content ) {
		return $content;
	}

	$open_end    = strpos( $content, '>' );
	$close_start = strrpos( $content, '</div>' );

	if ( false === $open_end || false === $close_start || $close_start < $open_end ) {
		return $content;
	}

	$number = dosb_reading_time_text_number( $block['attrs'] );

	if ( '' === $number ) {
		return $content;
	}

	return substr( $content, 0, $open_end + 1 )
		. esc_html( dosb_reading_time_text_build( $text, $number ) )
		. substr( $content, $close_start );
}
add_filter( 'render_block_core/post-time-to-read', 'dosb_reading_time_text_render', 10, 2 );
