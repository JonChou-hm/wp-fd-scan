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

//Check for automation settings
$auto_invoice_statuses = get_option('wc_billingo_plus_auto_invoice_status');
$auto_void_statuses = get_option('wc_billingo_plus_auto_void_status');
$custom_automations_only = false;
if(!$auto_invoice_statuses && !$auto_void_statuses) {
	$custom_automations_only = true;
}

//Automatic settings
$settings_main = array(
	array(
		'title' => __( 'Automatization', 'wc-billingo-plus' ),
		'type' => 'wc_billingo_plus_settings_title',
	),
	array(
		'type' => 'checkbox',
		'title' => __( 'Automations', 'wc-billingo-plus' ),
		'desc' => __( 'Create invoices and other Billingo documents automatically', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-automation',
		'id' => 'auto_invoice_custom'
	),
	array(
		'type' => 'wc_billingo_plus_settings_automations',
		'title' => '',
		'class' => 'wc-billingo-plus-toggle-group-automation-item',
		'id' => 'automations'
	),
);

$settings_auto_old = [];
if(!$custom_automations_only) {
	$settings_auto_old = array(
		array(
			'type' => 'multiselect',
			'title' => __( 'Automatic billing', 'wc-billingo-plus' ),
			'options' => self::get_order_statuses(array('no' => __('Do nothing', 'wc-billingo-plus'))),
			'desc' => __( 'The invoice will be generated automatically if the order is in this status.', 'wc-billingo-plus' ),
			'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-automation-item-hide',
			'id' => 'auto_invoice_status'
		),
		array(
			'type' => 'multiselect',
			'title' => __( 'Automatic reverse invoice', 'wc-billingo-plus' ),
			'options' => self::get_order_statuses(array('no' => __('Do nothing', 'wc-billingo-plus'))),
			'desc' => __( 'A reverse invoice will be generated automatically if the order is in this status.', 'wc-billingo-plus' ),
			'class' => 'wc-enhanced-select wc-billingo-plus-toggle-group-automation-item-hide',
			'id' => 'auto_void_status'
		),	
	);
}

$settings_rest = array(
	array(
		'title' => __( 'Sync bank transactions', 'wc-billingo-plus' ),
		'type' => 'checkbox',
		'id' => 'bank_sync',
		'desc' => __( 'Enable sync', 'wc-billingo-plus' ),
		'desc_tip' => __( 'If turned on, this extension will check for unpaid invoices and if it was marked as paid in Billingo, it will be stored in the order data too.', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-sync',
	),
	array(
		'title' => __( 'Order status after syncing', 'wc-billingo-plus' ),
		'type' => 'select',
		'options' => self::get_order_statuses(array('no' => __('Do not change status', 'wc-billingo-plus'))),
		'default' => 'no',
		'id' => 'bank_sync_status',
		'desc' => __( 'If an invoice was marked as paid in Billingo, the order will be marked with this status.', 'wc-billingo-plus' ),
		'class' => 'wc-billingo-plus-toggle-group-sync-item',
	),
	array(
		'title' => __( 'Sync interval', 'wc-billingo-plus' ),
		'type'		 => 'number',
		'description' => __( 'It will check for paid invoices every X minutes in the Billingo system. Recommended value is 30 minutes.', 'wc-billingo-plus' ),
		'default' => 30,
		'id' => 'bank_sync_interval',
		'class' => 'wc-billingo-plus-toggle-group-sync-item',
	),
	array(
		'title' => __( 'Order status after invoice generated', 'wc-billingo-plus' ),
		'type' => 'select',
		'options' => self::get_order_statuses(array('no' => __('Do not change status', 'wc-billingo-plus'))),
		'default' => 'no',
		'id' => 'order_status_callback',
		'desc' => __( 'If you are generating invoices using the bulk actions, the order will be set to this status after the invoice was generated.', 'wc-billingo-plus' ),
	),
	array(
		'type' => 'select',
		'title' => __( 'Combined invoice order status', 'wc-billingo-plus' ),
		'class' => 'wc-enhanced-select',
		'default' => 'no',
		'options' => self::get_order_statuses(array('no' => __('Do not change status', 'wc-billingo-plus'))),
		'id' => 'grouped_invoice_status',
		'desc' => __( 'If you create a combined invoice, the related order statuses will change to this.', 'wc-billingo-plus' ),
	),
	array(
		'title' => __( 'Custom order statuses', 'wc-billingo-plus' ),
		'type' => 'text',
		'id' => 'custom_order_statues',
		'desc' => __( "If you are using a custom order status extension and the automation you setup for that status won't trigger, try to add the slug of your custom status. You can add multiple, separated with a comma.", 'wc-billingo-plus' ),
	),
);

$settings = array_merge($settings_main, $settings_auto_old, $settings_rest);

$settings[] = array(
	'type' => 'sectionend',
);

return $settings;
