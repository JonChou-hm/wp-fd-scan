<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! class_exists( 'WC_Billingo_Plus_Vat_Number_Field', false ) ) :
	class WC_Billingo_Plus_Vat_Number_Field {

		//Init notices
		public static function init() {

			//Creates a new field at the checkout page
			add_filter( 'woocommerce_billing_fields' , array( __CLASS__, 'add_vat_number_checkout_field' ) );
			add_filter( 'woocommerce_checkout_fields' , array( __CLASS__, 'align_vat_number_checkout_field' ) );

			//Validate the vat number on checkout
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'vat_number_validate' ), 10, 2);

			//Saves the value to order meta(key _billing_wc_billingo_plus_adoszam)
			add_action( 'woocommerce_checkout_update_order_meta', array( __CLASS__, 'save_vat_number' ) );

			//Save the VAT number on the user's profile
			add_action( 'woocommerce_checkout_update_user_meta', array( __CLASS__, 'update_customer_meta' ) );

			//Dispaly the VAT number on the user's profile
			add_filter( 'woocommerce_customer_meta_fields', array( __CLASS__, 'customer_meta' ) );

			//On manual order creation, return the vat number too if customer selected
			add_filter( 'woocommerce_ajax_get_customer_details', array( __CLASS__, 'add_vat_to_customer_details'), 10, 3 );

			//Display the VAT number in the admin order page
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'display_vat_number' ) );
			add_action( 'woocommerce_admin_billing_fields', array( __CLASS__, 'display_vat_number_in_admin' ) );

			//Display the VAT number in the addresses(after the company name, (...))
			add_filter( 'woocommerce_my_account_my_address_formatted_address', array( __CLASS__, 'add_vat_number_to_my_formatted_address'), 10, 3);
			add_filter( 'woocommerce_localisation_address_formats', array( __CLASS__, 'add_vat_number_to_address'));
			add_filter( 'woocommerce_formatted_address_replacements', array( __CLASS__, 'replace_vat_number_in_address'), 10, 2);
			add_filter( 'woocommerce_order_formatted_billing_address', function( $address, $order ) {
				if($address) {
					$taxnumber = self::get_order_vat_number($order);
					$address['wc_billingo_plus_adoszam'] = $taxnumber != '' ? $taxnumber : '';
				}
				return $address;
			}, 10, 2 );

			//Just a helper to merge old meta key to the new format
			add_action( 'woocommerce_admin_order_data_after_order_details', function($order){
				if(!$order->get_meta('_billing_wc_billingo_plus_adoszam') && $order->get_meta('billingo_plus_adoszam')) {
					$order->update_meta_data('_billing_wc_billingo_plus_adoszam', $order->get_meta('billingo_plus_adoszam'));
					$order->save();
				}
			});

			//Ajax functions used on frontend
			add_action( 'wp_ajax_wc_billingo_plus_check_vat_number', array( __CLASS__, 'check_vat_number_with_ajax' ) );
			add_action( 'wp_ajax_nopriv_wc_billingo_plus_check_vat_number', array( __CLASS__, 'check_vat_number_with_ajax' ) );

			//VAT Exempt option for virtual company orders outside of the EU
			add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'vat_exempt_abroad'), 11 );
			add_action( 'woocommerce_checkout_process', array( __CLASS__, 'vat_exempt_abroad_save' ), 11 );

			//VAT Exempt for EU VAT Number orders
			if(WC_Billingo_Plus()->get_option('eu_vat_exempt', 'yes') == 'yes') {
				add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'vat_exempt_eu_vat'), 11 );
			}

			//B2B only option
			if(WC_Billingo_Plus()->get_option('vat_number_required', 'no') == 'yes') {
				add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'require_vat_number') );
			}

		}

		//Helper function to get vat number(backward compatibility)
		public static function get_order_vat_number($order) {
			$vat_number = $order->get_meta('billingo_plus_adoszam');
			if($order->get_meta('_billing_wc_billingo_plus_adoszam')) {
				$vat_number = $order->get_meta('_billing_wc_billingo_plus_adoszam');
			}
			return $vat_number;
		}

		public static function add_vat_number_checkout_field($fields) {

			if(WC_Billingo_Plus()->get_option('vat_number_type', '') == 'toggle') {
				$fields['wc_billingo_plus_company_toggle'] = array(
					 'label' => esc_html__('Company billing', 'wc-billingo-plus'),
					 'type' => 'checkbox',
					 'class' => array( 'form-row-wide' ),
					 'required' => false,
					 'priority' => 29
				);
			}

			if(WC_Billingo_Plus()->get_option('vat_number_type', '') == 'radio') {
				$fields['wc_billingo_plus_company_toggle_radio'] = array(
					 'label' => esc_html__('Are you buying as a private individual or a company?', 'wc-billingo-plus'),
					 'type' => 'radio',
					 'class' => array( 'form-row-wide' ),
					 'required' => true,
					 'priority' => 29,
					 'default' => 'individual',
					 'options' => array(
						 'individual' => _x('Individual', 'customer type', 'wc-billingo-plus'),
						 'company' => _x('Company', 'customer type', 'wc-billingo-plus')
					 )
				);
			}

			$fields['wc_billingo_plus_adoszam'] = apply_filters('wc_billingo_plus_tax_number_field', array(
				 'label' => esc_html__('VAT number', 'wc-billingo-plus'),
				 'placeholder' => _x('12345678-1-12', 'placeholder', 'wc-billingo-plus'),
				 'required' => false,
				 'class' => array('form-row-wide'),
				 'clear' => true,
				 'priority' => WC_Billingo_Plus()->get_option('vat_number_position', 35)
			));

			//Hide placeholder, if EU VAT number is enabled
			if(WC_Billingo_Plus()->get_option('vat_number_eu', 'no') == 'yes') {
				$fields['wc_billingo_plus_adoszam']['placeholder'] = '';
			}

			return $fields;
		}

		public static function align_vat_number_checkout_field($fields) {
			if(WC_Billingo_Plus()->get_option('vat_number_alignment', 'no') == 'yes') {
				$fields['billing']['billing_company']['class'] = array( 'form-row-first' );
				$fields['billing']['wc_billingo_plus_adoszam']['class'] = array( 'form-row-last' );
				if(isset($fields['billing']['billing_vat_number'])) {
					$fields['billing']['billing_vat_number']['class'] = array( 'form-row-last' );
				}
			}
			return $fields;
		}

		public static function save_vat_number( $order_id ) {

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce before this hook runs.
			if ( ! empty( $_POST['wc_billingo_plus_adoszam'] ) ) {
				$order = wc_get_order( $order_id );
				$vat_number = self::sanitize_vat_number( sanitize_text_field( wp_unslash( $_POST['wc_billingo_plus_adoszam'] ) ) );
				// phpcs:enable WordPress.Security.NonceVerification.Missing

				//Clean hungarian vat number format
				if(preg_match('/^\d{11}$/', $vat_number)) {
					$vat_number = preg_replace('/^(\d{8})(\d{1})(\d{2})$/', '$1-$2-$3', $vat_number);
				}
				$order->update_meta_data( '_billing_wc_billingo_plus_adoszam', $vat_number );

				//Get fresh info from the API
				if(preg_match('/^[A-Z]{2}/', $vat_number)) {
					$adoszam_data = self::get_eu_vat_number_data($vat_number);
				} else {
					$adoszam_data = self::get_vat_number_data($vat_number);
				}

				//Save data
				if($adoszam_data) {
					$order->update_meta_data( '_wc_billingo_plus_adoszam_data', $adoszam_data );
				}
				$order->save();
			}
		}

		public static function display_vat_number($order){
			if(!$order->get_meta('_billing_wc_billingo_plus_adoszam')) {
				if($adoszam = $order->get_meta('billingo_plus_adoszam')) {
					echo '<p><strong>'.esc_html__('VAT number', 'wc-billingo-plus').':</strong> ' . esc_html( $adoszam ) . '</p>';
				}
			}
		}

		public static function display_vat_number_in_admin($billing_fields){
			$billing_fields['wc_billingo_plus_adoszam'] = array(
				'label' => __( 'VAT number', 'wc-billingo-plus' ),
				'show' => true,
			);
			return $billing_fields;
		}

		public static function vat_number_validate($fields, $errors) {
			
			//Check HU VAT Number
			if($fields['wc_billingo_plus_adoszam'] && $fields['billing_country'] == 'HU') {

				//Validate general format
				if(preg_match('/^(\d{7})(\d)\-([1-5])\-(0[2-9]|[13][0-9]|2[02-9]|4[0-4]|51)$/', sanitize_text_field($fields['wc_billingo_plus_adoszam'])) || preg_match('/^\d{11}$/', sanitize_text_field($fields['wc_billingo_plus_adoszam']))) {

					//Check with the API too, but only if theres no more errors
					$error_codes = $errors->get_error_codes();
					if(empty( $error_codes )) {
						$adoszam_data = self::get_vat_number_data(sanitize_text_field($fields['wc_billingo_plus_adoszam']));

						//Get ÁFA type
						$afa_type = $fields['wc_billingo_plus_adoszam'][8]; //9th digit
						if(strpos($fields['wc_billingo_plus_adoszam'], '-') !== false) {
							$afa_type = explode('-', $fields['wc_billingo_plus_adoszam'])[1]; //1st digit after a -
						}
						$afa_type_invalid = false;

						//Check for VAT type in NAV response
						if($adoszam_data && isset($adoszam_data['vat_code']) && $adoszam_data['vat_code'] != intval($afa_type)) {
							$afa_type_invalid = true;
						}

						if($adoszam_data && (!$adoszam_data['valid'] || $afa_type_invalid)) {
							$errors->add( 'validation', apply_filters('wc_billingo_plus_tax_validation_nav_message', esc_html__( 'The VAT number is not valid.', 'wc-billingo-plus'), $fields) );
						}
					}

				} else {
					$errors->add( 'validation', apply_filters('wc_billingo_plus_tax_validation_format_message', esc_html__( 'The VAT number format is not valid.', 'wc-billingo-plus'), $fields) );
				}

			}
			
			//Check EU VAT Number
			$eu_countries = WC()->countries->get_european_union_countries();
			$check_eu_vat = (WC_Billingo_Plus()->get_option('vat_number_eu', 'no') == 'yes');
			if($fields['wc_billingo_plus_adoszam'] && $check_eu_vat && in_array($fields['billing_country'], $eu_countries) && $fields['billing_country'] != 'HU') {

				//Validate general format
				if(preg_match('/^[A-Z]{2}/', sanitize_text_field($fields['wc_billingo_plus_adoszam']))) {

					//Check if VAT number is EU, in that case we need to validate the billing country too
					$vat_number = sanitize_text_field($fields['wc_billingo_plus_adoszam']);
					$country_code = substr($vat_number, 0, 2);
					$billing_country = $fields['billing_country'];
					$billing_country = self::get_vat_number_prefix($billing_country);
					if($country_code != $billing_country) {
						$errors->add( 'validation', apply_filters('wc_billingo_plus_eu_vat_number_validation_country_mismatch_message', esc_html__( 'The VAT number is from another country, please select that country in the billing address.', 'wc-billingo-plus'), $fields) );
					}

					//Check with the API too, but only if theres no more errors
					$error_codes = $errors->get_error_codes();
					if(empty( $error_codes )) {
						$adoszam_data = self::get_eu_vat_number_data(sanitize_text_field($fields['wc_billingo_plus_adoszam']));
						if($adoszam_data && !$adoszam_data['valid']) {
							$errors->add( 'validation', apply_filters('wc_billingo_plus_tax_validation_nav_message', esc_html__( 'The VAT number is not valid.', 'wc-billingo-plus'), $fields) );
						}
					}

				} else {
					$errors->add( 'validation', apply_filters('wc_billingo_plus_tax_validation_format_message', esc_html__( 'The VAT number format is not valid.', 'wc-billingo-plus'), $fields) );
				}

			}

			//Check for general errors, like missing vat number
			$ui_type = (WC_Billingo_Plus()->get_option('vat_number_always_show', 'no') == 'yes') ? 'show' : 'default';
			$ui_type = WC_Billingo_Plus()->get_option('vat_number_type', $ui_type);
			
			if($fields['billing_country'] == 'HU' || ($check_eu_vat && in_array($fields['billing_country'], $eu_countries))) {
				if(isset($fields['billing_company']) && $fields['billing_company'] && !$fields['wc_billingo_plus_adoszam']) {
					$errors->add( 'validation', apply_filters('wc_billingo_plus_tax_validation_required_message', esc_html__( 'If you enter a company name, the VAT number field is required.', 'wc-billingo-plus'), $fields) );
				}

				if(isset($fields['wc_billingo_plus_adoszam']) && $fields['wc_billingo_plus_adoszam'] && !$fields['billing_company'] && $ui_type == 'show') {
					$errors->add( 'validation', apply_filters('wc_billingo_plus_company_validation_required_message', esc_html__( 'If you enter a VAT number, the company name field is required.', 'wc-billingo-plus'), $fields) );
				}

				if($ui_type == 'toggle' && isset($fields['wc_billingo_plus_company_toggle']) && $fields['wc_billingo_plus_company_toggle'] && (!$fields['billing_company'] || !$fields['wc_billingo_plus_adoszam'])) {
					$errors->add( 'validation', apply_filters('wc_billingo_plus_company_validation_required_message', esc_html__( 'If you choose company billing, please enter both your company name and VAT number.', 'wc-billingo-plus'), $fields) );
				}
			}

		}

		public static function update_customer_meta($customer_id) {
			$billing_tax_number = !empty( $_POST['wc_billingo_plus_adoszam'] ) ? sanitize_text_field( wp_unslash( $_POST['wc_billingo_plus_adoszam'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce before this hook runs.
			update_user_meta( $customer_id, 'wc_billingo_plus_adoszam', self::sanitize_vat_number( $billing_tax_number ) );
		}

		public static function customer_meta($profileFieldArray) {
			$fieldData = array(
				'label' => __('VAT number', 'wc-billingo-plus'),
				'description' => ''
			);
			$profileFieldArray['billing']['fields']['wc_billingo_plus_adoszam'] = $fieldData;
			return $profileFieldArray;
		}

		public static function add_vat_to_customer_details($data, $customer, $user_id) {
			$data['billing']['wc_billingo_plus_adoszam'] = get_user_meta( $user_id, 'wc_billingo_plus_adoszam', true );
			return $data;
		}

		public static function add_vat_number_to_my_formatted_address( $args, $customer_id, $name ) {
			if($name == 'billing') {
				$args['wc_billingo_plus_adoszam'] = get_user_meta( $customer_id, 'wc_billingo_plus_adoszam', true );
			}
			return $args;
		}

		public static function add_vat_number_to_address( $formats ) {
			if(is_checkout()) return $formats; //Return normal for checkout block address card, because replacement is not solved there

			foreach($formats as $id => $format) {
				$formats[$id] = str_replace("{company}", "{company}{wc_billingo_plus_adoszam}", $format);
			}
			return $formats;
		}

		public static function replace_vat_number_in_address( $replacements, $args ) {
			$replacements['{wc_billingo_plus_adoszam}'] = '';
			if(isset($args['wc_billingo_plus_adoszam']) && !empty($args['wc_billingo_plus_adoszam'])) {
				$replacements['{wc_billingo_plus_adoszam}'] = ' ('.$args['wc_billingo_plus_adoszam'].')';
			}
			return $replacements;
		}

		//Clean up a VAT number coming from user input: strip tags and keep only characters used in HU / EU VAT numbers
		public static function sanitize_vat_number( $vat_number ) {
			if ( ! is_scalar( $vat_number ) ) {
				return '';
			}
			$vat_number = trim( sanitize_text_field( (string) $vat_number ) );
			$vat_number = preg_replace( '/[^A-Za-z0-9 .\-+*]/', '', $vat_number );
			return substr( $vat_number, 0, 32 );
		}

		public static function get_vat_number_data($vat_number) {

			$vat_number = self::sanitize_vat_number( $vat_number );

			//Use the new billingo API to handle this
			$billingo = WC_Billingo_Plus()->get_billingo_api(false);

			//Make API request
			$vat_number_details = $billingo->get("utils/check-tax-number/".$vat_number);

			//Check for http errors
			if(is_wp_error($vat_number_details) || (isset($vat_number_details['result']) && $vat_number_details['result'] == 'external_nav_service_unreachable') || !isset($vat_number_details['result'])) {
				return false;
			}

			//Create response object
			$nav_response = array(
				"valid" => 'unknown'
			);

			//Check for validity
			if($vat_number_details['result'] == 'validation_ok') {
				$nav_response['valid'] = true;
			} else {
				$nav_response['valid'] = false;
			}

			//Set name
			if(isset($vat_number_details['taxpayer_name'])) {
				$nav_response['name'] = $vat_number_details['taxpayer_name'];
			}

			//Check if we have an address
			if(isset($vat_number_details['addresses']) && count($vat_number_details['addresses']) > 0) {
				$address = $vat_number_details['addresses'][0];
				$available_fields = array('country_code', 'postal_code', 'city', 'street_name', 'public_place_category', 'number', 'building', 'staircase', 'floor', 'door');
				$nav_response['address'] = array();
				foreach ($available_fields as $field) {
					if(isset($address[$field])) {
						$nav_response['address'][$field] = $address[$field];
					} else {
						$nav_response['address'][$field] = '';
					}
				}
			}

			return apply_filters('wc_billingo_plus_vat_number_validation_results', $nav_response, $vat_number);
		}

		public static function get_eu_vat_number_data($vat_number) {

			$vat_number = self::sanitize_vat_number( $vat_number );

			//Allow plugins to hook into the vat number validation
			do_action('wc_billingo_plus_before_vat_number_validation', $vat_number);

			//Remove extra characters
			$vat_number = preg_replace('/[^A-Z0-9]/', '', $vat_number);

			//Check with regex match
			if(!preg_match('/^((AT)?U[0-9]{8}|(BE)?0[0-9]{9}|(BG)?[0-9]{9,10}|(CY)?[0-9]{8}[A-Z]|(CZ)?[0-9]{8,10}|(DE)?[0-9]{9}|(DK)?[0-9]{8}|(EE)?[0-9]{9}|(EL|GR)?[0-9]{9}|(ES)?[0-9A-Z][0-9]{7}[0-9A-Z]|(FI)?[0-9]{8}|(FR)?[0-9A-Z]{2}[0-9]{9}|(GB)?([0-9]{9}([0-9]{3})?|[A-Z]{2}[0-9]{3})|(HU)?[0-9]{8}|(IE)?[0-9]S[0-9]{5}[A-Z]|(IT)?[0-9]{11}|(LT)?([0-9]{9}|[0-9]{12})|(LU)?[0-9]{8}|(LV)?[0-9]{11}|(MT)?[0-9]{8}|(NL)?[0-9]{9}B[0-9]{2}|(PL)?[0-9]{10}|(PT)?[0-9]{9}|(RO)?[0-9]{2,10}|(SE)?[0-9]{12}|(SI)?[0-9]{8}|(SK)?[0-9]{10})$/', $vat_number)) {
				return array(
					"valid" => false
				);
			}

			//Setup response
			$response = array(
				'type' => 'EU',
				'valid' => false
			);

			//Get country code
			$country_code = substr($vat_number, 0, 2);
			$response['country_code'] = $country_code;

			//Get vat number
			$vat_number = substr($vat_number, 2);

			//Setup a request for api call
			$request = array(
				'countryCode' => $country_code,
				'vatNumber' => $vat_number
			);

			//Send request via the WP HTTP API
			$api_response = wp_remote_post('https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number', array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept' => 'application/json',
				),
				'body' => wp_json_encode($request),
			));

			//Check for http errors
			if (is_wp_error($api_response)) {
				return $response;
			}
			$api_response = wp_remote_retrieve_body($api_response);

			//Get response body
			$response_body = json_decode($api_response, true);

			//Check for valid response
			if (!is_array($response_body) || !isset($response_body['valid']) || !$response_body['valid']) {
				return $response;
			}

			//Setup data
			$response['valid'] = true;
			$response['vies'] = $response_body; 
			$response['name'] = $response_body['name'];

			//Return response
			return apply_filters('wc_billingo_plus_vat_number_validation_results', $response, $vat_number);
			
		}

		//Create ajax function for vat number check
		public static function check_vat_number_with_ajax() {
			if(isset($_POST['page']) && $_POST['page'] == 'checkout') {
				check_ajax_referer( 'update-order-review', 'security' );
			} else {
				check_ajax_referer( 'woocommerce-edit_address', 'security' );
			}

			//Submitted vat number
			$vat_number = ( isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '' );
			$vat_number_data = false;

			//Try to validate using számlázz.hu api
			if(class_exists( 'WC_Billingo_Plus_Vat_Number_Field' )) {
				if(WC_Billingo_Plus()->get_option('vat_number_eu', 'no') == 'yes' && preg_match('/^[A-Z]{2}/', $vat_number)) {
					$vat_number_data = WC_Billingo_Plus_Vat_Number_Field::get_eu_vat_number_data($vat_number);
				} else {
					$vat_number_data = WC_Billingo_Plus_Vat_Number_Field::get_vat_number_data($vat_number);
				}
			}

			wp_send_json($vat_number_data);
		}

		public static function vat_exempt_abroad($post_data = false) {
			if(WC_Billingo_Plus()->get_option('vat_exempt_abroad', 'no') == 'yes') {
				WC()->customer->set_is_vat_exempt(false);

				//Check selected address type
				parse_str( $post_data, $output );
				$eu_countries = WC()->countries->get_european_union_countries('eu_vat');

				//Check if company name specified
				if(
					isset($output['billing_company']) &&
					isset($output['billing_country']) &&
					!empty($output['billing_company']) &&
					!in_array($output['billing_country'], $eu_countries) &&
					!WC()->cart->needs_shipping()
				) {
					WC()->customer->set_is_vat_exempt(true);
				}

				//EU Vat Number compatibility
				do_action('wc_billingo_plus_after_set_vat_exempt', $output);
			}
		}

		public static function vat_exempt_abroad_save() {
			if(WC_Billingo_Plus()->get_option('vat_exempt_abroad', 'no') == 'yes') {
				WC()->customer->set_is_vat_exempt(false);

				//Check selected address type
				$output = wc_clean( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verified the checkout nonce before this hook runs. Values are sanitized with wc_clean().
				$eu_countries = WC()->countries->get_european_union_countries('eu_vat');

				//Check if company name specified
				if(
					isset($output['billing_company']) &&
					isset($output['billing_country']) &&
					!empty($output['billing_company']) &&
					!in_array($output['billing_country'], $eu_countries) &&
					!WC()->cart->needs_shipping()
				) {
					WC()->customer->set_is_vat_exempt(true);
				}

				//EU Vat Number compatibility
				do_action('wc_billingo_plus_after_set_vat_exempt', $output);
			}
		}

		public static function vat_exempt_eu_vat($post_data = false) {
			if(WC_Billingo_Plus()->get_option('vat_number_eu', 'no') == 'yes') {
				WC()->customer->set_is_vat_exempt(false);

				//Check selected address type
				parse_str( $post_data, $output );
				$eu_countries = WC()->countries->get_european_union_countries('eu_vat');

				//Check if company name specified
				if(
					isset($output['billing_company']) &&
					isset($output['billing_country']) &&
					!empty($output['billing_company']) &&
					in_array($output['billing_country'], $eu_countries) &&
					$output['billing_country'] != 'HU' &&
					isset($output['wc_billingo_plus_adoszam']) &&
					preg_match('/^[A-Z]{2}/', $output['wc_billingo_plus_adoszam'])
				) {

					//Goods are shipped to the shipping address if set, otherwise to the billing address
					$shipping_country = $output['billing_country'];
					if(!empty($output['ship_to_different_address']) && !empty($output['shipping_country'])) {
						$shipping_country = $output['shipping_country'];
					}

					$vat_number = $output['wc_billingo_plus_adoszam'];
					if(self::is_eu_vat_exempt($vat_number, substr($vat_number, 0, 2), $shipping_country)) {
						WC()->customer->set_is_vat_exempt(true);
					}
				}
			}
		}

		/**
		 * Final check for the EU VAT exemption (intra-community supply, Áfa tv. 89. §).
		 * A valid VAT number from another member state is not enough on its own:
		 * physical goods must also be shipped to another EU member state, not to Hungary.
		 * Orders that don't need shipping (services, digital goods) only need the VAT number.
		 */
		public static function is_eu_vat_exempt($vat_number, $vat_country, $shipping_country) {
			$exempt = !empty($vat_country) && $vat_country != 'HU';

			if($exempt && WC()->cart && WC()->cart->needs_shipping()) {
				$eu_countries = WC()->countries->get_european_union_countries('eu_vat');
				$exempt = in_array($shipping_country, $eu_countries) && $shipping_country != 'HU';
			}

			//Allow plugins to change the result, for example for local pickup when the buyer transports the goods abroad
			return (bool) apply_filters('wc_billingo_plus_eu_vat_exempt', $exempt, $vat_number, $vat_country, $shipping_country);
		}

		public static function require_vat_number($fields) {
			$fields['company']['required'] = true;
			return $fields;
		}

		public static function get_vat_number_prefix( $country ) {
			switch ( $country ) {
				case 'GR':
					$vat_prefix = 'EL';
					break;
				default:
					$vat_prefix = $country;
					break;
			}
			return $vat_prefix;
		}

	}

	WC_Billingo_Plus_Vat_Number_Field::init();

endif;
