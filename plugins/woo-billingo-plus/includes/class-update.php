<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Billingo_Plus_Update_Database', false ) ) :

	class WC_Billingo_Plus_Update_Database {

		public static function init() {

			//Store and check version number and schedule update actions if needed
			add_action( 'admin_init', array( __CLASS__, 'check_version' ) );

		}

		public static function check_version() {
			$existing_version = get_option('wc_billingo_plus_version_number');
			$new_version = WC_Billingo_Plus()::$version;

			//If plugin is updated, schedule imports(maybe a new provider was added for example)
			if(!$existing_version || ($existing_version != $new_version)) {
				update_option('wc_billingo_plus_version_number', $new_version);

				//Run db updates if needed
				if(version_compare('5.0', $existing_version, '>')) {
					self::wc_billingo_plus_update_500();
				}

			}
		}

		public static function wc_billingo_plus_update_500() {

			//Get existing settings
			$settings = get_option( 'woocommerce_wc_billingo_plus_settings', null );

			//Settings to update for sure
			$settings_to_update = array(
				'api_key', 
				'multiple_accounts', 
				'bank_account', 
				'block_uid', 
				'invoice_type', 
				'payment_deadline', 
				'hide_item_notes', 
				'afakulcs', 
				'afakulcs_eu', 
				'afakulcs_euk', 
				'vat_overrides_custom', 
				'language',
				'unit_type',
				'sku',
				'company_name',
				'draft',
				'advanced_settings',
				'auto_invoice_custom',
				'bank_sync',
				'bank_sync_interval', 
				'bank_sync_status',
				'separate_coupon', 
				'separate_coupon_name', 
				'separate_coupon_desc', 
				'discount_note',
				'hide_free_shipping', 
				'disable_free_order',
				'vat_number_position',
				'vat_number_nav',
				'vat_number_nav_username',
				'vat_number_nav_password',
				'vat_number_nav_signature',
				'vat_number_nav_number',
				'vat_number_autofill',
				'auto_email',
				'email_attachment',
				'email_attachment_file',
				'email_attachment_invoice',
				'email_attachment_proform',
				'email_attachment_deposit',
				'email_attachment_void',
				'email_attachment_position',
				'customer_download',
				'invoice_forward',
				'receipt',
				'receipt_block',
				'receipt_hidden_fields',
				'error_email',
				'debug',
				'tools',
				'grouped_invoice_status',
				'custom_order_statues'
			);

			//Move settings to new options
			foreach ($settings_to_update as $setting) {
				if(isset($settings[$setting])) {
					update_option('wc_billingo_plus_'.$setting, $settings[$setting]);
				}
			}

			//Check for VAT number separately, since settings id has changed
			if(isset($settings['vat_number_form']) && $settings['vat_number_form'] == 'yes') {
				if(isset($setting['vat_number_always_show']) && $settings['vat_number_always_show'] == 'yes') {
					update_option('wc_billingo_plus_vat_number_type', 'show');
				} else {
					update_option('wc_billingo_plus_vat_number_type', 'default');
				}
			}

			//Invoice type for company
			if(isset($settings['invoice_type_company']) && $settings['invoice_type_company'] == 'paper') {
				update_option('wc_billingo_plus_invoice_type_company', 'yes');
			}

			//Just in case save the old one as backup
			update_option('woocommerce_wc_billingo_plus_settings_old', $settings);

			//And delete old settings
			delete_option('woocommerce_wc_billingo_plus_settings');

			return true;
		}

	}

	WC_Billingo_Plus_Update_Database::init();

endif;
