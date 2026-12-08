<?php
defined( 'ABSPATH' ) || exit;

$pro_required = !WC_Billingo_Plus_Pro::is_pro_enabled();

$settings = array(
	array(
		'title' => __( 'Taxes & accounting', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
	array(
		'type' => 'select',
		'class' => 'chosen_select',
		'css' => 'min-width:300px;',
		'title' => __( 'VAT rates', 'wc-billingo-plus' ),
		'options' => self::get_vat_options(),
		'desc' => __( "The VAT rate that is visible on the invoice. By default, it will use the values set in WooCommerce / Tax menu, if the values match the following tax types: TAM, AAM, EU, EUK, MAA, F.AFA, ÁKK. If there's no match, it will calculate the percentage based on the net and gross prices.", 'wc-billingo-plus' ),
		'default' => '',
		'id' => 'afakulcs'
	),
	array(
		'title' => __( 'Default completion date', 'wc-billingo-plus' ),
		'type' => 'select',
		'options' => array(
			'order_created' => _x('Order created', 'Invoice complete date type', 'wc-billingo-plus'),
			'payment_complete' => _x('Payment complete', 'Invoice complete date type', 'wc-billingo-plus'),
			'now' => _x('Document created(today)', 'Invoice complete date type', 'wc-billingo-plus'),
		),
		'id' => 'default_complete_date',
		'default' => 'now',
		'class' => 'chosen_select',
		'desc' => __( "This will be used as the completion date on the invoice by default. You can overwrite this when you manually create an invoice, or with a custom automation.", 'wc-billingo-plus')
	),
	array(
		'type' => 'checkbox',
		'title' => __( 'Special VAT rates', 'wc-billingo-plus' ),
		'desc' => __( "Use the EU vat rate instead of 0% for EU companies", 'wc-billingo-plus' ),
		'default' => '',
		'id' => 'afakulcs_eu',
		'checkboxgroup' => 'start',
	),
	array(
		'type' => 'checkbox',
		'title' => __( 'EUK vat rate', 'wc-billingo-plus' ),
		'desc' => __( "Use the EUK vat rate outside of the EU", 'wc-billingo-plus' ),
		'default' => '',
		'id' => 'afakulcs_euk',
		'checkboxgroup' => '',
	),
	array(
		'type' => 'checkbox',
		'title' => __( 'Custom VAT rate overrrides', 'wc-billingo-plus' ),
		'desc' => __( 'Advanced settings to setup VAT rates.', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-vat-override',
		'id' => 'vat_overrides_custom',
		'checkboxgroup' => 'end',
		'disabled' => $pro_required,
		'row_class' => $pro_required ? 'billingo-plus-pro-required' : '',
		'desc_tip' => __('Available in the PRO version', 'wc-billingo-plus'),
	),
	array(
		'type' => 'wc_billingo_plus_settings_vat_overrides',
		'title' => '',
		'class' => 'wc-billingo-plus-toggle-group-vat-override-item'
	),
	array(
		'title' => __( 'KATA compatibility', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'default' => 'no',
		'desc' => __( "Enable KATA compatibility", 'wc-billingo-plus' ),
		'desc_tip' => __( 'If turned on and the invoice would include a VAT number, it will show an error message instead of creating an invoice.', 'wc-billingo-plus' ),
		'id' => 'kata_compatibility'
	),
	array(
		'type' => 'checkbox',
		'title' => __( 'One Stop Shop', 'wc-billingo-plus' ),
		'desc' => __( 'The company is registered under the One Stop Shop (OSS).', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-eusafa',
		'id' => 'eusafa_custom',
		'disabled' => $pro_required,
		'row_class' => $pro_required ? 'billingo-plus-pro-required' : '',
		'desc_tip' => $pro_required ? __('Available in the PRO version', 'wc-billingo-plus') : '',
	),
	array(
		'type' => 'wc_billingo_plus_settings_eusafa',
		'title' => '',
		'class' => 'wc-billingo-plus-toggle-group-eusafa-item'
	),
	array(
		'type' => 'sectionend',
	)
);

return $settings;
