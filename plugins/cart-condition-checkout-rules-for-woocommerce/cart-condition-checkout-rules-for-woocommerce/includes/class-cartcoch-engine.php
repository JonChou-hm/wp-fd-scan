<?php
defined( 'ABSPATH' ) || exit;

/**
 * Applies rules. The hooks used here also run for the Store API, which powers the Cart and Checkout blocks.
 */
class CARTCOCH_Engine {

	public static function init() {
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'filter_shipping_rates' ), 100, 2 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_gateways' ), 100 );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'add_fees' ), 20 );
	}

	public static function filter_shipping_rates( $rates, $package ) {
		foreach ( CARTCOCH_Rules::enabled_by_action( 'hide_shipping' ) as $rule ) {
			if ( ! CARTCOCH_Conditions::rule_matches( $rule, $package ) ) {
				continue;
			}
			foreach ( $rates as $rate_id => $rate ) {
				if ( self::target_hits( $rule['targets'], $rate_id, $rate->get_method_id() ) ) {
					unset( $rates[ $rate_id ] );
				}
			}
		}
		return $rates;
	}

	public static function filter_gateways( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() && ! defined( 'REST_REQUEST' ) ) {
			return $gateways;
		}
		if ( ! WC()->cart || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) ) {
			return $gateways; // Pay-for-order page: cart rules do not apply to an existing order.
		}
		foreach ( CARTCOCH_Rules::enabled_by_action( 'hide_payment' ) as $rule ) {
			if ( ! CARTCOCH_Conditions::rule_matches( $rule ) ) {
				continue;
			}
			foreach ( array_keys( $gateways ) as $gateway_id ) {
				if ( self::target_hits( $rule['targets'], $gateway_id, $gateway_id ) ) {
					unset( $gateways[ $gateway_id ] );
				}
			}
		}
		return $gateways;
	}

	public static function add_fees( $cart ) {
		foreach ( CARTCOCH_Rules::enabled_by_action( 'add_fee' ) as $rule ) {
			if ( ! CARTCOCH_Conditions::rule_matches( $rule ) ) {
				continue;
			}
			$fee    = $rule['fee'];
			$amount = (float) $fee['amount'];
			if ( 'percent' === $fee['type'] ) {
				$amount = (float) $cart->get_subtotal() * $amount / 100;
			}
			$amount = round( $amount, wc_get_price_decimals() );
			if ( 0.0 === $amount ) {
				continue;
			}
			$cart->fees_api()->add_fee(
				array(
					'id'      => 'cartcoch-' . $rule['id'],
					'name'    => $fee['label'],
					'amount'  => $amount,
					'taxable' => ! empty( $fee['taxable'] ),
				)
			);
		}
	}

	/**
	 * Targets match the full id or the method type. An empty list hides nothing.
	 */
	private static function target_hits( $targets, $full_id, $type_id ) {
		if ( empty( $targets ) ) {
			return false;
		}
		return in_array( $full_id, $targets, true ) || in_array( $type_id, $targets, true );
	}
}
