<?php
/**
 * The central list of aspect ratios offered by the extensions.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the aspect ratios offered in the editor.
 *
 * Only the editor needs this list. The front end accepts any value in a valid
 * format, so removing a ratio here never changes blocks that already use it.
 *
 * @return array[] Ratios, each with a `value` and a `label`.
 */
function dosb_get_aspect_ratios() {
	$ratios = array(
		array(
			'value' => '1',
			'label' => __( 'Square - 1:1', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '4/3',
			'label' => __( 'Standard - 4:3', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '3/4',
			'label' => __( 'Portrait - 3:4', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '3/2',
			'label' => __( 'Classic - 3:2', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '2/3',
			'label' => __( 'Classic Portrait - 2:3', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '16/9',
			'label' => __( 'Wide - 16:9', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '9/16',
			'label' => __( 'Tall - 9:16', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '4/3.5',
			'label' => __( 'Standard Classic - 4:3.5', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '3/3.5',
			'label' => __( 'Portrait Classic - 3:3.5', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '19/9',
			'label' => __( 'Modern Ultra Wide - 19:9', 'designorbital-starter-blocks' ),
		),
		array(
			'value' => '21/9',
			'label' => __( 'Cinema Ultra Wide - 21:9', 'designorbital-starter-blocks' ),
		),
	);

	/**
	 * Filters the aspect ratios offered in the editor.
	 *
	 * @param array[] $ratios Ratios, each with a `value` and a `label`.
	 */
	return (array) apply_filters( 'dosb_aspect_ratios', $ratios );
}
