<?php
/**
 * Server render for the meltvalue/prices block.
 *
 * @package MeltValue_Prices
 *
 * @var array $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mvgsp_html = MVGSP_Render::render(
	array(
		'metals'      => isset( $attributes['metals'] ) ? (array) $attributes['metals'] : array( 'gold', 'silver' ),
		'unit'        => isset( $attributes['unit'] ) ? $attributes['unit'] : 'oz',
		'show_change' => isset( $attributes['showChange'] ) ? (bool) $attributes['showChange'] : true,
		'theme'       => isset( $attributes['theme'] ) ? $attributes['theme'] : 'light',
		'title'       => isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
	)
);

printf(
	'<div %1$s>%2$s</div>',
	wp_kses_data( get_block_wrapper_attributes() ),
	wp_kses( $mvgsp_html, MVGSP_Render::allowed_html() )
);
