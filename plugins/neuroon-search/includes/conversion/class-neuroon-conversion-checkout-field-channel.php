<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Checkout_Field_Channel {

	const FIELD_NAME = 'neuroon-clicks-field';

	private static $rendered = false;

	public static function init() {
		if ( ! apply_filters( 'neuroon_conversion_checkout_field_channel', true ) ) {
			return;
		}

		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render_field' ) );
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'render_field' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_capture_script' ) );
	}

	public static function render_field() {
		if ( self::$rendered ) {
			return;
		}
		self::$rendered = true;

		echo '<input type="hidden" name="' . esc_attr( self::FIELD_NAME ) . '" id="' . esc_attr( self::FIELD_NAME ) . '" value="" />';
	}

	public static function enqueue_capture_script() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		wp_enqueue_script(
			'neuroon-conversion-capture',
			NEUROON_PLUGIN_URL . 'assets/js/conversion-capture.js',
			array(),
			NEUROON_VERSION,
			array(
				'in_footer' => true,
			)
		);
	}

	public static function read_from_post() {
		if ( ! apply_filters( 'neuroon_conversion_checkout_field_channel', true ) ) {
			return array();
		}

		$nonce = isset( $_POST['woocommerce-process-checkout-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce-process_checkout' ) ) {
			return array();
		}

		if ( ! isset( $_POST[ self::FIELD_NAME ] ) ) {
			return array();
		}

		$raw = sanitize_text_field( wp_unslash( $_POST[ self::FIELD_NAME ] ) );
		if ( '' === $raw ) {
			return array();
		}

		$clicks = Neuroon_Conversion_Signal_Resolver::decode_transport( $raw );
		if ( empty( $clicks ) ) {
			Neuroon_Conversion_Logger::log( 'Checkout field payload invalid', array( 'size' => strlen( $raw ) ), 'warning' );
			return array();
		}

		Neuroon_Conversion_Logger::debug( 'Checkout field received', array( 'entries' => count( $clicks ) ) );
		return $clicks;
	}
}
