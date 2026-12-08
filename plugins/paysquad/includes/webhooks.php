<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Paysquad_Webhook {
	public static function init() {
		add_action( 'woocommerce_api_paysquad_webhook', array( __CLASS__, 'paysquad_webhook' ) );
	}

	static function paysquad_webhook() {
		$logger = new WC_Logger();
		if ( ! isset( $_SERVER['HTTP_X_PAYSQUAD_ENVIRONMENT'] ) ) {
			$logger->add( 'paysquad_webhook', 'No environment in webhook request' );
			throw new Exception( 'Invalid webhook request' );
		}

		$environment = self::validate_environment( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_PAYSQUAD_ENVIRONMENT'] ) ) );
		$gateway     = WC_Gateway_Paysquad::get_instance();
		$config      = $gateway->get_configuration( $environment );

		$payload = self::validateWebhookAndGetPayload( $config );

		$event      = isset( $payload['eventName'] ) ? $payload['eventName'] : '';
		$paysquadId = $payload['paySquadId'];

		$logger = new WC_Logger();
		$logger->add( $environment . '_paysquad_webhook', $event . ' webhook for Paysquad ' . $paysquadId );


		if ( 'paysquad.failed' === $event || 'paysquad.cancelled' === $event ) {
			$reason = isset( $payload['reason'] ) ? $payload['reason'] : '';
			if ( 'paysquad.cancelled' === $event ) {
				$reason = 'Cancelled';
			}
			self::handle_paysquad_failed_webhook( $paysquadId, $environment, $config, $reason );
		} elseif ( 'paysquad.succeeded' === $event ) {
			self::handle_paysquad_success_webhook( $paysquadId, $environment, $config );
		} else {
			throw new Exception( 'Unsupported Paysquad webhook event' );
		}
	}

	public static function validate_environment( $environment ) {
		$environment = strtolower( trim( (string) $environment ) );

		if ( ! in_array( $environment, array( 'sandbox', 'production' ), true ) ) {
			throw new Exception( 'Invalid Paysquad environment' );
		}

		return $environment;
	}

	static function validateWebhookAndGetPayload( $config ) {
		$logger = new WC_Logger();
		$logger->add( 'paysquad_webhook', 'Received webhook' );

		if ( ! isset( $_SERVER['HTTP_X_PAYSQUAD_SIGNATURE'] ) ) {
			$logger->add( 'paysquad_webhook', 'No signature in webhook request' );
			throw new Exception( 'Invalid webhook request' );
		}

		$signature     = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_PAYSQUAD_SIGNATURE'] ) );
		$raw_post_data = file_get_contents( 'php://input' );

		$expected_signature = base64_encode( hash_hmac( 'sha256', $raw_post_data, base64_decode( $config->webhook_signing_key ), true ) );

		if ( ! hash_equals( $expected_signature, $signature ) ) {
			$logger->add( 'paysquad_webhook', 'Invalid signature in webhook request' );
			throw new Exception( 'Invalid signature in webhook request');
		}

		$payload = json_decode( $raw_post_data, true );

		if ( ! is_array( $payload ) || empty( $payload['paySquadId'] ) ) {
			$logger->add( 'paysquad_webhook', 'No paysquad id in webhook request' );
			throw new Exception( 'Invalid webhook request' );
		}

		return $payload;
	}

	public static function validate_response_for_order( $response_data, $paysquad_id, $environment, $require_complete = false, $expected_merchant_id = null ) {
		$environment = self::validate_environment( $environment );

		if ( ! is_array( $response_data ) || empty( $response_data['paySquadId'] ) || ! isset( $response_data['meta'] ) ) {
			throw new Exception( 'Invalid Paysquad response' );
		}

		$paysquad_id          = strtolower( trim( (string) $paysquad_id ) );
		$response_paysquad_id = strtolower( trim( (string) $response_data['paySquadId'] ) );
		if ( '' === $paysquad_id || ! hash_equals( $paysquad_id, $response_paysquad_id ) ) {
			throw new Exception( 'Paysquad response id does not match the requested Paysquad' );
		}

		if ( isset( $response_data['merchantId'] ) ) {
			$expected_merchant_id = strtolower( trim( (string) $expected_merchant_id ) );
			$response_merchant_id = strtolower( trim( (string) $response_data['merchantId'] ) );
			if ( '' === $expected_merchant_id || ! hash_equals( $expected_merchant_id, $response_merchant_id ) ) {
				throw new Exception( 'Paysquad response merchant does not match the configured merchant' );
			}
		}

		$order_id = absint( $response_data['meta'] );
		if ( 0 === $order_id || (string) $order_id !== (string) $response_data['meta'] ) {
			throw new Exception( 'Paysquad response has an invalid order reference' );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			throw new Exception( 'Paysquad order was not found' );
		}

		if ( 'paysquad' !== $order->get_payment_method() ) {
			throw new Exception( 'Order was not created with Paysquad' );
		}

		$stored_paysquad_id = strtolower( trim( (string) $order->get_meta( 'paysquad_id' ) ) );
		if ( '' === $stored_paysquad_id || ! hash_equals( $stored_paysquad_id, $paysquad_id ) ) {
			throw new Exception( 'Paysquad response does not match the order Paysquad id' );
		}

		$stored_environment = self::validate_environment( $order->get_meta( 'paysquad_environment' ) );
		if ( $stored_environment !== $environment ) {
			throw new Exception( 'Paysquad response environment does not match the order' );
		}

		if ( $require_complete ) {
			if ( ! $order->has_status( 'on-hold' ) && ! $order->is_paid() ) {
				throw new Exception( 'Paysquad order is not awaiting payment' );
			}

			if ( ! isset( $response_data['status'] ) || 'Complete' !== $response_data['status'] ) {
				throw new Exception( 'Paysquad is not complete' );
			}

			if (
				! isset( $response_data['total'] )
				|| ( ! is_int( $response_data['total'] ) && ! ( is_string( $response_data['total'] ) && ctype_digit( $response_data['total'] ) ) )
			) {
				throw new Exception( 'Paysquad response has an invalid total' );
			}

			$order_total = PaysquadHelper::get_paysquad_amount( $order->get_total(), $order->get_currency() );
			if ( (int) $response_data['total'] < $order_total ) {
				throw new Exception( 'Paysquad total is less than the order total' );
			}
		}

		return $order;
	}

	public static function complete_order_from_response( $response_data, $paysquad_id, $environment, $expected_merchant_id = null ) {
		$order = self::validate_response_for_order( $response_data, $paysquad_id, $environment, true, $expected_merchant_id );

		if ( $order->is_paid() ) {
			return false;
		}

		if ( ! $order->payment_complete( (string) $paysquad_id ) ) {
			throw new Exception( 'WooCommerce could not complete the Paysquad order' );
		}
		$order->add_order_note( 'Payment completed. Paysquad goal has been met by contributors.' );

		return true;
	}

	private static function handle_paysquad_failed_webhook( $paysquadId, $environment, $config, $reason ) {
		$response_data = PaysquadHelper::getPaysquad( $paysquadId, $config );
		$order         = self::validate_response_for_order( $response_data, $paysquadId, $environment, false, $config->merchant_id );

		if ( ! isset( $response_data['status'] ) || 'Failed' !== $response_data['status'] ) {
			throw new Exception( 'Paysquad is not failed' );
		}

		if ( $order->has_status( 'on-hold' ) ) {

			$failureReason = 'Unknown error with Paysquad';
			$failureStatus = 'failed';
			switch ( $reason ) {
				case 'Expired':
					$failureReason = 'Paysquad failed to reach the order total.';
					break;
				case 'Abandoned':
					$failureReason = 'The Paysquad anchor payment was not made';
					break;
				case 'Cancelled':
					$failureReason = 'The Paysquad was cancelled';
					$failureStatus = 'cancelled';
					break;
			}

			$order->update_status( $failureStatus, $failureReason );
			wc_increase_stock_levels( $order->get_id() );
		}
	}

	private static function handle_paysquad_success_webhook( $paysquadId, $environment, $config ) {

		$logger        = new WC_Logger();
		$response_data = PaysquadHelper::getPaysquad( $paysquadId, $config );
		$completed     = self::complete_order_from_response( $response_data, $paysquadId, $environment, $config->merchant_id );
		$order_id      = absint( $response_data['meta'] );

		if ( $completed ) {
			$logger->add( 'paysquad_succeeded_webhook', 'Order ' . $order_id . ' payment completed successfully.' );
		} else {
			$logger->add( 'paysquad_succeeded_webhook', 'Order ' . $order_id . ' was already paid.' );
		}

	}
}
