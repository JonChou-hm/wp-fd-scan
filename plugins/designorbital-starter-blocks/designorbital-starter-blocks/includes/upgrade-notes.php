<?php
/**
 * Short notes on the admin page's block cards, telling Lite users what Pro
 * adds to a block they already have. The card shows each note beside a Pro
 * badge, so a note lists the features without a "Pro adds" lead-in. Information only: the Lite block stays
 * complete, nothing is locked, and the notes never appear in the editor.
 *
 * The release's Pro-trace scan skips this one file on purpose, so the notes
 * can name Pro features. Keep anything other than these texts out of it.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns what Pro adds to each block, keyed by block name.
 *
 * @return string[] Notes, keyed by block name.
 */
function dosb_get_upgrade_notes() {
	$notes = array(
		'designorbital-starter-blocks/slider'           => __( 'Carousels with several slides per view, Logo and Card Carousel designs, Post Slider and more dot styles.', 'designorbital-starter-blocks' ),
		'designorbital-starter-blocks/image-comparison' => __( 'Move on hover, a hint animation, fade mode with buttons, top and bottom on phones, and handle and label styles.', 'designorbital-starter-blocks' ),
		'designorbital-starter-blocks/number-counter'   => __( 'Live numbers from your site (posts, users, orders, custom fields), compact numbers like 12.5K, easing, start delays, an odometer roll and prefix and suffix styles.', 'designorbital-starter-blocks' ),
		'designorbital-starter-blocks/back-to-top'      => __( 'A ring that fills as visitors scroll, the scrolled percentage, your own image as icon, showing only when scrolling up, and Fade or Zoom entrances.', 'designorbital-starter-blocks' ),
		'designorbital-starter-blocks/progress-bar'     => __( 'Segmented, Circle, Circle Fill, Half Circle, Half Circle Fill and Box designs, label and value inside or outside, swapped or hidden, and spacing and area colors.', 'designorbital-starter-blocks' ),
		'designorbital-starter-blocks/rotating-badge'   => __( 'Two rings turning opposite ways, a Stamp design, turning as the page scrolls, speed-up or reverse on hover, a glass effect, an image as separator and a video play button in the middle.', 'designorbital-starter-blocks' ),
		'designorbital-starter-blocks/countdown'        => __( 'Evergreen and daily repeating timers, a start date, redirects, Flip and Circle designs, inline labels and card styles for each counter.', 'designorbital-starter-blocks' ),
	);

	/**
	 * Filters what Pro adds to each block. Pro returns none.
	 *
	 * @param string[] $notes Notes, keyed by block name.
	 */
	return (array) apply_filters( 'dosb_upgrade_notes', $notes );
}
