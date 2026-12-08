<?php
defined( 'ABSPATH' ) || exit;

$pro_required = false;
$pro_icon = false;
if(!WC_Billingo_Plus_Pro::is_pro_enabled()) {
	$pro_required = true;
	$pro_icon = '<i class="wc_billingo_plus_pro_label">PRO</i>';

	return array(
		array(
			'type' => 'wc_billingo_plus_settings_pro_notice',
		)
	);
}

$settings = array(
	array(
		'title' => __( 'E-Receipt', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
	array(
		'title' => __( 'Receipt', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Enable receipts', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-receipt',
		'id' => 'receipt'
	),
	array(
		'title' => __( 'Invoice block', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-receipt-item chosen_select',
		'type' => 'select',
		'id' => 'receipt_block',
		'options' => $this->get_invoice_blocks(),
		'desc' => $this->get_fetch_error_message('blocks').__("Create a separate receipt block on Billingo's website under Settings / Document blocks. If you don't see your document block in the dropdown, click on the refresh icon.", 'wc-billingo-plus' )
	),
	array(
		'type' => 'multiselect',
		'title' => __( 'Hidden checkout fields', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-receipt-item',
		'default' => array('billing_company', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_postcode', 'billing_country', 'billing_state', 'billing_phone', 'billing_address_2', 'wc_billingo_plus_adoszam', 'order_comments'),
		'desc' => __('These fields will be hidden on the checkout field if the customer only needs a receipt. The e-mail address field is required.', 'wc-billingo-plus'),
		'options' => self::get_receipt_billing_fields(),
		'id' => 'receipt_hidden_fields'
	),
	array(
		'type' => 'multiselect',
		'title' => __( 'Disabled payment methods', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-receipt-item',
		'default' => array(),
		'desc' => __('Select the payment methods that are not allowed to be used with e-receipts, like cash on delivery or bank transfer.', 'wc-billingo-plus'),
		'options' => self::get_payment_methods(),
		'id' => 'receipts_invalid_payment_methods'
	),
	array(
		'type' => 'sectionend',
	)
);

return $settings;
