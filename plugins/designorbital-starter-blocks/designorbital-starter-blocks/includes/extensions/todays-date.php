<?php
/**
 * Today's Date: a "Today's date" source for WordPress's Date block, so it can
 * show the current date, for example in a header's top bar.
 *
 * Nothing changes until a Date block is bound to it (the "Today's Date"
 * variation in the inserter). The date uses the block's own format and the
 * site's time zone. A page cache shows the date the page was cached.
 *
 * @package DesignOrbital_Starter_Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Name of the binding source. Must match src/extensions/todays-date/index.js.
 */
define( 'DOSB_TODAYS_DATE_SOURCE', 'designorbital-starter-blocks/todays-date' );

/**
 * Returns today's date and time in the site's time zone, for the Date block's
 * `datetime` attribute.
 *
 * @return string Date in ISO 8601.
 */
function dosb_todays_date_value() {
	return current_datetime()->format( 'c' );
}

/**
 * Registers the source. Runs on `init`, where WordPress expects sources.
 */
function dosb_todays_date_register_source() {
	if ( ! function_exists( 'register_block_bindings_source' ) || get_block_bindings_source( DOSB_TODAYS_DATE_SOURCE ) ) {
		return;
	}

	register_block_bindings_source(
		DOSB_TODAYS_DATE_SOURCE,
		array(
			'label'              => __( 'Today\'s date', 'designorbital-starter-blocks' ),
			'get_value_callback' => 'dosb_todays_date_value',
		)
	);
}

// Extensions load on `init` priority 5, so the source can be added right away.
if ( did_action( 'init' ) || doing_action( 'init' ) ) {
	dosb_todays_date_register_source();
} else {
	add_action( 'init', 'dosb_todays_date_register_source' );
}
