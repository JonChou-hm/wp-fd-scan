<?php
defined( 'ABSPATH' ) || exit;

$pro_required = !WC_Billingo_Plus_Pro::is_pro_enabled();

$settings = array(

	array(
		'title' => __( 'Account settings', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
	array(
		'title' => __( 'API V3 key', 'wc-billingo-plus' ),
		'type' => 'text',
		'id' => 'api_key',
		'desc' => __( 'Enter the API Key V3 that you generated on Billingo.', 'wc-billingo-plus' ),
	),
	array(
		'title' => __( 'Multiple accounts', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'multiple_accounts',
		'class' => 'wc-billingo-plus-toggle-group-accounts',
		'desc' => __('I have multiple accounts', 'wc-billingo-plus'),
		'disabled' => $pro_required,
		'row_class' => $pro_required ? 'billingo-plus-pro-required' : '',
		'desc_tip' => __('Available in the PRO version', 'wc-billingo-plus'),

	),
	array(
		'type' => 'wc_billingo_plus_settings_accounts',
		'class' => 'wc-billingo-plus-toggle-group-accounts-item',
		'desc' => __('If the condition is not matched, it will use the default API Key for automatic invoice generation. You can change the account if you are creating an invoice manually.', 'wc-billingo-plus')
	),
	array(
		'title' => __( 'Bank account', 'wc-billingo-plus' ),
		'type' => 'select',
		'id' => 'bank_account',
		'class' => 'chosen_select',
		'options' => self::get_bank_accounts(),
		'desc' => self::get_fetch_error_message('bank_accounts').__("You can register your bank account number on Billingo's website under Settings / Bank accounts. If you don't see your bank account in the dropdown, click on the refresh icon.", 'wc-billingo-plus' )
	),
	array(
		'title' => __( 'Invoice block', 'wc-billingo-plus' ),
		'type'		 => 'select',
		'id'		 => 'block_uid',
		'class' => 'chosen_select',
		'options' => self::get_invoice_blocks(),
		'desc' => self::get_fetch_error_message('blocks').__("You can create a document block on Billingo's website under Settings / Document blocks. If you don't see your document block in the dropdown, click on the refresh icon.", 'wc-billingo-plus' )
	),
	array(
		'title' => __( 'Offer block', 'wc-billingo-plus' ),
		'type'		 => 'select',
		'id'		 => 'offer_block',
		'class' => 'chosen_select',
		'options' => self::get_invoice_blocks(),
		'desc' => self::get_fetch_error_message('blocks').__("You can create a document block on Billingo's website under Settings / Document blocks. If you don't see your document block in the dropdown, click on the refresh icon.", 'wc-billingo-plus' )
	),
	array(
		'title' => __( 'Waybill block', 'wc-billingo-plus' ),
		'type'		 => 'select',
		'id'		 => 'waybill_block',
		'class' => 'chosen_select',
		'options' => self::get_invoice_blocks(),
		'desc' => self::get_fetch_error_message('blocks').__("You can create a document block on Billingo's website under Settings / Document blocks. If you don't see your document block in the dropdown, click on the refresh icon.", 'wc-billingo-plus' )
	),
	array(
		'type' => 'sectionend',
	),
	array(
		'title' => __( 'Invoicing details', 'wc-billingo-plus' ),
		'type' => 'title',
	),
	array(
		'title' => __( 'Invoice type', 'wc-billingo-plus' ),
		'type' => 'radio',
		'options' => array(
			'electronic' => __( 'Electronic', 'wc-billingo-plus' ),
			'paper' => __( 'Paper', 'wc-billingo-plus' )
		),
		'id' => 'invoice_type',
		'default' => 'electronic',
		'row_class' => 'billingo-plus-radio-row'
	),
	array(
		'title' => __( 'Payment deadline(days)', 'wc-billingo-plus' ),
		'type' => 'number',
		'id' => 'payment_deadline',
	),
	array(
		'title' => __( 'Payment methods', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_payment_methods',
		'desc' => __( 'You can overwrite the default payment deadline based on the payment method. You can mark the invoices generated manually or with bulk actions as paid based on the payment method.', 'wc-billingo-plus' ),
	),
	array(
		'type' => 'select',
		'class' => 'chosen_select',
		'css' => 'min-width:300px;',
		'title' => __( 'Default payment method', 'wc-billingo-plus' ),
		'options' => WC_Billingo_Plus_Helpers::get_billingo_payment_methods(),
		'default' => 'cash',
		'id' => 'default_payment_method',
		'desc' => __( "If for some reason the order doesn't contain a valid payment method(for example it was deleted, or just simply set to other), it will use this as the payment method on the invoice.", 'wc-billingo-plus' ),
	),
	array(
		'title' => __( 'Notes', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_notes',
		'desc' => __("You can use the following shortcodes in the description that appears on the invoice:<br>{customer_email} - The customer's e-mail address<br>{customer_phone} - The customer's phone number<br>{transaction_id} - Payment's transaction ID<br>{order_number} - Order number<br>{shipping_address} - Shipping address<br>{customer_notes} - Customer notes", "wc-billingo-plus")
	),
	array(
		'type' => 'select',
		'class' => 'chosen_select',
		'css' => 'min-width:300px;',
		'title' => __( 'Invoice language', 'wc-billingo-plus' ),
		'options' => WC_Billingo_Plus_Helpers::get_supported_languages(),
		'default' => 'hu',
		'id' => 'language'
	),
	array(
		'type' => 'checkbox',
		'title' => __( 'Advanced settings', 'wc-billingo-plus' ),
		'desc' => __( 'Overwrite the bank account number, the invoice block and the language based on conditional logic.', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-advanced',
		'id' => 'advanced_settings',
		'disabled' => $pro_required,
		'row_class' => $pro_required ? 'billingo-plus-pro-required' : '',
		'desc_tip' => __('Available in the PRO version', 'wc-billingo-plus'),
	),
	array(
		'type' => 'wc_billingo_plus_settings_advanced',
		'title' => '',
		'class' => 'wc-billingo-plus-toggle-group-advanced-item'
	),		
	array(
		'title' => __( 'Other settings', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'debug',
		'checkboxgroup' => 'start',
		'desc' => __( 'Turn on developer mode to log in WooCommerce / Status / Logs', 'wc-billingo-plus' ),
	),
	array(
		'title' => __( 'Company name + name', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'company_name',
		'checkboxgroup' => '',
		'desc' => __('Show customer name after company name on the invoice', 'wc-billingo-plus')
	),
	array(
		'title' => __( 'Invoice type on company orders', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( "Paper invoice for company orders", 'wc-billingo-plus'),
		'id' => 'invoice_type_company',
		'checkboxgroup' => '',
	),
	array(
		'title' => __( 'Download icons in the tools column', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'tools',
		'checkboxgroup' => '',
		'desc' => __( 'Download icons in the tools column', 'wc-billingo-plus' ),
	),
	array(
		'title' => __( 'Show order number', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'show_order_number',
		'checkboxgroup' => '',
		'desc' => __( 'Show the order number on the invoice(note)', 'wc-billingo-plus' ),
	),
	array(
		'title' => __( 'Create drafts', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'draft',
		'checkboxgroup' => 'end',
		'desc' => __( 'During automatic invoice generation, create drafts instead of real invoices', 'wc-billingo-plus' ),
	),
	array(
		'type' => 'sectionend',
	),
);

return $settings;
