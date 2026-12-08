<?php
/**
 * The Number Counter block's server side: its settings, the number in the
 * site's number format and the Interactivity API context its front end
 * reads. Other code can change the end number, the text of a number, the
 * context, the wrapper attributes and the number's HTML through the filters
 * below.
 *
 * The number format must match src/number-counter/format.js.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the site's decimal point and thousands separator.
 *
 * @return string[] `decimalPoint` and `thousandsSep`.
 */
function dosb_number_counter_number_format() {
	global $wp_locale;

	$format = isset( $wp_locale->number_format ) ? $wp_locale->number_format : array();

	return array(
		'decimalPoint' => isset( $format['decimal_point'] ) ? (string) $format['decimal_point'] : '.',
		'thousandsSep' => isset( $format['thousands_sep'] ) ? (string) $format['thousands_sep'] : ',',
	);
}

/**
 * Returns the block's settings, checked.
 *
 * @param array         $attributes Block attributes.
 * @param WP_Block|null $block      Block instance.
 * @return array Settings.
 */
function dosb_number_counter_settings( $attributes, $block = null ) {
	$number = static function ( $key, $fallback ) use ( $attributes ) {
		return isset( $attributes[ $key ] ) && is_numeric( $attributes[ $key ] ) ? 0 + $attributes[ $key ] : $fallback;
	};

	/**
	 * Filters the number a counter counts to.
	 *
	 * @param int|float     $end        End number.
	 * @param array         $attributes Block attributes.
	 * @param WP_Block|null $block      Block instance.
	 */
	$end = apply_filters( 'dosb_number_counter_end', $number( 'endNumber', 100 ), $attributes, $block );

	return array(
		'start'     => $number( 'startNumber', 0 ),
		'end'       => is_numeric( $end ) ? 0 + $end : 0,
		'decimals'  => min( 3, max( 0, (int) $number( 'decimals', 0 ) ) ),
		'separator' => ! isset( $attributes['separator'] ) || false !== $attributes['separator'],
		'prefix'    => isset( $attributes['prefix'] ) ? (string) $attributes['prefix'] : '',
		'suffix'    => isset( $attributes['suffix'] ) ? (string) $attributes['suffix'] : '',
		'duration'  => (int) round( 1000 * min( 10, max( 0.5, (float) $number( 'duration', 2 ) ) ) ),
		'repeat'    => ! empty( $attributes['repeat'] ),
	);
}

/**
 * Formats a number with the site's decimal point and thousands separator.
 * Must match formatNumber() in src/number-counter/format.js.
 *
 * @param int|float $value    Number.
 * @param array     $settings Settings from dosb_number_counter_settings().
 * @return string Text.
 */
function dosb_number_counter_format( $value, $settings ) {
	$format = dosb_number_counter_number_format();
	$text   = number_format( abs( $value ), $settings['decimals'], $format['decimalPoint'], $settings['separator'] ? $format['thousandsSep'] : '' );

	// No minus sign on a number that rounds to zero.
	return ( $value < 0 && round( abs( $value ), $settings['decimals'] ) > 0 ? '-' : '' ) . $text;
}

/**
 * Returns the text of a number, as the page shows it.
 *
 * @param int|float $value      Number.
 * @param array     $settings   Settings from dosb_number_counter_settings().
 * @param array     $attributes Block attributes.
 * @return string Text.
 */
function dosb_number_counter_text( $value, $settings, $attributes ) {
	/**
	 * Filters the text of a number.
	 *
	 * @param string    $text       Text.
	 * @param int|float $value      Number.
	 * @param array     $settings   Settings.
	 * @param array     $attributes Block attributes.
	 */
	return (string) apply_filters( 'dosb_number_counter_text', dosb_number_counter_format( $value, $settings ), $value, $settings, $attributes );
}

/**
 * Returns the Interactivity API context of a counter: what its front end
 * needs, and the number the page shows before that runs.
 *
 * @param array $settings   Settings from dosb_number_counter_settings().
 * @param array $attributes Block attributes.
 * @return array Context.
 */
function dosb_number_counter_context( $settings, $attributes ) {
	$format = dosb_number_counter_number_format();

	$context = array(
		'start'        => $settings['start'],
		'end'          => $settings['end'],
		'decimals'     => $settings['decimals'],
		'decimalPoint' => $format['decimalPoint'],
		'thousandsSep' => $settings['separator'] ? $format['thousandsSep'] : '',
		'duration'     => $settings['duration'],
		'repeat'       => $settings['repeat'],
		'text'         => dosb_number_counter_text( $settings['end'], $settings, $attributes ),
	);

	/**
	 * Filters the Interactivity API context of a counter.
	 *
	 * @param array $context    Context.
	 * @param array $settings   Settings.
	 * @param array $attributes Block attributes.
	 */
	return (array) apply_filters( 'dosb_number_counter_context', $context, $settings, $attributes );
}

/**
 * Returns the wrapper attributes of a counter.
 *
 * @param array $attributes Block attributes.
 * @return string[] HTML attributes.
 */
function dosb_number_counter_wrapper_attributes( $attributes ) {
	/**
	 * Filters the wrapper attributes of a counter.
	 *
	 * @param string[] $wrapper    HTML attributes.
	 * @param array    $attributes Block attributes.
	 */
	return (array) apply_filters( 'dosb_number_counter_wrapper_attributes', array( 'class' => 'dosb-number-counter' ), $attributes );
}

/**
 * Returns the HTML of the number itself.
 *
 * @param string $text       Text of the end number.
 * @param array  $context    Context from dosb_number_counter_context().
 * @param array  $attributes Block attributes.
 * @return string HTML.
 */
function dosb_number_counter_number_html( $text, $context, $attributes ) {
	$html = '<span class="dosb-number-counter__number" data-wp-text="context.text">' . esc_html( $text ) . '</span>';

	/**
	 * Filters the HTML of the number itself.
	 *
	 * @param string $html       HTML.
	 * @param string $text       Text of the end number.
	 * @param array  $context    Context.
	 * @param array  $attributes Block attributes.
	 */
	return (string) apply_filters( 'dosb_number_counter_number_html', $html, $text, $context, $attributes );
}

/**
 * Tells the block's editor script the site's number format.
 */
function dosb_number_counter_editor_data() {
	$handle = generate_block_asset_handle( 'designorbital-starter-blocks/number-counter', 'editorScript' );

	if ( wp_script_is( $handle, 'registered' ) ) {
		wp_add_inline_script( $handle, 'window.dosbNumberFormat = ' . wp_json_encode( dosb_number_counter_number_format() ) . ';', 'before' );
	}
}
add_action( 'enqueue_block_editor_assets', 'dosb_number_counter_editor_data' );
