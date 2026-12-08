<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Api_Client {

	public static function send( $order, $conversions ) {
		$api_key = neuroon_get_api_key();
		$shop_id = get_option( 'neuroon_shop_id' );

		if ( ! $api_key || ! $shop_id ) {
			Neuroon_Conversion_Logger::log( 'Missing credentials', array( 'has_key' => ! empty( $api_key ), 'has_shop' => ! empty( $shop_id ) ), 'error' );
			return null;
		}

		$api_url = neuroon_get_api_url() . '/plugin/shops/' . rawurlencode( $shop_id ) . '/track/conversion';
		Neuroon_Conversion_Logger::debug( 'API request', array( 'url' => $api_url, 'conversions_count' => count( $conversions ) ) );

		$attributed_value = 0.0;
		foreach ( $conversions as $conv ) {
			$attributed_value += isset( $conv['lineTotal'] ) ? (float) $conv['lineTotal'] : 0.0;
		}

		$response = Neuroon_Rate_Limit_Handler::request(
			$api_url,
			array(
				'method'  => 'POST',
				'headers' => array(
					'Content-Type'   => 'application/json',
					'X-Shop-API-Key' => $api_key,
					'Origin'         => get_site_url(),
				),
				'body'    => wp_json_encode(
					array(
						'conversions'     => $conversions,
						'orderId'         => (string) $order->get_id(),
						'orderValue'      => (float) $order->get_total(),
						'attributedValue' => $attributed_value,
						'currency'        => $order->get_currency(),
					)
				),
				'timeout' => Neuroon_Constants::API_TIMEOUT_SHORT,
			),
			'conversion-tracking'
		);

		if ( is_wp_error( $response ) ) {
			Neuroon_Conversion_Logger::log( 'API error', array( 'order_id' => $order->get_id(), 'error' => $response->get_error_message() ), 'error' );
			return null;
		}

		return self::interpret_response( $order, $conversions, $response );
	}

	private static function interpret_response( $order, $conversions, $response ) {
		$status_code = wp_remote_retrieve_response_code( $response );

		if ( $status_code >= 200 && $status_code < 300 ) {
			return self::parse_contract_response( $order, $conversions, $response );
		}

		Neuroon_Conversion_Logger::log(
			'API HTTP error',
			array(
				'order_id' => $order->get_id(),
				'status'   => $status_code,
				'body'     => substr( wp_remote_retrieve_body( $response ), 0, 500 ),
			),
			'error'
		);
		return null;
	}

	private static function parse_contract_response( $order, $conversions, $response ) {
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['attributed'] ) || ! is_array( $body['attributed'] ) ) {
			Neuroon_Conversion_Logger::log(
				'API response unreadable',
				array(
					'order_id' => $order->get_id(),
					'body'     => substr( wp_remote_retrieve_body( $response ), 0, 500 ),
				),
				'warning'
			);
			return null;
		}

		$sent       = self::sent_product_ids( $conversions );
		$attributed = self::scalar_product_ids( $body['attributed'] );
		$rejected   = self::read_rejected_entries( $body );
		$mentioned  = array_merge( $attributed, array_column( $rejected, 'productId' ) );
		$rejected   = array_merge( $rejected, self::unreported_entries( $sent, $mentioned ) );

		if ( ! empty( $attributed ) && ! empty( $rejected ) ) {
			self::log_partial_attribution( $order, $sent, $attributed, $rejected );
		}

		return array(
			'attributed' => $attributed,
			'rejected'   => $rejected,
		);
	}

	private static function sent_product_ids( $conversions ) {
		$sent = array();
		foreach ( $conversions as $conv ) {
			if ( isset( $conv['productId'] ) ) {
				$sent[] = (string) $conv['productId'];
			}
		}
		return array_values( array_unique( $sent ) );
	}

	private static function scalar_product_ids( $values ) {
		$ids = array();
		foreach ( $values as $value ) {
			if ( is_scalar( $value ) ) {
				$ids[] = (string) $value;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	private static function read_rejected_entries( $body ) {
		$rejected = array();
		if ( isset( $body['rejected'] ) && is_array( $body['rejected'] ) ) {
			foreach ( $body['rejected'] as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['productId'] ) || ! is_scalar( $entry['productId'] ) ) {
					continue;
				}
				$product_id = (string) $entry['productId'];
				$reason     = isset( $entry['reason'] ) && is_string( $entry['reason'] ) && '' !== $entry['reason'] ? $entry['reason'] : 'unreported';
				$rejected[] = array(
					'productId' => $product_id,
					'reason'    => $reason,
				);
			}
		}
		return $rejected;
	}

	private static function unreported_entries( $sent, $mentioned ) {
		$unreported = array();
		foreach ( $sent as $product_id ) {
			if ( ! in_array( $product_id, $mentioned, true ) ) {
				$unreported[] = array(
					'productId' => $product_id,
					'reason'    => 'unreported',
				);
			}
		}
		return $unreported;
	}

	private static function log_partial_attribution( $order, $sent, $attributed, $rejected ) {
		Neuroon_Conversion_Logger::log(
			'Partially attributed',
			array(
				'order_id'             => $order->get_id(),
				'sent'                 => count( $sent ),
				'attributed'           => count( $attributed ),
				'rejected_product_ids' => array_column( $rejected, 'productId' ),
			),
			'warning'
		);
	}
}
