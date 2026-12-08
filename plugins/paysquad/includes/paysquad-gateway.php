<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Gateway_Paysquad extends WC_Payment_Gateway {
	private static $instance;
	/**
	 * @var array|array[]
	 */
	public $form_fields;

	/**
	 * @var string Production or Sandbox
	 */
	public $environment;

	/**
	 * @var string
	 */
	public $description;
	/**
	 * @var string
	 */
	public $title;
	/**
	 * @var array|string[]
	 */
	public $supports;
	/**
	 * @var string
	 */
	public $method_description;
	/**
	 * @var string
	 */
	public $method_title;
	/**
	 * @var false
	 */
	public $has_fields;
	/**
	 * @var string
	 */
	public $icon;
	/**
	 * @var string
	 */
	public $id = 'paysquad';

	public function __construct() {
		self::$instance = $this;

//		$this->id = 'paysquad';
		$this->icon               = plugin_dir_url(dirname(__FILE__)) . 'assets/img/paysquad_logo.png';
		$this->has_fields         = false;
		$this->method_title       = 'Paysquad: Pay Together';
		$this->method_description = 'Enable customers to start a Paysquad at checkout and share a link to split the cost with others. <a href="https://www.paysquad.co/business" target="_blank">Find out more</a>.';
		$this->supports           = array( 'products', 'refunds' );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = 'Paysquad: Pay Together';
		$this->description = 'Start a Paysquad and share a link to split the cost with others.';
		$this->enabled     = $this->get_option( 'enabled' );
		$this->environment = $this->get_option( 'environment' );
		$this->validate_currency();

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array(
			$this,
			'process_admin_options'
		) );
	}

	public function init_form_fields() {
		$this->form_fields = array(

			'enabled' => array(
				'title'   => 'Enable/Disable',
				'type'    => 'checkbox',
				'label'   => 'Enable Paysquad Payment Gateway',
				'default' => 'yes'
			),

			'environment' => array(
				'title'       => 'Environment',
				'type'        => 'select',
				'description' => 'Choose the Paysquad environment you wish to issue payments for.',
				'default'     => 'sandbox',
				'desc_tip'    => true,
				'options'     => array(
					'sandbox'    => 'Sandbox',
					'production' => 'Production',
				),
			),

			'sandbox_merchant_id'            => array(
				'title'       => 'Merchant ID (Sandbox)',
				'type'        => 'text',
				'description' => 'Enter your merchant ID from the Paysquad sandbox environment.',
				'default'     => '',
				'desc_tip'    => true,
				'class'       => 'paysquad-sandbox-field'
			),
			'sandbox_merchant_secret'        => array(
				'title'       => 'Merchant Secret (Sandbox)',
				'type'        => 'password',
				'description' => 'Enter your merchant secret from the Paysquad sandbox environment.',
				'default'     => '',
				'desc_tip'    => true,
				'class'       => 'paysquad-sandbox-field'
			),
			'sandbox_webhook_signing_key'    => array(
				'title'       => 'Webhook Signing Key (Sandbox)',
				'type'        => 'password',
				'description' => 'Enter your webhook signing key from the Paysquad sandbox environment. This is used to verify that live events are coming from the Paysquad only.',
				'default'     => '',
				'desc_tip'    => true,
				'class'       => 'paysquad-sandbox-field'
			),
			'production_merchant_id'         => array(
				'title'       => 'Merchant ID (Production)',
				'type'        => 'text',
				'description' => 'Enter your Production Merchant ID.',
				'default'     => '',
				'desc_tip'    => true,
				'class'       => 'paysquad-production-field'
			),
			'production_merchant_secret'     => array(
				'title'       => 'Merchant Secret (Production)',
				'type'        => 'password',
				'description' => 'Enter your Production Merchant Secret.',
				'default'     => '',
				'desc_tip'    => true,
				'class'       => 'paysquad-production-field'
			),
			'production_webhook_signing_key' => array(
				'title'       => 'Webhook Signing Key (Production)',
				'type'        => 'password',
				'description' => 'Enter your Production Webhook Signing Key. This is used to verify that live events are coming from the Paysquad Production servers.',
				'default'     => '',
				'desc_tip'    => true,
				'class'       => 'paysquad-production-field',
			),
		);
	}

	public function is_account_partially_onboarded(): bool {
		return !$this->is_configured();
	}

	public function validate_currency() {

		$currencyList = [
			"USD",
			"AED",
			"AFN",
			"ALL",
			"AMD",
			"ANG",
			"AOA",
			"ARS",
			"AUD",
			"AWG",
			"AZN",
			"BAM",
			"BBD",
			"BDT",
			"BGN",
			"BIF",
			"BMD",
			"BND",
			"BOB",
			"BRL",
			"BSD",
			"BWP",
			"BYN",
			"BZD",
			"CAD",
			"CDF",
			"CHF",
			"CLP",
			"CNY",
			"COP",
			"CRC",
			"CVE",
			"CZK",
			"DJF",
			"DKK",
			"DOP",
			"DZD",
			"EGP",
			"ETB",
			"EUR",
			"FJD",
			"FKP",
			"GBP",
			"GEL",
			"GIP",
			"GMD",
			"GNF",
			"GTQ",
			"GYD",
			"HKD",
			"HNL",
			"HTG",
			"HUF",
			"IDR",
			"ILS",
			"INR",
			"ISK",
			"JMD",
			"JPY",
			"KES",
			"KGS",
			"KHR",
			"KMF",
			"KRW",
			"KYD",
			"KZT",
			"LAK",
			"LBP",
			"LKR",
			"LRD",
			"LSL",
			"MAD",
			"MDL",
			"MGA",
			"MKD",
			"MMK",
			"MNT",
			"MOP",
			"MUR",
			"MVR",
			"MWK",
			"MXN",
			"MYR",
			"MZN",
			"NAD",
			"NGN",
			"NIO",
			"NOK",
			"NPR",
			"NZD",
			"PAB",
			"PEN",
			"PGK",
			"PHP",
			"PKR",
			"PLN",
			"PYG",
			"QAR",
			"RON",
			"RSD",
			"RUB",
			"RWF",
			"SAR",
			"SBD",
			"SCR",
			"SEK",
			"SGD",
			"SHP",
			"SLE",
			"SOS",
			"SRD",
			"STD",
			"SZL",
			"THB",
			"TJS",
			"TOP",
			"TRY",
			"TTD",
			"TWD",
			"TZS",
			"UAH",
			"UGX",
			"UYU",
			"UZS",
			"VND",
			"VUV",
			"WST",
			"XAF",
			"XCD",
			"XOF",
			"XPF",
			"YER",
			"ZAR",
			"ZMW"
		];

		$selected_currency = get_woocommerce_currency();

		if ( ! in_array( $selected_currency, $currencyList ) ) {
			wc_add_notice( 'Selected currency is not supported by Paysquad.', 'error' );
			$this->enabled = 'no';
		}
	}

	public function process_payment( $order_id ) {

		$order = wc_get_order( $order_id );

		if ($order->get_total() * 100 < PaysquadHelper::get_minimum_amount()) {
			wc_add_notice( 'Payment error: ' . 'You must have a minimum amount in your cart of at least ' . wc_price(PaysquadHelper::get_minimum_amount() / 100) . ' to use Paysquad.', 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => ''
			);
		}

		$logger     = new WC_Logger();
		$order_data = $this->transform_order_data( $order );

		// Keep customer details in the API request only, not in diagnostic logs.
		$log_data = $order_data;
		unset( $log_data['checkoutCustomer'] );
		$logger->add( $this->environment . '_paysquad_transformed', wp_json_encode( $log_data ) );

		$config = $this->get_configuration( $this->environment );

		$response = $this->create_paysquad( $order_data, $config );

		$code = wp_remote_retrieve_response_code( $response );

		if ( $code == 401 ) {
			wc_add_notice( 'Payment error: ' . 'Paysquad has not been setup correctly. If you are an admin, check your merchant details', 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => ''
			);
		} else if ( is_wp_error( $response ) ) {
			// Handle error
			$error_message = $response->get_error_message();
			$logger->add( 'paysquad_is_wp_error', $error_message );
			wc_add_notice( 'Payment error: ' . $error_message, 'error' );

			return array(
				'result'   => 'failure',
				'redirect' => ''
			);
		} else {

			// Handle successful response
			$response_body = wp_remote_retrieve_body( $response );
			$response_data = json_decode( $response_body, true );


			if ( isset( $response_data['paySquadId'] ) ) {

				$paySquadId = $response_data['paySquadId'];
				$order->update_meta_data( 'paysquad_id', $paySquadId );
				$order->update_meta_data( 'paysquad_environment', $config->environment ); // The environment that sent the request.

				$contributionLink = $response_data['contributionLink'];

				$order->update_meta_data( 'paysquad_flow_link', $contributionLink );
				$order->update_status( 'on-hold', 'Awaiting Paysquad payment' );

				return array(
					'result'   => 'success',
					'redirect' => $contributionLink
				);


			} else {
				$logger->add( 'paysquad_error', 'paySquadId not found in response' );
				wc_add_notice( 'Payment error: Unknown error', 'error' );

				return array(
					'result'   => 'failure',
					'redirect' => ''
				);
			}

		}


	}

	/**
	 * Refund all or part of a completed Paysquad from the WooCommerce order screen.
	 *
	 * @param int        $order_id WooCommerce order ID.
	 * @param float|null $amount   Amount in the order currency.
	 * @param string     $reason   Merchant-supplied refund reason.
	 *
	 * @return true|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || 'paysquad' !== $order->get_payment_method() ) {
			return new WP_Error( 'paysquad_refund_invalid_order', 'Paysquad could not refund this order because its payment details are invalid.' );
		}

		if ( ! is_numeric( $amount ) || (float) $amount <= 0 ) {
			return new WP_Error( 'paysquad_refund_invalid_amount', 'Enter a refund amount greater than zero.' );
		}

		$paysquad_id = trim( (string) $order->get_meta( 'paysquad_id' ) );
		if ( '' === $paysquad_id || ! wp_is_uuid( $paysquad_id ) ) {
			return new WP_Error( 'paysquad_refund_missing_id', 'Paysquad could not refund this order because its Paysquad ID is missing or invalid.' );
		}

		$environment = $this->validate_refund_environment( $order->get_meta( 'paysquad_environment' ) );
		if ( is_wp_error( $environment ) ) {
			return $environment;
		}

		$config = $this->get_configuration( $environment );
		if ( empty( $config->merchant_id ) || empty( $config->merchant_secret ) ) {
			return new WP_Error( 'paysquad_refund_not_configured', 'Paysquad refunds are not configured for the environment used by this order. Check the merchant credentials in WooCommerce settings.' );
		}

		$currency      = trim( (string) $order->get_currency() );
		$refund_amount = PaysquadHelper::get_paysquad_amount( $amount, $currency );
		if ( '' === $currency || $refund_amount <= 0 ) {
			return new WP_Error( 'paysquad_refund_invalid_currency_amount', 'Paysquad could not convert the requested refund into the order currency.' );
		}

		$position        = $this->get_refund_position( $order );
		$reference       = sprintf( 'woocommerce-order-%d-refund-%d', $order->get_id(), $position );
		$idempotency_key = sprintf( 'woocommerce:%s:order:%d:refund:%d', strtolower( $paysquad_id ), $order->get_id(), $position );
		$request_body    = array(
			'paySquadId'  => $paysquad_id,
			'refundAmount' => $refund_amount,
			'description'  => (string) $reason,
			'reference'    => $reference,
		);

		$response = wp_remote_post(
			$config->get_refund_url(),
			array(
				'body'        => wp_json_encode( $request_body ),
				'headers'     => array(
					'Authorization'   => 'Basic ' . $config->get_token(),
					'Content-Type'    => 'application/json',
					'Idempotency-Key' => $idempotency_key,
				),
				'method'      => 'POST',
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log_refund_error( $order, 0, $response->get_error_message() );

			return new WP_Error( 'paysquad_refund_transport_error', 'Paysquad could not be reached. No additional refund will be created if you retry this request.' );
		}

		$status_code   = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$response_data = json_decode( $response_body, true );

		if ( 202 !== $status_code ) {
			$message = $this->get_refund_error_message( $status_code, $response_data );
			$this->log_refund_error( $order, $status_code, $message );

			return new WP_Error( 'paysquad_refund_rejected', $message );
		}

		if (
			! is_array( $response_data ) ||
			empty( $response_data['paySquadId'] ) ||
			0 !== strcasecmp( $paysquad_id, trim( (string) $response_data['paySquadId'] ) ) ||
			! isset( $response_data['refundAmount'] ) ||
			(int) $response_data['refundAmount'] !== $refund_amount
		) {
			$this->log_refund_error( $order, $status_code, 'The refund response did not match the request.' );

			return new WP_Error( 'paysquad_refund_invalid_response', 'Paysquad returned an invalid refund confirmation. Retry the same request safely or contact Paysquad support.' );
		}

		return true;
	}

	/**
	 * Determine the stable ordinal used to identify a WooCommerce refund.
	 *
	 * WooCommerce saves the current refund before invoking the gateway, but only
	 * marks it as payment-refunded after this method succeeds. Failed refund
	 * records may be deleted, so their database IDs cannot safely identify a retry.
	 *
	 * @param WC_Order $order WooCommerce order.
	 *
	 * @return int
	 */
	private function get_refund_position( $order ) {
		$completed_refunds = 0;

		foreach ( $order->get_refunds() as $refund ) {
			if ( $refund->get_refunded_payment() ) {
				$completed_refunds++;
			}
		}

		return $completed_refunds + 1;
	}

	/**
	 * Validate and normalize the environment stored against the original order.
	 *
	 * @param mixed $environment Stored order environment.
	 *
	 * @return string|WP_Error
	 */
	private function validate_refund_environment( $environment ) {
		$environment = strtolower( trim( (string) $environment ) );

		if ( ! in_array( $environment, array( 'sandbox', 'production' ), true ) ) {
			return new WP_Error( 'paysquad_refund_invalid_environment', 'Paysquad could not refund this order because its payment environment is missing or invalid.' );
		}

		return $environment;
	}

	/**
	 * Build an actionable, sanitized error for the WooCommerce administrator.
	 *
	 * @param int   $status_code  HTTP status code.
	 * @param mixed $response_data Decoded response body.
	 *
	 * @return string
	 */
	private function get_refund_error_message( $status_code, $response_data ) {
		if ( is_array( $response_data ) ) {
			foreach ( array( 'detail', 'title' ) as $field ) {
				if ( ! empty( $response_data[ $field ] ) && is_string( $response_data[ $field ] ) ) {
					return sanitize_text_field( $response_data[ $field ] );
				}
			}
		}

		$messages = array(
			400 => 'Paysquad rejected the refund. Check the requested amount and the remaining refundable balance.',
			401 => 'Paysquad rejected the merchant credentials. Check the credentials for this order\'s environment.',
			404 => 'Paysquad could not find a completed Paysquad for this order.',
			409 => 'This refund request conflicts with an earlier request. Retry with the original amount and reason or contact Paysquad support.',
		);

		return $messages[ $status_code ] ?? 'Paysquad could not complete the refund. Retry the request or contact Paysquad support.';
	}

	/**
	 * Log refund failures without request credentials or response payloads.
	 *
	 * @param WC_Order $order       WooCommerce order.
	 * @param int      $status_code HTTP status code, or zero for transport errors.
	 * @param string   $message     Sanitized error message.
	 */
	private function log_refund_error( $order, $status_code, $message ) {
		wc_get_logger()->error(
			sprintf(
				'Paysquad refund failed for WooCommerce order %d (HTTP %d): %s',
				$order->get_id(),
				$status_code,
				sanitize_text_field( $message )
			),
			array( 'source' => 'paysquad' )
		);
	}

	private function create_paysquad( $order_data, Paysquad_Configuration $config ) {

		// Initialize the logger
		//    $logger = new WC_Logger();
//                $logger->add('paysquad_before_encode', 'Before encode: ' . $beforeencode);
//                $logger->add('paysquad_after_encode', 'Base 64 encoded: ' . $credentials);

		$args = array(
			'body'        => wp_json_encode( $order_data ),
			'headers'     => array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Basic ' . $config->get_token()
			),
			'method'      => 'POST',
			'data_format' => 'body'
		);

		// Make the HTTP POST request
		return wp_remote_post( $config->get_create_url(), $args );
	}

	private function transform_order_data( $order ) {
		// Assuming the order has line items
		$items = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			$product = $item->get_product();
			$items[] = array(
				'id'          => (string) $item_id,
				'description' => $product->get_name(),
				'price'       => PaysquadHelper::get_paysquad_amount($item->get_total()),
				'imageUrl'    => wp_get_attachment_url( $product->get_image_id() )
			);
		}

		$order_data = array(
			'items'    => $items,
			'currency' => $order->get_currency(),
			'total'    => PaysquadHelper::get_paysquad_amount($order->get_total()),
			'meta' => (string) $order->get_id(), // Used to match the Paysquad back to this order on webhooks.
		);

		$billing_first_name = trim( (string) $order->get_billing_first_name() );
		$billing_last_name  = trim( (string) $order->get_billing_last_name() );
		$billing_full_name  = trim( $billing_first_name . ' ' . $billing_last_name );
		$billing_email      = trim( (string) $order->get_billing_email() );
		$checkout_customer  = array();

		if ( '' !== $billing_full_name ) {
			$checkout_customer['fullName'] = $billing_full_name;
		}
		if ( '' !== $billing_email ) {
			$checkout_customer['email'] = $billing_email;
		}
		if ( ! empty( $checkout_customer ) ) {
			$order_data['checkoutCustomer'] = $checkout_customer;
		}

		// The human-facing order number the merchant reconciles against (may differ from the order ID).
		$merchant_reference = substr( (string) $order->get_order_number(), 0, 200 );
		if ( '' !== $merchant_reference ) {
			$order_data['merchantReference'] = $merchant_reference;
		}

		return $order_data;
	}

	//Gets the configuration for an environment
	public function get_configuration( $environment ): Paysquad_Configuration {

		if ( strcasecmp($environment, 'Production') === 0 ) {

			return new Paysquad_Configuration(
				$this->get_option( 'production_merchant_id' ),
				$this->get_option( 'production_merchant_secret' ),
				$this->get_option( 'production_webhook_signing_key' ),
				'https://api.paysquad.co/',
				$environment
			);
		} else {
			return new Paysquad_Configuration(
				$this->get_option( 'sandbox_merchant_id' ),
				$this->get_option( 'sandbox_merchant_secret' ),
				$this->get_option( 'sandbox_webhook_signing_key' ),
				'https://api.sandbox.paysquad.co/',
				$environment
			);
		}
	}

	public static function get_instance() {
		return self::$instance;
	}

	public function is_configured() {
		$environment = 'production' === $this->environment ? 'production' : 'sandbox';

		return ! empty( $this->get_option( $environment . '_merchant_id' ) )
			&& ! empty( $this->get_option( $environment . '_merchant_secret' ) )
			&& ! empty( $this->get_option( $environment . '_webhook_signing_key' ) );
	}
}
