<?php
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'WC_Billingo_Plus_Settings', false ) ) {
	return new WC_Billingo_Plus_Settings();
}

class WC_Billingo_Plus_Settings extends WC_Settings_Page {

	//Init class
	public function __construct() {
		$this->id = 'wc-billingo-plus';
		$this->label = __( 'Woo Billingo Plus', 'wc-billingo-plus' );

		// Define the actions that use the same method
		$field_types = array(
			'accounts',
			'notes',
			'payment_methods',
			'rounding',
			'auto-status',
			'auto-status-sync',
			'automations',
			'vat_overrides',
			'advanced',
			'radio',
			'pro_notice',
			'title',
			'eusafa'
		);

		//Loop over the actions and add them
		foreach ($field_types as $field_type) {
			add_action('woocommerce_admin_field_wc_billingo_plus_settings_' . $field_type, array(__CLASS__, 'display_custom_field_html'));
		}

		//Add body class
		add_filter('admin_body_class', array(__CLASS__, 'add_body_class'));

		parent::__construct();
	}

	//Add body class to settings pages
	public static function add_body_class($classes) {
		if(isset($_GET['tab']) && $_GET['tab'] == 'wc-billingo-plus') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks which admin screen is open, nothing is saved.
			$classes .= ' wc-billingo-plus-settings';
			if(WC_Billingo_Plus_Pro::is_pro_enabled()) {
				$classes .= ' wc-billingo-plus-pro-enabled';
			}
		}
		return $classes;
	}

	//Setup custom sections
	protected function get_own_sections() {
		return array(
			'' => __( 'General', 'wc-billingo-plus' ),
			'taxes' => __( 'Taxes & accounting', 'wc-billingo-plus' ),
			'items' => __( 'Line items', 'wc-billingo-plus' ),
			'vat-number' => __( 'VAT number', 'wc-billingo-plus' ),
			'automations' => __( 'Automatization', 'wc-billingo-plus' ),
			'notice' => __( 'Invoice sharing', 'wc-billingo-plus' ),
			'receipt' => __( 'E-Receipt', 'wc-billingo-plus' ),
		);
	}

	//Get settings for the default section
	protected function get_settings_for_default_section() {
		$settings = $this->get_settings_fields('account');
		return $settings;
	}

	//Get settings for the rest of the sections
	protected function get_settings_for_section_core($section_name) {
		$settings = $this->get_settings_fields($section_name);
		return $settings;
	}

	//Helper function to get settings fields
	public function get_settings_fields($section_name) {
		$settings = include __DIR__ . '/settings/settings-'.$section_name.'.php';
		foreach($settings as $key => $setting) {
			if(isset($setting['id'])) {
				$settings[$key]['id'] = 'wc_billingo_plus_'.$setting['id'];
			}
		}
		return apply_filters('wc_billingo_plus_settings_'.$section_name, $settings);;
	}

	//Save custom settings
	public function save() {
		global $current_section;

		//WooCommerce verifies this nonce before saving settings, check it here too before reading the submitted data
		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'woocommerce-settings' ) ) {
			return;
		}

		//Save by default
		$this->save_settings_for_current_section();

		//Save multi account options
		if(empty($current_section)) {
			$extra_accounts = array();
			if ( isset( $_POST['wc_billingo_plus_additional_accounts'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_additional_accounts'] ) as $account_id => $account) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$name = wc_clean($account['name']);
					$api_key = wc_clean($account['api_key']);
					$bank_account_id = wc_clean($account['bank_account_id']);
					$block_id = wc_clean($account['block_id']);
					$condition = wc_clean($account['condition']);
	
					$extra_accounts[$account_id] = array(
						'name' => $name,
						'api_key' => $api_key,
						'bank_account_id' => $bank_account_id,
						'block_id' => $block_id,
						'condition' => $condition
					);
				}
				update_option( 'wc_billingo_plus_additional_accounts', $extra_accounts );
			}
	
			//Save notes
			$notes = array();
			if ( isset( $_POST['wc_billingo_plus_notes'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_notes'] ) as $note_id => $note) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.

					$comment = wp_kses_post( trim( $note['note'] ) );
					$notes[$note_id] = array(
						'comment' => $comment,
						'conditional' => false
					);

					//If theres conditions to setup
					$condition_enabled = isset($note['condition_enabled']) ? true : false;
					$append_enabled = isset($note['append']) ? true : false;
					$conditions = (isset($note['conditions']) && count($note['conditions']) > 0);

					if($condition_enabled && $conditions) {
						$notes[$note_id]['conditional'] = true;
						$notes[$note_id]['conditions'] = array();
						$notes[$note_id]['logic'] = wc_clean($note['logic']);
						$notes[$note_id]['append'] = $append_enabled;

						foreach ($note['conditions'] as $condition) {
							if(isset($condition['category'])) {
								$condition_details = array(
									'category' => wc_clean($condition['category']),
									'comparison' => wc_clean($condition['comparison']),
									'value' => wc_clean($condition[$condition['category']])
								);

								$notes[$note_id]['conditions'][] = $condition_details;
							}
						}
					}
				}
			}
			update_option( 'wc_billingo_plus_notes', $notes );

			//Save advanced options
			$advanced_options = array();
			if ( isset( $_POST['wc_billingo_plus_advanced_options'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_advanced_options'] ) as $advanced_option_id => $advanced_option) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$property = sanitize_text_field($advanced_option['property']);
					$value = sanitize_text_field($advanced_option['value']);
					$advanced_options[$advanced_option_id] = array(
						'property' => $property,
						'value' => $value,
						'conditional' => false
					);

					if(!$value) continue;

					//If theres conditions to setup
					$condition_enabled = true;
					$conditions = (isset($advanced_option['conditions']) && count($advanced_option['conditions']) > 0);
					if($conditions && $condition_enabled) {
						$advanced_options[$advanced_option_id]['conditional'] = true;
						$advanced_options[$advanced_option_id]['conditions'] = array();
						$advanced_options[$advanced_option_id]['logic'] = wc_clean($advanced_option['logic']);

						foreach ($advanced_option['conditions'] as $condition) {
							$condition_details = array(
								'category' => wc_clean($condition['category']),
								'comparison' => wc_clean($condition['comparison']),
								'value' => wc_clean($condition[$condition['category']])
							);

							$advanced_options[$advanced_option_id]['conditions'][] = $condition_details;
						}
					}
				}
			}
			update_option( 'wc_billingo_plus_advanced_options', $advanced_options );

			//Save payment options
			$accounts = array();
			if ( isset( $_POST['wc_billingo_plus_payment_method_options'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_payment_method_options'] ) as $payment_method_id => $payment_method) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$deadline = wc_clean($payment_method['deadline']);
					$complete = isset($payment_method['complete']) ? true : false;
					$proform = isset($payment_method['proform']) ? true : false;
					$deposit = isset($payment_method['deposit']) ? true : false;
					$auto_disabled = isset($payment_method['auto_disabled']) ? true : false;

					if(isset($payment_method['billingo_id'])) {
						$billingo_id = wc_clean($payment_method['billingo_id']);
					} else {
						$billingo_id = 0;
					}
	
					$accounts[$payment_method_id] = array(
						'billingo_id' => $billingo_id,
						'deadline' => $deadline,
						'complete' => $complete,
						'proform' => $proform,
						'deposit' => $deposit,
						'auto_disabled' => $auto_disabled
					);
				}
				update_option( 'wc_billingo_plus_payment_method_options', $accounts );
			}

		}

		//Save vat overrides
		if($current_section == 'taxes') {
			$vat_overrides = array();
			if ( isset( $_POST['wc_billingo_plus_vat_overrides'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_vat_overrides'] ) as $vat_override_id => $vat_override) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$line_item = sanitize_text_field($vat_override['line_item']);
					$vat_type = sanitize_text_field($vat_override['vat_type']);
					$entitlement = isset($vat_override['entitlement']) ? sanitize_text_field($vat_override['entitlement']) : '';
					$vat_overrides[$vat_override_id] = array(
						'line_item' => $line_item,
						'vat_type' => $vat_type,
						'conditional' => false,
						'entitlement' => $entitlement
					);

					//If theres conditions to setup
					$condition_enabled = isset($vat_override['condition_enabled']) ? true : false;
					$conditions = (isset($vat_override['conditions']) && count($vat_override['conditions']) > 0);
					if($conditions && $condition_enabled) {
						$vat_overrides[$vat_override_id]['conditional'] = true;
						$vat_overrides[$vat_override_id]['conditions'] = array();
						$vat_overrides[$vat_override_id]['logic'] = wc_clean($vat_override['logic']);

						foreach ($vat_override['conditions'] as $condition) {
							$condition_details = array(
								'category' => wc_clean($condition['category']),
								'comparison' => wc_clean($condition['comparison']),
								'value' => wc_clean($condition[$condition['category']])
							);

							$vat_overrides[$vat_override_id]['conditions'][] = $condition_details;
						}
					}
				}
			}
			update_option( 'wc_billingo_plus_vat_overrides', $vat_overrides );

			//Save vat overrides
			$eusafas = array();
			if ( isset( $_POST['wc_billingo_plus_eusafas'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_eusafas'] ) as $vat_override_id => $vat_override) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$eusafas[$vat_override_id] = array(
						'enabled' => true,
						'conditional' => false
					);

					//If theres conditions to setup
					$condition_enabled = isset($vat_override['condition_enabled']) ? true : false;
					$conditions = (isset($vat_override['conditions']) && count($vat_override['conditions']) > 0);
					if($conditions && $condition_enabled) {
						$eusafas[$vat_override_id]['conditional'] = true;
						$eusafas[$vat_override_id]['conditions'] = array();

						foreach ($vat_override['conditions'] as $condition) {
							$condition_details = array(
								'category' => wc_clean($condition['category']),
								'comparison' => wc_clean($condition['comparison']),
								'value' => wc_clean($condition[$condition['category']])
							);

							$eusafas[$vat_override_id]['conditions'][] = $condition_details;
						}
					}
				}
			}
			update_option( 'wc_billingo_plus_eusafa', $eusafas );

		}

		if($current_section == 'items') {

			//Save roundings
			$roundings = array();
			if ( isset( $_POST['wc_billingo_plus_rounding_options'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_rounding_options'] ) as $currency => $rounding) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$roundings[$rounding['currency']] = wc_clean($rounding['rounding']);
				}
			}

			update_option( 'wc_billingo_plus_rounding_options', $roundings );
		}

		if($current_section == 'automations') {

			//Save automations
			$automations = array();
			if ( isset( $_POST['wc_billingo_plus_automations'] ) ) {
				foreach ( wp_unslash( $_POST['wc_billingo_plus_automations'] ) as $automation_id => $automation) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
					$document = sanitize_text_field($automation['document']);
					$trigger = sanitize_text_field($automation['trigger']);
					$complete = sanitize_text_field($automation['complete']);
					$complete_delay = sanitize_text_field($automation['complete_delay']);
					$deadline_start = sanitize_text_field($automation['deadline_start']);
					$deadline = sanitize_text_field($automation['deadline']);
					$paid = isset($automation['paid']) ? true : false;
					$automations[$automation_id] = array(
						'document' => $document,
						'trigger' => $trigger,
						'complete' => $complete,
						'complete_delay' => $complete_delay,
						'deadline_start' => $deadline_start,
						'deadline' => $deadline,
						'paid' => $paid,
						'conditional' => false
					);

					//If theres conditions to setup
					$condition_enabled = isset($automation['condition_enabled']) ? true : false;
					$conditions = (isset($automation['conditions']) && count($automation['conditions']) > 0);

					if($condition_enabled && $conditions) {
						$automations[$automation_id]['conditional'] = true;
						$automations[$automation_id]['conditions'] = array();
						$automations[$automation_id]['logic'] = wc_clean($automation['logic']);

						foreach ($automation['conditions'] as $condition) {
							$condition_details = array(
								'category' => wc_clean($condition['category']),
								'comparison' => wc_clean($condition['comparison']),
								'value' => wc_clean($condition[$condition['category']])
							);

							$automations[$automation_id]['conditions'][] = $condition_details;
						}
					}
				}
			}
			update_option( 'wc_billingo_plus_automations', $automations );

			//Save checkbox groups
			$checkbox_groups = array('auto_invoice_status', 'auto_void_status');
			foreach ($checkbox_groups as $checkbox_group) {
				$checkbox_values = array();
				if ( isset( $_POST['wc_billingo_plus_'.$checkbox_group] ) ) {
					foreach ( wp_unslash( $_POST['wc_billingo_plus_'.$checkbox_group] ) as $checkbox_value) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
						$checkbox_values[] = wc_clean($checkbox_value);
					}
				}
				update_option('wc_billingo_plus_'.$checkbox_group, $checkbox_values);
			}

		}

		//Save version number
		update_option( '_wc_billingo_plus_db_version', '5.0' );
	}

	//Render custom fields
	public static function display_custom_field_html($data) {
		$defaults = array(
			'title' => '',
			'disabled' => false,
			'class' => '',
			'css' => '',
			'placeholder' => '',
			'type' => 'text',
			'desc_tip' => false,
			'desc' => '',
			'custom_attributes' => array(),
			'options' => array()
		);
		$data = wp_parse_args( $data, $defaults );
		$template_name = str_replace('wc_billingo_plus_settings_', '', $data['type']);
		include( dirname( __FILE__ ) . '/views/html-admin-'.str_replace('_', '-', $template_name).'.php' );
	}

	public static function get_payment_methods() {
		return WC_Billingo_Plus_Helpers::get_payment_methods();
	}

	//Get shipping methods
	public static function get_shipping_methods() {
		return WC_Billingo_Plus_Helpers::get_shipping_methods();
	}

	//Get invoice blocks
	public static function get_invoice_blocks() {
		global $wc_billingo_plus;
		$blocks = array();
		if(is_admin() && isset( $_GET['tab']) && $_GET['tab'] == 'wc-billingo-plus') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks which admin screen is open, nothing is saved.
			$blocks = $wc_billingo_plus->get_billingo_invoice_blocks();
		}
		return $blocks;
	}

	//Get VAT IDs
	public static function get_vat_options() {
		global $wc_billingo_plus;
		$vat_ids = array();
		if(is_admin() && isset( $_GET['tab']) && $_GET['tab'] == 'wc-billingo-plus') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks which admin screen is open, nothing is saved.
			$vat_ids = WC_Billingo_Plus_Helpers::get_billingo_vat_ids(false);
		}
		return array("" => "Alapértelmezett") + $vat_ids;
	}

	//Get VAT IDs
	public static function get_bank_accounts() {
		global $wc_billingo_plus;
		$bank_accounts = array();
		if(is_admin() && isset( $_GET['tab']) && $_GET['tab'] == 'wc-billingo-plus') { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks which admin screen is open, nothing is saved.
			$bank_accounts = $wc_billingo_plus->get_billingo_bank_accounts();
		}
		return $bank_accounts;
	}

	//Get order statues
	public static function get_order_statuses($default = false) {
		$statuses = wc_get_order_statuses();
		if(function_exists('wc_order_status_manager_get_order_status_posts')) {
			$filtered_statuses = array();
			$custom_statuses = wc_order_status_manager_get_order_status_posts();
			foreach ($custom_statuses as $status ) {
				$filtered_statuses[ 'wc-' . $status->post_name ] = $status->post_title;
			}
			$statuses = $filtered_statuses;
		}

		if($default) {
			$statuses = $default + $statuses;
		}

		return $statuses;
	}

	//Order statuses
	public static function get_order_statuses_for_void() {
		$built_in_statuses = array("no"=>__("Turned off", "wc-billingo-plus")) + self::get_order_statuses();
		return $built_in_statuses;
	}

	//Order statuses
	public function get_order_statuses_for_sync() {
		$built_in_statuses = array("no"=>__("Do not change status", "wc-billingo-plus")) + $this->get_order_statuses();
		return $built_in_statuses;
	}

	public static function get_emails() {

		//Get registered emails
		$mailer = WC()->mailer();
		$email_templates = $mailer->get_emails();
		$emails = array();

		//Omit a few one thats not required at all
		$disabled = ['failed_order', 'customer_note', 'customer_reset_password', 'customer_new_account'];

		foreach ($email_templates as $email) {
			if(!in_array($email->id,$disabled)) {
				$emails[$email->id] = $email->get_title();
			}
		}
		
		return $emails;
	}

	public static function get_receipt_billing_fields() {
		if ( ! class_exists( 'WC_Session' ) ) {
		include_once( WP_PLUGIN_DIR . '/woocommerce/includes/abstracts/abstract-wc-session.php' );
		}

		WC()->session = new WC_Session_Handler;
		WC()->customer = new WC_Customer;
		$exclude = array('wc_billingo_plus_receipt', 'billing_email');
		$fields = array();
		foreach (WC()->checkout->checkout_fields['billing'] as $field_id => $field) {
			if(!in_array($field_id, $exclude) && isset($field['label'])) {
				$fields[$field_id] = wp_strip_all_tags($field['label']);
			}
		}
		return $fields;
	}

	//Get currency types
	public static function get_currency_codes() {
		$currency_code_options = get_woocommerce_currencies();
		foreach ( $currency_code_options as $code => $name ) {
			$currency_code_options[ $code ] = $name . ' (' . get_woocommerce_currency_symbol( $code ) . ')';
		}
		return $currency_code_options;
	}

	//Get error message for billingo api
	public function get_fetch_error_message($call = 'vat') {
		$message = '';
		if($call == 'bank_accounts' && count($this->get_bank_accounts()) == 0) {
			$message = '<span class="wc-billingo-plus-settings-error hidden"><span class="dashicons dashicons-warning"></span> '.__("Failed to retrieve available bank accounts. Check the api key or see if you've already created a bank account!", 'wc-billingo-plus').'</span>';
		}
		if($call == 'blocks' && count($this->get_invoice_blocks()) == 0) {
			$message = '<span class="wc-billingo-plus-settings-error hidden"><span class="dashicons dashicons-warning"></span> '.__('Failed to retrieve available invoice blocks. Check the api key!', 'wc-billingo-plus').'</span>';
		}
		return $message;
	}

}

return new WC_Billingo_Plus_Settings();
