<?php
/**
 * Discount tab sections.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summary.
 *
 * @return array<int, array<string, mixed>>
 */
function wpext_dealpulse_deal_discount_sections() {
	$h   = 'WPEXT_Dealpulse_Deal_Fields_Helper';
	$dep = $h::dep_enabled( 'discount_enabled' );

	return array(
		array(
			'id'     => 'discount_main',
			'title'  => __( 'Discount', 'dealpulse' ),
			'fields' => array(
				array(
					'id'          => 'discount_enabled',
					'type'        => 'toggle',
					'label'       => __( 'Enable', 'dealpulse' ),
					'description' => __( 'Enable this to apply a discount during the deal.', 'dealpulse' ),
					'default'     => false,
				),
				$h::help(
					__( 'Need Help with setting Discount', 'dealpulse' ),
					'https://wpextender.dev/dealpulse/doc/campaigns/dynamic-discounts/'
				),
				array(
					'id'         => 'discount_type',
					'type'       => 'select',
					'label'      => __( 'Discount type', 'dealpulse' ),
					'default'    => 'percentage',
					'options'    => $h::discount_type_options(),
					'depends_on' => $dep,
				),
				array(
					'id'          => 'discount_amount',
					'type'        => 'number',
					'label'       => __( 'Amount', 'dealpulse' ),
					'description' => __( 'Percent off, amount off, or the exact sale price — based on discount type.', 'dealpulse' ),
					'default'     => 10,
					'min'         => 0,
					// One field serves percentage and fixed types, so a static max would block
					// fixed amounts above 100. Percentage types are clamped to 0..100 on save
					// (WPEXT_Dealpulse_Deal_Repository) and at runtime (discount module).
					'percent_max' => 100,
					'step'        => 0.01,
					'depends_on'  => $dep,
				),
			),
		),
	);
}
