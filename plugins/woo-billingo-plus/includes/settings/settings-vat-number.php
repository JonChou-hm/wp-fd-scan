<?php
defined( 'ABSPATH' ) || exit;
use Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils;

$pro_required = !WC_Billingo_Plus_Pro::is_pro_enabled();
$checkout_block_used = class_exists( 'Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils' ) && CartCheckoutUtils::is_checkout_block_default();

$settings_vat = array(
	array(
		'title' => __( 'VAT number', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
);

$settings_vat_block = array(
	array(
		'title' => __('VAT number field', 'wc-billingo-plus'),
		'type' => 'radio',
		'class' => 'wc-billingo-plus-toggle-group-vatnumber',
		'options' => array(
			'no' => __('Do not show the VAT number field', 'wc-billingo-plus'),
			'yes' => __('Show the VAT number field on checkout', 'wc-billingo-plus'),
		),
		'default' => 'no',
		'id' => 'vat_number_type',
		'desc' => '<div class="wc-billingo-plus-toggle-group-vatnumber-cell-show">'.__('Since you are using the Checkout Block, you can find the rest of the settings related to the VAT number field after you add the Vat Number Field block inside the Contact Information step.', 'wc-billingo-plus').'<img src="'.WC_Billingo_Plus()::$plugin_url.'assets/images/vat-number-block-info.png" class="wc-billingo-plus-settings-vat-number-block-preview"></div></div>',
		'desc_at_end' => true
	),
);

$settings_vat_shortcode = array(
	array(
		'title' => __('VAT number field', 'wc-billingo-plus'),
		'type' => 'radio',
		'class' => 'wc-billingo-plus-toggle-group-vatnumber',
		'options' => array(
			'no' => __('Do not show the VAT number field', 'wc-billingo-plus'),
			'default' => __('Show the field if the Company Name field is filled', 'wc-billingo-plus'),
			'show' => __('Show the VAT number field always(optional by default, required if company name filled)', 'wc-billingo-plus'),
			'toggle' => __('Display a company billing checkbox to toggle both the company name and VAT number fields', 'wc-billingo-plus'),
			'radio' => __('Radio buttons',  'wc-billingo-plus')
		),
		'default' => 'no',
		'id' => 'vat_number_type'
	),
	array(
		'title' => __( 'VAT number field position', 'wc-billingo-plus' ),
		'type' => 'number',
		'class' => 'wc-billingo-plus-toggle-group-vatnumber-item',
		'default' => 35,
		'desc_tip' => __( 'The default priority is 35, which will place the field just after the company name field. Change this number if you want to place it somewhere else.', 'wc-billingo-plus' ),
		'id' => 'vat_number_position'
	),
	array(
		'title' => __( 'Alignment', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Align company and VAT number field side by side', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-vatnumber-item',
		'desc_tip' => __( 'Show the company name and VAT number fields side by side, like the First name and Last name fields.', 'wc-billingo-plus' ),
		'id' => 'vat_number_alignment'
	),
	array(
		'title' => __( 'Autofill', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Fill in the address automatically', 'wc-billingo-plus' ),
		'desc_tip' => __( 'If the customer enters a VAT number, it will validate it and also prefill the address and company name fields automatically.', 'wc-billingo-plus' ),
		'id' => 'vat_number_autofill',
		'disabled' => $pro_required,
		'row_class' => $pro_required ? 'billingo-plus-pro-required' : '',
	),
	array(
		'title' => __( 'B2B orders only', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Require VAT number', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-vatnumber-item',
		'desc_tip' => __( 'Only allow orders with a valid VAT number.', 'wc-billingo-plus' ),
		'id' => 'vat_number_required'
	)
);

$setting_vat_eu = array(
	array(
		'title' => __( 'EU VAT numbers', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Accept EU VAT numbers', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-vatnumber-item',
		'desc_tip' => __( 'Customer can enter an EU VAT Number too(with country prefix) and it will be validated with VIES and also removes VAT from the order.', 'wc-billingo-plus' ),
		'id' => 'vat_number_eu',
		'checkboxgroup' => 'start',
		'disabled' => $pro_required,
		'row_class' => $pro_required ? 'billingo-plus-pro-required' : '',
	),
	array(
		'title' => __( 'EU VAT exempt', 'wc-billingo-plus' ),
		'desc' => __('VAT exempt for orders inside the EU with valid VAT number', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'class' => 'wc-billingo-plus-toggle-group-vatnumber-item',
		'default' => 'no',
		'id' => 'eu_vat_exempt',
		'checkboxgroup' => 'end',
		'disabled' => $pro_required,
	),
);

//Show different info based on checkout block and shortcode page
if($checkout_block_used) {
	$settings = array_merge($settings_vat, $settings_vat_block, $setting_vat_eu);
} else {
	$settings = array_merge($settings_vat, $settings_vat_shortcode, $setting_vat_eu);
}

$settings[] = array(
	'type' => 'sectionend',
);

return $settings;
