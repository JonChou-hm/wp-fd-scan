<?php
/**
 * API interraction implementation
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

defined( __NAMESPACE__ . '\PATH' ) || die();

if ( class_exists( __NAMESPACE__ . '\Wetail_Payments_Swish_API' ) ) {
	return;
}

/**
 * API interaction implementation.
 *
 * Provides methods for creating and retrieving payment requests
 * through the Swish API.
 *
 * @package Wetail\Swish
 */
final class Wetail_Payments_Swish_API {

	/**
	 * Self instance
	 *
	 * @var self
	 */
	private static $instance;
	/**
	 * API base url
	 *
	 * @var string
	 */
	private $base_url;
	/**
	 * Swish payee alias
	 *
	 * @var string
	 */
	private $payee_alias;

	/**
	 * Retrieves the singleton instance of the class, creating it if it does not already exist.
	 *
	 * @param string $base_url The base URL to be used for the instance.
	 * @param string $payee_alias Payee alias.
	 */
	public static function instance( $base_url, $payee_alias ) {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self( $base_url, $payee_alias );
		}

		return self::$instance;
	}

	/**
	 * Constructor method for initializing the class with base URL and payee alias.
	 *
	 * @param string $base_url The base URL to be used in the class.
	 * @param string $payee_alias The alias of the payee.
	 *
	 * @return void
	 */
	public function __construct( $base_url, $payee_alias ) {
		$this->base_url    = wp_unslash( $base_url );
		$this->payee_alias = $payee_alias;
	}

	/**
	 * Creates a payment request from the given WooCommerce order.
	 *
	 * @param \WC_Order $order The WooCommerce order object for which the payment request is to be created.
	 *
	 * @return array|\WP_Error Returns an associative array containing UUID, callback identifier, and payment token if successful.
	 *                        Returns a WP_Error object in case of errors.
	 */
	public function create_payment_request_from_order( $order, $swish_number = false ) {
		Wetail_Payments_Swish::debug( $order->get_id() );
		$callback_identifier = self::create_uuid();
		$uuid                = self::create_uuid();

		if ( ! $swish_number ) {
			$swish_number = $order->get_billing_phone();
            Wetail_Payments_Swish::log( 'Swish number not provided, using order billing phone.', \WC_Log_Levels::WARNING );
		}

		$order->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'callback_identifier' ), $callback_identifier, true );
		$order->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'payment_request_uuid' ), $uuid, true );
		$order->save_meta_data();
		$order->save();

		$payload = array(
			'payeePaymentReference' => $order->get_id(),
			'callbackUrl'           => Wetail_Payments_Swish_Callbacks::get_callback_url(),
			'payeeAlias'            => $this->payee_alias,
			'currency'              => $order->get_currency(),
			'amount'                => $order->get_total(),
			'message'               => '',
			'payerAlias'            => Wetail_Payments_Swish_Utils::normalize_phone_number_for_swish( $swish_number ),
			'callbackIdentifier'    => $callback_identifier,
		);

		$data_to_log = $payload;
		$data_to_log['payerAlias'] = 'PAYER_ALIAS_MASKED-'.hash( 'sha256', $payload['payerAlias'] );

		Wetail_Payments_Swish::debug( $data_to_log );
		$url = $this->base_url . '/api/v2/paymentrequests/' . $uuid;
		Wetail_Payments_Swish::debug( $url );
		$response = wp_remote_request(
			$url,
			array(
				'method'    => 'PUT',
				'headers'   => array(
					'content-type' => 'application/json',
					'x-merchant-id' => $this->payee_alias,
				),
				'body'      => wp_json_encode( $payload ),
				'sslverify' => true,
				'curl_ssl_version' => CURL_SSLVERSION_TLSv1_2,
			)
		);
		$responded_at = time();

		$body = wp_remote_retrieve_body( $response );
		Wetail_Payments_Swish::debug( $response );
		Wetail_Payments_Swish::debug( wp_remote_retrieve_response_code( $response ) );

		if ( is_wp_error( $response ) ) {
			Wetail_Payments_Swish::log( 'Error creating payment request: ' . $response->get_error_message(), \WC_Log_Levels::ERROR );

			return $response;
		}

		// phpcs:ignore Generic.Commenting.DocComment.MissingShort
		/** @noinspection PhpComposerExtensionStubsInspection */
		$body = json_decode( $body, true );

		if ( wp_remote_retrieve_response_code( $response ) !== 201 ) {
			Wetail_Payments_Swish::log( 'Error creating payment request: ' . wp_remote_retrieve_response_message( $response ), \WC_Log_Levels::ERROR );
			$error_code = $body[0]['errorCode'] ?? false;
			if ( $error_code ) {
				$error_code = Wetail_Payments_Swish_Utils::sanitize_error_code_for_note( $error_code );
			}
			Wetail_Payments_Swish::debug( $error_code?: 'no error code' );
			Wetail_Payments_Swish::debug( Wetail_Payments_Swish_Utils::explain_error_code( $error_code ) );
			Wetail_Payments_Swish::debug( $body[0]['errorMessage'] ?? 'no error message' );
			Wetail_Payments_Swish::debug( $body[0]['additionalInformation'] ?? 'no additionalInformation' );

			return new \WP_Error( 'swish_payment_request_error', wp_remote_retrieve_response_message( $response ), array( 'status' => wp_remote_retrieve_response_code( $response ), 'swish_code' => $error_code ) );
		}

		Wetail_Payments_Swish::log( 'Payment request created with UUID: ' . $uuid . ' and callback identifier: ' . $callback_identifier, \WC_Log_Levels::INFO );
		$headers = Wetail_Payments_Swish_Utils::extract_response_headers( $response );
		Wetail_Payments_Swish::debug( $headers );

		$payment_token = $headers['paymentrequesttoken'] ?? false;

		$order->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'payment_token' ), $payment_token, true );
		$order->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'payment_request_created_at' ), $responded_at, true );
		$order->add_meta_data( Wetail_Payments_Swish_Utils::prefix( 'payment_request_not_valid_after' ), $responded_at + 3 * MINUTE_IN_SECONDS - 10, true );
		$order->save();

		return array(
			'uuid'                => $uuid,
			'callback_identifier' => $callback_identifier,
			'id'                  => $uuid,
			'token'               => $payment_token,
		);
	}

	/**
	 * Retrieves the payment request information by UUID.
	 *
	 * @param string $uuid The unique identifier of the payment request.
	 *
	 * @return array|\WP_Error Returns an associative array containing the payment request details on success.
	 *                         Returns a \WP_Error object if there is an error retrieving the payment request.
	 */
	public function get_payment_request( $uuid ) {
		$response = wp_remote_get(
			$this->base_url . '/api/v1/paymentrequests/' . $uuid,
			array(
				'sslverify' => true,
				'curl_ssl_version' => CURL_SSLVERSION_TLSv1_2,
				'headers' => array(
					'x-merchant-id' => $this->payee_alias,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			Wetail_Payments_Swish::log( 'Error getting payment request #UUID' . $uuid . ': ' . $response->get_error_message(), \WC_Log_Levels::ERROR );
		}
		if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
			Wetail_Payments_Swish::log( 'Error getting payment request #UUID' . $uuid . ': ' . wp_remote_retrieve_response_message( $response ), \WC_Log_Levels::ERROR );

			return new \WP_Error( 'swish_payment_request_error', wp_remote_retrieve_response_message( $response ), array( 'status' => wp_remote_retrieve_response_code( $response ) ) );
		}

		return json_decode( wp_remote_retrieve_body( $response ), true );
	}

	/**
	 * Generates a new UUID (Universally Unique Identifier) in an uppercase format without dashes.
	 *
	 * @return string The generated UUID.
	 */
	private static function create_uuid() {
		return strtoupper( str_replace( '-', '', wp_generate_uuid4() ) );
	}

	/**
	 * Creates a refund for the given order based on the specified amount and reason.
	 *
	 * @param \WC_Order $order The order object for which the refund is to be created.
	 * @param float $amount The amount to refund.
	 * @param string $reason The reason for the refund.
	 *
	 * @return array|\WP_Error Returns an array containing the refund UUID and callback identifier if successful,
	 *                        or a WP_Error object if the request fails.
	 */
	public function create_refund_from_order( $order, $amount, $reason ) {
		$callback_identifier = self::create_uuid();
		$instruction_uuid = self::create_uuid();
		$payload = array(
//			'payerAlias'               => Wetail_Swish_Utils::normalize_phone_number_for_swish( $order->get_billing_phone() ),
			'payerAlias'               => $this->payee_alias,
			'currency'                 => $order->get_currency(),
			'callbackUrl'              => Wetail_Payments_Swish_Callbacks::get_callback_url('refund'),
			'originalPaymentReference' => $order->get_transaction_id(),
			'amount'                   => $amount,
			'message'                  => $reason,
			'callbackIdentifier'       => $callback_identifier,
		);

		$data_to_log = $payload;
		$data_to_log['payerAlias'] = 'PAYER_ALIAS_MASKED-'.hash( 'sha256', $payload['payerAlias'] );
		//Wetail_Swish::debug( $payload );
        Wetail_Payments_Swish::debug( $data_to_log );
		$url = $this->base_url . '/api/v2/refunds/'.$instruction_uuid;
        Wetail_Payments_Swish::debug( $url );
		$response = wp_remote_request(
			$url,
			array(
				'method'    => 'PUT',
				'timeout'   => apply_filters( 'wetail_swish_payments_refund_request_timeout', 25 ),
				'headers'   => array(
					'content-type' => 'application/json',
					'x-merchant-id' => $this->payee_alias,
				),
				'body'      => wp_json_encode( $payload ),
				'sslverify' => true,
				'curl_ssl_version' => CURL_SSLVERSION_TLSv1_2,
			)
		);

		$body = wp_remote_retrieve_body( $response );
        Wetail_Payments_Swish::debug( $response );
        Wetail_Payments_Swish::debug( wp_remote_retrieve_response_code( $response ) );

		if ( is_wp_error( $response ) ) {
            Wetail_Payments_Swish::log( 'Error creating refund request: ' . $response->get_error_message(), \WC_Log_Levels::ERROR );

			return $response;
		}

		// phpcs:ignore Generic.Commenting.DocComment.MissingShort
		/** @noinspection PhpComposerExtensionStubsInspection */
		$body = json_decode( $body, true );

		if ( wp_remote_retrieve_response_code( $response ) !== 201 ) {
            Wetail_Payments_Swish::log( 'Error creating refund request: ' . wp_remote_retrieve_response_message( $response ), \WC_Log_Levels::ERROR );
            Wetail_Payments_Swish::debug( $body[0]['errorCode'] ?? 'no error code' );
            Wetail_Payments_Swish::debug( $body[0]['errorMessage'] ?? 'no error message' );
            Wetail_Payments_Swish::debug( $body[0]['additionalInformation'] ?? 'no additionalInformation' );

			return new \WP_Error( 'swish_refund_request_error', $body[0]['errorMessage']??wp_remote_retrieve_response_message( $response ), array( 'status' => wp_remote_retrieve_response_code( $response ) ) );
		}

        Wetail_Payments_Swish::log( 'Refund request created with UUID: ' . $instruction_uuid . ' and callback identifier: ' . $callback_identifier, \WC_Log_Levels::INFO );

		return array(
			'uuid'                => $instruction_uuid,
			'callback_identifier' => $callback_identifier,
		);
	}

	/**
	 * Retrieves the details of a refund request by its unique identifier.
	 *
	 * @param string $refund_request_uuid The unique identifier for the specific refund request to retrieve.
	 *
	 * @return array|\WP_Error An associative array containing the refund request details on success,
	 *                         or a WP_Error instance on failure.
	 */
	public function get_refund_request( $refund_request_uuid ) {
		$attempts = $initial_attempts = 3;
		$backoff  = 1;
		while ( $attempts -- > 0 ) {
			$response = wp_remote_get(
				$this->base_url . '/api/v1/refunds/' . $refund_request_uuid,
				array(
					'sslverify'        => true,
					'curl_ssl_version' => CURL_SSLVERSION_TLSv1_2,
					'headers' => array(
						'x-merchant-id' => $this->payee_alias,
					),
				)
			);
			if ( is_wp_error( $response ) ) {
				Wetail_Payments_Swish::log( 'Error getting refund request #UUID ' . $refund_request_uuid . ': ' . $response->get_error_message(), \WC_Log_Levels::ERROR );
			}
			$status = wp_remote_retrieve_response_code( $response );

			if ( is_wp_error($response) || $status < 200 || $status >= 300 ) {
				sleep( $backoff * ($initial_attempts - $attempts) );
				continue;
			}

			return json_decode( wp_remote_retrieve_body( $response ), true );
		}
		Wetail_Payments_Swish::log( 'Error getting refund request #UUID ' . $refund_request_uuid . ': ' . wp_remote_retrieve_response_message( $response ), \WC_Log_Levels::ERROR );

		return new \WP_Error( 'swish_refund_request_error', wp_remote_retrieve_response_message( $response ), array( 'status' => wp_remote_retrieve_response_code( $response ) ) );
	}
}
