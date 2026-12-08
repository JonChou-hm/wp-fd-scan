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
		'title' => __( 'Invoice sharing', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
	array(
		'title' => __( 'Invoice notification', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Send notification with Billingo', 'wc-billingo-plus' ),
		'desc_tip' => __( 'If turned on, Billingo will email the customer about the invoice automatically.', 'wc-billingo-plus' ),
		'default' => 'yes',
		'id' => 'auto_email'
	),
	array(
		'title' => __( 'Attach invoices to e-mails', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'class' => 'wc-billingo-plus-toggle-group-emails',
		'desc' => __( 'Attach PDF invoices to WooCommerce e-mails', 'wc-billingo-plus' ),
		'id' => 'email_attachment_file',
		'checkboxgroup' => 'start',
	),
	array(
		'title' => __( 'Attach invoices to e-mail', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'class' => 'wc-billingo-plus-toggle-group-emails',
		'id' => 'email_attachment',
		'desc' => __( 'Insert download links in WooCommerce e-mails', 'wc-billingo-plus' ),
		'checkboxgroup' => 'end',
	),
	array(
		'type' => 'multiselect',
		'title' => __( 'Invoice and receipt pairing', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-emails-item',
		'default' => array('customer_completed_order', 'customer_invoice'),
		'options' => self::get_emails(),
		'id' => 'email_attachment_invoice',
	),
	array(
		'type' => 'multiselect',
		'title' => __( 'Proforma pairing', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-emails-item',
		'default' => array('customer_processing_order', 'customer_on_hold_order'),
		'options' => self::get_emails(),
		'id' => 'email_attachment_proform'
	),
	array(
		'type' => 'multiselect',
		'title' => __( 'Deposit invoice pairing', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-emails-item',
		'default' => array('customer_processing_order', 'customer_on_hold_order'),
		'options' => self::get_emails(),
		'id' => 'email_attachment_deposit'
	),
	array(
		'type' => 'multiselect',
		'title' => __( 'Reverse invoice pairing', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-emails-item',
		'default' => array('customer_refunded_order', 'cancelled_order'),
		'options' => self::get_emails(),
		'id' => 'email_attachment_void'
	),
	array(
		'type' => 'select',
		'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-emails-item',
		'title' => __( 'E-mail link position', 'wc-billingo-plus' ),
		'desc_tip' => __( 'Where should the download links be included in the emails?', 'wc-billingo-plus' ),
		'default' => 'beginning',
		'options' => array(
			'beginning' => __( 'At the beginning', 'wc-billingo-plus' ),
			'end' => __( 'At the end', 'wc-billingo-plus' ),
		),
		'id' => 'email_attachment_position'
	),
	array(
		'title' => __( 'Defer PDF downloads', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Defer PDF downloads', 'wc-billingo-plus' ),
		'desc_tip' => __( 'When enabled, invoices are generated immediately, but PDF downloads are delayed to optimize performance. A download link will be provided instead.', 'wc-billingo-plus' ),
		'default' => 'no',
		'id' => 'defer_download'
	),
	array(
		'title' => __( 'Invoices in My Orders', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'desc' => __( 'Display download link on the My Orders page', 'wc-billingo-plus' ),
		'default' => 'no',
		'id' => 'customer_download'
	),
	array(
		'title' => __( 'Invoice forwarding', 'wc-billingo-plus' ),
		'type' => 'text',
		'id' => 'invoice_forward',
		'desc' => __('You can enter multiple email addresses separated with a comma and every document created will be forwarded to these addresses. You can use this to setup automation with Zapirt or emailitin.com for example.', 'wc-billingo-plus')
	),
	array(
		'title' => __( 'E-mail address for error notifications', 'wc-billingo-plus' ),
		'type' => 'text',
		'id' => 'error_email',
		'desc' => __( "If you enter an email address, you will receive a notification if there was an error generating an invoice. Leave it empty if you don't need this.", 'wc-billingo-plus' ),
	),
);

$settings[] = array(
	'type' => 'sectionend',
);

return $settings;
