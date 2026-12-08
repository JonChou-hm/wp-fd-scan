<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Store_Api_Channel {

	const EXTENSION_NAMESPACE = 'neuroon';

	public static function init() {
		if ( ! apply_filters( 'neuroon_conversion_store_api_channel', true ) ) {
			return;
		}

		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_endpoint_data' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'capture_from_request' ), 10, 2 );
	}

	public static function register_endpoint_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( 'Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				'namespace'       => self::EXTENSION_NAMESPACE,
				'data_callback'   => array( __CLASS__, 'extension_data' ),
				'schema_callback' => array( __CLASS__, 'extension_schema' ),
			)
		);
	}

	public static function extension_data() {
		return array(
			'clicks' => '',
		);
	}

	public static function extension_schema() {
		return array(
			'clicks' => array(
				'description' => __( 'Hex-encoded Neuroon click attribution payload.', 'neuroon-search' ),
				'type'        => 'string',
			),
		);
	}

	public static function capture_from_request( $order, $request ) {
		if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$extensions = isset( $request['extensions'] ) ? $request['extensions'] : null;
		if ( ! is_array( $extensions ) || empty( $extensions[ self::EXTENSION_NAMESPACE ]['clicks'] ) ) {
			return;
		}

		$raw    = (string) $extensions[ self::EXTENSION_NAMESPACE ]['clicks'];
		$clicks = Neuroon_Conversion_Signal_Resolver::decode_transport( $raw );
		if ( empty( $clicks ) ) {
			Neuroon_Conversion_Logger::log( 'Store API extension payload invalid', array( 'order_id' => $order->get_id(), 'size' => strlen( $raw ) ), 'warning' );
			return;
		}

		Neuroon_Conversion_Logger::debug( 'Store API extension received', array( 'order_id' => $order->get_id(), 'entries' => count( $clicks ) ) );
		Neuroon_Conversion_Signal_Resolver::capture_for_order( $order->get_id(), array( 'store_api' => $clicks ) );
	}
}
