<?php

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

//Include the dependencies needed to instantiate the block.
add_action('woocommerce_blocks_loaded', function() {
	require_once __DIR__ . '/vat-number-block-integration.php';
	add_action(
		'woocommerce_blocks_checkout_block_registration',
		function( $integration_registry ) {
			$integration_registry->register( new WC_Billingo_Plus_VAT_Number_Block_Integration() );
		}
	);
	
	//Extends the cart schema to include the vat number values
	if(function_exists('woocommerce_store_api_register_endpoint_data')) {
		require_once __DIR__ . '/vat-number-block-endpoints.php';
		WC_Billingo_Plus_VAT_Number_Block_Extend_Store_Endpoint::init();
	}
	
	//Save order meta
	add_action('woocommerce_store_api_checkout_update_order_from_request', function( \WC_Order $order, \WP_REST_Request $request ) {
		$request_data = $request['extensions']['wc-billingo-plus-vat-number'];
		if($request_data['customer_type'] == 'company') {

			//If company name is missing, ask for it
			if(!$request['billing_address']['company']) {
				throw new Exception( esc_html( apply_filters('wc_billingo_plus_company_validation_required_message', esc_html__( 'If you enter a VAT number, the company name field is required.', 'wc-billingo-plus')) ) );
			}

			//Only accept a VAT number made of allowed characters, reject everything else
			$raw_vat_number = ( isset( $request_data['billing_vat_number'] ) && is_string( $request_data['billing_vat_number'] ) ) ? trim( $request_data['billing_vat_number'] ) : '';
			$vat_number = WC_Billingo_Plus_Vat_Number_Field::sanitize_vat_number( $raw_vat_number );
			if ( $vat_number === '' || $vat_number !== $raw_vat_number ) {
				throw new Exception( esc_html( apply_filters('wc_billingo_plus_vat_number_validation_failed_message', esc_html__( 'The VAT number is invalid.', 'wc-billingo-plus')) ) );
			}

			//Check if VAT number is EU, in that case we need to validate the billing country too
			if(preg_match('/^[A-Z]{2}/', $vat_number)) {
				$country_code = substr($vat_number, 0, 2);
				$billing_country = $request['billing_address']['country'];
				$billing_country = WC_Billingo_Plus_Vat_Number_Field::get_vat_number_prefix($billing_country);
				if($country_code != $billing_country) {
					throw new Exception( esc_html( apply_filters('wc_billingo_plus_eu_vat_number_validation_country_mismatch_message', esc_html__( 'The VAT number is from another country, please select that country in the billing address.', 'wc-billingo_plus')) ) );
				}
			}
			
			//Reuse the validation result from the session only if it belongs to this exact VAT number, otherwise validate it again
			$vat_number_data = WC()->session ? WC()->session->get( 'vat-number-data' ) : false;
			$session_vat_number = ( is_array( $vat_number_data ) && isset( $vat_number_data['vat_number'] ) ) ? (string) $vat_number_data['vat_number'] : '';
			if(!isset($vat_number_data['valid']) || !isset($vat_number_data['name']) || $session_vat_number !== $vat_number) {
				if(preg_match('/^[A-Z]{2}/', $vat_number)) {
					$vat_number_data = WC_Billingo_Plus_Vat_Number_Field::get_eu_vat_number_data($vat_number);
				} else {
					$vat_number_data = WC_Billingo_Plus_Vat_Number_Field::get_vat_number_data($vat_number);
				}
			}

			//Maybe validate it again just in case?
			if(!is_array($vat_number_data) || empty($vat_number_data['valid'])) {
				throw new Exception( esc_html( apply_filters('wc_billingo_plus_vat_number_validation_failed_message', esc_html__( 'The VAT number is invalid.', 'wc-billingo-plus')) ) );
			}

			//Save data
			$order->update_meta_data( '_billing_wc_billingo_plus_adoszam', $vat_number );
			$order->update_meta_data( '_wc_billingo_plus_adoszam_data', $vat_number_data );
			$order->save();

			//Update customer meta too
			if(is_user_logged_in()) {
				$customer_id = get_current_user_id();
				update_user_meta( $customer_id, 'wc_billingo_plus_adoszam', $vat_number );
			}

		}

		//If a company name was entered, but not a vat number, throw error
		if($request_data['customer_type'] == 'individual') {
			if($request['billing_address']['company']) {
				throw new Exception( esc_html( apply_filters('wc_billingo_plus_tax_validation_required_message', esc_html__( 'If you enter a company name, the VAT number field is required.', 'wc-billingo-plus')) ) );
			}
		}
	}, 10, 2);

});