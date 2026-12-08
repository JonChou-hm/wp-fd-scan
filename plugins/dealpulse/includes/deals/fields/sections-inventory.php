<?php
/**
 * Inventory tab sections.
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
function wpext_dealpulse_deal_inventory_sections() {
	$h = 'WPEXT_Dealpulse_Deal_Fields_Helper';

	$dep_inv = $h::dep_yes( 'inventory_enabled' );

	return array(
		array(
			'id'     => 'inventory_main',
			'title'  => __( 'Inventory', 'dealpulse' ),
			'fields' => array(
				$h::enable(
					'inventory_enabled',
					__( 'Enable', 'dealpulse' ),
					'yes',
					array(
						'description' => __( 'Enable this to define units of item to be sold during deal.', 'dealpulse' ),
					)
				),
				$h::help(
					__( 'Need Help with setting up Inventory?', 'dealpulse' ),
					'https://wpextender.dev/dealpulse/doc/campaigns/inventory-counter/'
				),
				array(
					'id'         => 'quantity_mode',
					'type'       => 'radio',
					'label'      => __( 'Quantity to be Sold', 'dealpulse' ),
					'default'    => 'custom',
					'options'    => array(
						array(
							'value' => 'custom',
							'label' => __( 'Custom Stock Quantity', 'dealpulse' ),
						),
						array(
							'value' => 'existing',
							'label' => __( 'Existing Stock Quantity', 'dealpulse' ),
						),
					),
					'depends_on' => $dep_inv,
				),
				array(
					'id'          => 'quantity_amount',
					'type'        => 'number',
					'label'       => __( 'Quantity', 'dealpulse' ),
					'description' => __( 'Custom quantity available for purchase per product in this deal.', 'dealpulse' ),
					'default'     => 10,
					'min'         => 1,
					'depends_on'  => array(
						$dep_inv,
						array(
							'field' => 'quantity_mode',
							'value' => 'custom',
						),
					),
				),
				array(
					'id'         => 'sold_units_calc',
					'type'       => 'radio',
					'label'      => __( 'Calculate Sold Units (for counter bar)', 'dealpulse' ),
					'default'    => 'current',
					'options'    => array(
						array(
							'value' => 'current',
							'label' => __( 'Current Occurrence', 'dealpulse' ),
						),
						array(
							'value' => 'overall',
							'label' => __( 'Overall Deal', 'dealpulse' ),
						),
					),
					'depends_on' => $dep_inv,
				),
				$h::help( __( 'Need help?', 'dealpulse' ),
					'https://wpextender.dev/dealpulse/doc/campaigns/inventory-counter/'),
				$h::yes_no(
					'out_of_stock_setup',
					__( 'Include out-of-stock products', 'dealpulse' ),
					'no',
					array(
						'description' => __( 'Apply inventory, timer, and counter bar to products WooCommerce marks as out of stock.', 'dealpulse' ),
						'depends_on'  => $dep_inv,
					)
				),
				$h::yes_no(
					'end_deal_when_sold',
					__( 'End deal when sold out', 'dealpulse' ),
					'yes',
					array(
						'description' => __( 'Set the deal to Inactive after every matched product sells its inventory goal.', 'dealpulse' ),
						'depends_on'  => $dep_inv,
					)
				),
			),
		),
	);
}
