<?php
use Automattic\WooCommerce\Blocks\StoreApi\Schemas\CartSchema;
use Automattic\WooCommerce\Blocks\StoreApi\Schemas\CheckoutSchema;

//Extend Store API
class WC_Billingo_Plus_VAT_Number_Block_Extend_Store_Endpoint {
	/**
	 * Stores Rest Extending instance.
	 *
	 * @var ExtendRestApi
	 */
	private static $extend;

	/**
	 * Plugin Identifier, unique to each plugin.
	 *
	 * @var string
	 */
	const IDENTIFIER = 'wc-billingo-plus-vat-number';

	/**
	 * Bootstraps the class and hooks required data.
	 *
	 */
	public static function init() {
		self::extend_store();

		//Recheck the EU VAT exemption when the address changes and on checkout submit, since it depends on the shipping country
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( __CLASS__, 'recheck_eu_vat_exempt' ) );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'recheck_eu_vat_exempt' ) );
	}

	public static function is_eu_vat_exempt( $vat_number, $vat_country, $customer ) {
		$shipping_country = $customer->get_shipping_country() ? $customer->get_shipping_country() : $customer->get_billing_country();
		return WC_Billingo_Plus_Vat_Number_Field::is_eu_vat_exempt( $vat_number, $vat_country, $shipping_country );
	}

	public static function recheck_eu_vat_exempt( $customer ) {
		$vat_number_data = WC()->session ? WC()->session->get( 'vat-number-data' ) : false;

		//Only touch the exemption if it was set by an EU VAT number, so other plugins' exemptions are kept
		if(
			!is_array($vat_number_data) ||
			!isset($vat_number_data['customer_type'], $vat_number_data['vat_number'], $vat_number_data['country_code']) ||
			$vat_number_data['customer_type'] != 'company' ||
			!preg_match('/^[A-Z]{2}/', $vat_number_data['vat_number'])
		) {
			return;
		}

		$customer->set_is_vat_exempt( self::is_eu_vat_exempt( $vat_number_data['vat_number'], $vat_number_data['country_code'], $customer ) );
	}

	/**
	 * Registers the actual data into each endpoint.
	 */
	public static function extend_store() {

		woocommerce_store_api_register_endpoint_data([
			'endpoint' => CartSchema::IDENTIFIER,
			'namespace' => 'wc-billingo-plus-vat-number',
			'schema_callback' => [ 'WC_Billingo_Plus_VAT_Number_Block_Extend_Store_Endpoint', 'extend_cart_schema' ],
			'schema_type' => ARRAY_A,
			'data_callback' => function () {
	
				//Check for saved value in case of logged in users
				$saved_vat_number = false;
				if(is_user_logged_in()) {
					$customer_id = get_current_user_id();
					$saved_vat_number = get_user_meta( $customer_id, 'wc_billingo_plus_adoszam', true );
				}

				//Setup vat number data
				$vat_number_data = WC()->session->get( 'vat-number-data' );
				if(!$vat_number_data) {
					$vat_number_data = array(
						'vat_number' => '',
						'customer_type' => 'individual'
					);

					if($saved_vat_number) {
						$vat_number_data['vat_number'] = $saved_vat_number;
						$vat_number_data['customer_type'] = 'company';
					}
				}

				return $vat_number_data;
			},
		]);
	
		woocommerce_store_api_register_endpoint_data([
			'endpoint' => CheckoutSchema::IDENTIFIER,
			'namespace' => 'wc-billingo-plus-vat-number',
			'schema_callback' => [ 'WC_Billingo_Plus_VAT_Number_Block_Extend_Store_Endpoint', 'extend_checkout_schema' ],
			'schema_type' => ARRAY_A,
		]);
	
		woocommerce_store_api_register_update_callback([
			'namespace' => 'wc-billingo-plus-vat-number',
			'callback' => function( $data ) {
				if ( isset( $data['vat_number'] ) ) {

					//Clean up the VAT number before it is validated and stored in the session
					$data['vat_number'] = WC_Billingo_Plus_Vat_Number_Field::sanitize_vat_number( $data['vat_number'] );

					//Reset vat exemption
					WC()->customer->set_is_vat_exempt(false);

					//If starts with two letters, its an EU VAT number
					if(preg_match('/^[A-Z]{2}/', $data['vat_number'])) {

						//In that case, get EU vat number data
						$vat_number_data = WC_Billingo_Plus_Vat_Number_Field::get_eu_vat_number_data($data['vat_number']);

						//Set VAT exempt if the vat number is not from Hungary and the goods are shipped to another EU country
						if(isset($vat_number_data['country_code'])) {
							WC()->customer->set_is_vat_exempt(self::is_eu_vat_exempt($data['vat_number'], $vat_number_data['country_code'], WC()->customer));
						}

					} else {

						//Otherwise, get Hungarian VAT number data
						$vat_number_data = WC_Billingo_Plus_Vat_Number_Field::get_vat_number_data($data['vat_number']);
						
					}

					//Save in session
					if ( ! is_array( $vat_number_data ) ) {
						$vat_number_data = array();
					}
					$vat_number_data['vat_number'] = $data['vat_number'];
					$vat_number_data['customer_type'] = 'company';
					WC()->session->set( 'vat-number-data', $vat_number_data );
					
				} else {

					$vat_number_data = WC()->session->get( 'vat-number-data' );
					if(!$vat_number_data) {
						$vat_number_data = array(
							'vat_number' => '',
						);
					}
					$vat_number_data['customer_type'] = 'individual';

					WC()->session->set( 'vat-number-data', $vat_number_data );
					WC()->customer->set_is_vat_exempt(false);
				}
			}
		]);
		
	}

	//Register schema into the Checkout endpoint.
	public static function extend_cart_schema() {
		return [
			'customer_type' => [
				'description' => 'Type of the customer, individual or company',
				'type' => 'string',
				'context' => [ 'view', 'edit' ],
				'readonly' => true,
				'arg_options' => [
					'validate_callback' => function( $value ) {
						return is_string($value) && in_array($value, ['individual', 'company']);
					},
				]
			],
			'billing_vat_number' => [
				'description' => 'The entered VAT/TAX number',
				'type' => 'string',
				'context' => [ 'view', 'edit' ],
				'readonly' => true,
				'optional' => true,
				'arg_options' => [
					'validate_callback' => function( $value ) {
						return is_string( $value );
					},
				]
			],
			'billing_vat_number_info' => [
				'description' => 'The entered VAT/TAX number info',
				'type' => 'object',
				'context' => [ 'view', 'edit' ],
				'readonly' => true,
				'optional' => true,
			]
		];
	}

	//Register schema into the Checkout endpoint.
	public static function extend_checkout_schema() {
		return [
			'customer_type' => [
				'description' => 'Type of the customer, individual or company',
				'type' => 'string',
				'context' => [ 'view', 'edit' ],
				'readonly' => true,
				'arg_options' => [
					'validate_callback' => function( $value ) {
						return is_string($value) && in_array($value, ['individual', 'company']);
					},
				]
			],
			'billing_vat_number' => [
				'description' => 'The entered VAT/TAX number',
				'type' => 'string',
				'context' => [ 'view', 'edit' ],
				'readonly' => true,
				'optional' => true,
				'arg_options' => [
					'validate_callback' => function( $value ) {
						return is_string( $value );
					},
				]
			],
			'billing_vat_number_info' => [
				'description' => 'The entered VAT/TAX number info',
				'type' => 'any',
				'context' => [ 'view', 'edit' ],
				'readonly' => true,
				'optional' => true
			]
		];
	}

}