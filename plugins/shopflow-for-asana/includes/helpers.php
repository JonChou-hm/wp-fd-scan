<?php
/**
 * Common functions.
 *
 * @package  shopflow-for-asana
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'xsffa_sanitize_settings' ) ) {
	/**
	 * Sanitizes the plugin settings dynamically.
	 *
	 * @param array $input  Array of plugin settings.
	 *
	 * @return  array
	 */
	function xsffa_sanitize_settings( array $input ): array {
		$sanitized = array();

		foreach ( XSFFA_Settings::SETTINGS_SCHEMA as $key => $type ) {
			if ( isset( $input[ $key ] ) ) {
				switch ( $type ) {
					case 'int':
						$sanitized[ $key ] = absint( $input[ $key ] );
						break;
					case 'bool':
						$sanitized[ $key ] = filter_var( $input[ $key ], FILTER_VALIDATE_BOOLEAN );
						break;
					case 'select':
					case 'string':
						$sanitized[ $key ] = sanitize_text_field( $input[ $key ] );
						break;
					case 'multiselect':
						if ( is_array( $input[ $key ] ) ) {
							$sanitized[ $key ] = array_map( 'sanitize_text_field', $input[ $key ] );
						} else {
							$sanitized[ $key ] = array();
						}
						break;
					default:
						$sanitized[ $key ] = $input[ $key ];
						break;
				}
			} else {
				$sanitized[ $key ] = XSFFA_Settings::DEFAULT_OPTIONS[ $key ];
			}
		}

		return $sanitized;
	}
}

if ( ! function_exists( 'xsffa_extract_order_data' ) ) {
	/**
	 * Extract relevant order data from a WooCommerce order.
	 *
	 * @param WC_Order|WC_Order_Refund $order WooCommerce Order or Refund.
	 *
	 * @return array Returns order data array
	 */
	function xsffa_extract_order_data( $order ) {
		if ( ! function_exists( 'wc_price' ) ) {
			return array();
		}

		$order_id = $order->get_id();

		// Check if the order is a refund.
		if ( xsffa_is_order_refund( $order ) ) {
			$customer_name = '<del>Refund</del>'; // Strikethrough for refunds.
		} else {
			// Normal order, get customer details.
			$customer_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			$customer_name = ! empty( $customer_name ) ? $customer_name : 'Guest';
		}

		$total         = wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) );
		$order_date    = $order->get_date_created()->date( 'Y-m-d H:i:s' );
		$status        = $order->get_status();
		$asana_task_id = XSFFA_Asana_Api::get_synced_task_id( $order );

		return array(
			'order_id'      => $order_id,
			'customer_name' => $customer_name,
			'total'         => $total,
			'order_date'    => $order_date,
			'status'        => $status,
			'asana_task_id' => $asana_task_id,
			'is_refund'     => xsffa_is_order_refund( $order ),
		);
	}
}

if ( ! function_exists( 'xsffa_is_order_refund' ) ) {
    /**
     * Determines if the order is a refund.
     *
     * @param WC_Order|WC_Order_Refund $order WooCommerce Order or Refund.
     *
     * @return bool True if the order is a refund, false otherwise.
     */
    function xsffa_is_order_refund( $order ) {
        return 'Automattic\WooCommerce\Admin\Overrides\OrderRefund' === get_class( $order );
    }
}