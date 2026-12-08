<?php
/**
 * The Countdown Timer block's server side: its end time, the values of its
 * units and the Interactivity API context its front end reads. Other code can
 * change the end time, the expiry choices and the context through the filters
 * below.
 *
 * The unit values must match src/countdown/time.js.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the units, largest first, with their length in seconds.
 *
 * @return int[] Seconds, keyed by unit.
 */
function dosb_countdown_units() {
	return array(
		'days'    => DAY_IN_SECONDS,
		'hours'   => HOUR_IN_SECONDS,
		'minutes' => MINUTE_IN_SECONDS,
		'seconds' => 1,
	);
}

/**
 * Returns the default unit labels. Must match src/countdown/labels.js.
 *
 * @return string[] Labels, keyed by unit.
 */
function dosb_countdown_default_labels() {
	return array(
		'days'    => __( 'Days', 'designorbital-starter-blocks' ),
		'hours'   => __( 'Hours', 'designorbital-starter-blocks' ),
		'minutes' => __( 'Minutes', 'designorbital-starter-blocks' ),
		'seconds' => __( 'Seconds', 'designorbital-starter-blocks' ),
	);
}

/**
 * Returns the units on show, largest first. At least one is always shown.
 *
 * @param array $attributes Block attributes.
 * @return string[] Units.
 */
function dosb_countdown_visible_units( $attributes ) {
	$units = array();

	foreach ( array_keys( dosb_countdown_units() ) as $unit ) {
		if ( ! isset( $attributes[ 'show' . ucfirst( $unit ) ] ) || false !== $attributes[ 'show' . ucfirst( $unit ) ] ) {
			$units[] = $unit;
		}
	}

	return $units ? $units : array( 'seconds' );
}

/**
 * Returns the end time of a countdown.
 *
 * The saved date is in the site's time zone, so the countdown ends at the
 * same moment for every visitor.
 *
 * @param array $attributes Block attributes.
 * @return int|null Unix time, or null when there is no valid date.
 */
function dosb_countdown_end( $attributes ) {
	$end   = null;
	$value = isset( $attributes['endDate'] ) ? (string) $attributes['endDate'] : '';

	if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
		$date = date_create_immutable( $value, wp_timezone() );
		$end  = $date ? $date->getTimestamp() : null;
	}

	/**
	 * Filters the end time of a countdown.
	 *
	 * @param int|null $end        Unix time, or null when there is none.
	 * @param array    $attributes Block attributes.
	 */
	$end = apply_filters( 'dosb_countdown_end', $end, $attributes );

	return null === $end ? null : (int) $end;
}

/**
 * Splits the time left into the units on show. A hidden unit's time moves
 * into the next larger unit on show.
 *
 * @param int      $remaining Seconds left; below zero counts as zero.
 * @param string[] $units     Units on show, largest first.
 * @return int[] Values, keyed by unit.
 */
function dosb_countdown_values( $remaining, $units ) {
	$lengths = dosb_countdown_units();
	$left    = max( 0, (int) $remaining );
	$values  = array();

	foreach ( $units as $unit ) {
		$values[ $unit ] = intdiv( $left, $lengths[ $unit ] );
		$left           -= $values[ $unit ] * $lengths[ $unit ];
	}

	return $values;
}

/**
 * Returns what each "When time runs out" choice does on the front end:
 * `keep` the zeros, `show` the content after the units, or `hide` the block.
 *
 * @return string[] Behaviour, keyed by choice.
 */
function dosb_countdown_expiry_choices() {
	/**
	 * Filters the "When time runs out" choices.
	 *
	 * @param string[] $choices Behaviour (`keep`, `show` or `hide`), keyed by choice.
	 */
	return (array) apply_filters(
		'dosb_countdown_expiry_choices',
		array(
			'zero'    => 'keep',
			'message' => 'show',
			'hide'    => 'hide',
		)
	);
}

/**
 * Returns what happens when a countdown reaches zero: `keep` the zeros,
 * `show` the content after the units, or `hide` the block.
 *
 * @param array $attributes Block attributes.
 * @return string Behaviour.
 */
function dosb_countdown_expiry( $attributes ) {
	$choices = dosb_countdown_expiry_choices();
	$expiry  = isset( $attributes['expiry'], $choices[ $attributes['expiry'] ] ) ? $choices[ $attributes['expiry'] ] : 'keep';

	return in_array( $expiry, array( 'keep', 'show', 'hide' ), true ) ? $expiry : 'keep';
}

/**
 * Formats the values of the units for display. Must match formatValue() in
 * src/countdown/time.js.
 *
 * @param int[] $values     Values, keyed by unit.
 * @param bool  $two_digits Whether to pad to two digits.
 * @return string[] Text, keyed by unit.
 */
function dosb_countdown_text( $values, $two_digits ) {
	return array_map(
		static function ( $value ) use ( $two_digits ) {
			return $two_digits ? str_pad( (string) $value, 2, '0', STR_PAD_LEFT ) : (string) $value;
		},
		$values
	);
}

/**
 * Returns the wrapper attributes of a countdown.
 *
 * @param array $attributes Block attributes.
 * @return string[] HTML attributes.
 */
function dosb_countdown_wrapper_attributes( $attributes ) {
	$justify = isset( $attributes['justify'] ) && in_array( $attributes['justify'], array( 'left', 'center', 'right' ), true ) ? $attributes['justify'] : 'center';

	$style = array(
		'--dosb-countdown-gap'         => dosb_get_block_gap( $attributes, '' ),
		'--dosb-countdown-label-size'  => empty( $attributes['labelSize'] ) ? '' : absint( $attributes['labelSize'] ) . 'px',
		'--dosb-countdown-label-color' => isset( $attributes['labelColor'] ) ? (string) $attributes['labelColor'] : '',
		'--dosb-countdown-box'         => isset( $attributes['boxColor'] ) ? (string) $attributes['boxColor'] : '',
	);
	$css   = '';

	foreach ( array_filter( $style, 'strlen' ) as $property => $value ) {
		$css .= $property . ':' . $value . ';';
	}

	$wrapper = array_filter(
		array(
			'class' => 'dosb-countdown is-justified-' . $justify,
			'style' => safecss_filter_attr( $css ),
		),
		'strlen'
	);

	/**
	 * Filters the wrapper attributes of a countdown.
	 *
	 * @param string[] $wrapper    HTML attributes.
	 * @param array    $attributes Block attributes.
	 */
	return (array) apply_filters( 'dosb_countdown_wrapper_attributes', $wrapper, $attributes );
}

/**
 * Returns the Interactivity API context of a countdown: what its front end
 * needs, and the values the page shows before that runs.
 *
 * @param array    $attributes Block attributes.
 * @param int      $end        Unix time the countdown ends.
 * @param string[] $units      Units on show, largest first.
 * @return array Context.
 */
function dosb_countdown_context( $attributes, $end, $units ) {
	$two_digits = ! empty( $attributes['twoDigits'] );
	$expiry     = dosb_countdown_expiry( $attributes );

	$context = array(
		'end'       => $end * 1000,
		'units'     => $units,
		'twoDigits' => $two_digits,
		'expiry'    => $expiry,
		'text'      => dosb_countdown_text( dosb_countdown_values( $end - time(), $units ), $two_digits ),
		'showAfter' => $end <= time() && 'show' === $expiry,
		'hidden'    => false,
	);

	/**
	 * Filters the Interactivity API context of a countdown.
	 *
	 * @param array $context    Context.
	 * @param array $attributes Block attributes.
	 */
	return (array) apply_filters( 'dosb_countdown_context', $context, $attributes );
}
