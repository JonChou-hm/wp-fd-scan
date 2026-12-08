<?php
defined( 'ABSPATH' ) || exit;

$pro_required = false;
$pro_icon = false;
if(!WC_Billingo_Plus_Pro::is_pro_enabled()) {
	$pro_required = true;
	$pro_icon = '<i class="wc_billingo_plus_pro_label">PRO</i>';
}

$settings = array(
	array(
		'title' => __( 'Line items', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
	array(
		'title' => __( 'Quantity unit', 'wc-billingo-plus' ),
		'type' => 'text',
		'id' => 'unit_type',
		'default' => 'db',
		'desc' => __('This will be the default quantity unit on the invoice. You can change this for each product one-by-one on the Advanced tab too.', 'wc-billingo-plus')
	),
	array(
		'title' => __( 'Discount display', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'class' => 'wc-billingo-plus-toggle-group-coupon',
		'desc' => __('Show discount as a separate line item', 'wc-billingo-plus'),
		'id' => 'separate_coupon'
	),
	array(
		'title' => __( 'Discount line item name', 'wc-billingo-plus' ),
		'type' => 'text',
		'placeholder' => __('Discount', 'wc-billingo-plus'),
		'class' => 'wc-billingo-plus-toggle-group-coupon-item',
		'desc_tip' => __('This is the line item name if a coupon is applied to the order. The default value is "Discount"', 'wc-billingo-plus'),
		'id' => 'separate_coupon_name'
	),
	array(
		'title' => __( 'Discount line item description', 'wc-billingo-plus' ),
		'type' => 'textarea',
		'placeholder' => __('{kedvezmeny_merteke} discount with the following coupon code: {kupon}', 'wc-billingo-plus'),
		'class' => 'wc-billingo-plus-toggle-group-coupon-item',
		'desc_tip' => __("If turned on, the discount will be a new separate negative order item and you can change it's description here. Default value: {kedvezmeny_merteke} discount with the following coupon code: {kupon}", 'wc-billingo-plus'),
		'id' => 'separate_coupon_desc',
		'css' => 'height: 65px;',
	),
	array(
		'title' => __( 'Discounted product note', 'wc-billingo-plus' ),
		'type' => 'textarea',
		'desc_tip' => __('You can display the original price and the amount of the discount in the comment of the line item. Use these shortcodes: {eredeti_ar}, {kedvezmeny_merteke}, {kedvezmenyes_ar}', 'wc-billingo-plus'),
		'id' => 'discount_note',
		'css' => 'height: 65px;',
	),
	array(
		'title' => __( 'Free line items', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Hide free line items', 'wc-billingo-plus' ),
		'id' => 'hide_free_items',
		'checkboxgroup' => 'start',
	),
	array(
		'title' => __( 'Hide free shipping', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __('Hide free shipping', 'wc-billingo-plus'),
		'id' => 'hide_free_shipping',
		'checkboxgroup' => ''
	),
	array(
		'title' => __( 'Do not create an invoice for free orders', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __("Do not create an invoice for free orders", 'wc-billingo-plus'),
		'default' => 'yes',
		'id' => 'disable_free_order',
		'checkboxgroup' => 'end'
	),
	array(
		'title' => __( 'Line item notes', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __("Hide line item notes", 'wc-billingo-plus'),
		'id' => 'hide_item_notes',
		'checkboxgroup' => 'start',
	),	
	array(
		'type'		 => 'checkbox',
		'title' => __( 'Show SKUs', 'wc-billingo-plus' ),
		'desc' => __( 'Show the product SKU in the invoice line item description.', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'sku',
		'checkboxgroup' => 'end'
	),
	array(
		'title' => __( 'Rounding', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_rounding',
		'desc' => __('You can set the rounding type for each currency you sell in. This changes the total value on the invoice.', 'wc-billingo-plus')
	),
	array(
		'type' => 'sectionend',
	)
);

return $settings;
