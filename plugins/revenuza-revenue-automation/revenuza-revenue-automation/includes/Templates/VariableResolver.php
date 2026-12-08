<?php
/**
 * Safe WhatsApp template variable resolver.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Templates;

use Revenuza\RevenueAutomation\Cart\RecoveryEndpoint;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class VariableResolver
 */
final class VariableResolver {

	/**
	 * Supported variable tokens.
	 *
	 * @return array<int, string>
	 */
	public static function supported_variables(): array {
		return array(
			'customer_name',
			'order_number',
			'order_total',
			'order_status',
			'payment_method',
			'store_name',
			'order_date',
			'payment_url',
			'order_url',
			'billing_address',
			'shipping_address',
			'order_items',
			'customer_email',
			'customer_phone',
			'cart_total',
			'cart_url',
			'cart_item_count',
			'coupon_code',
			'coupon_amount',
			'coupon_expiry',
			'order_status_label',
			'tracking_url',
			'tracking_number',
			'carrier_name',
			'refund_amount',
			'refund_reason',
			'shipping_method',
		);
	}

	/**
	 * Resolve all supported variables for an order.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array<string, string>
	 */
	public static function resolve_for_order( WC_Order $order ): array {
		$values = array();

		foreach ( self::supported_variables() as $variable ) {
			$values[ $variable ] = self::resolve_variable( $variable, $order );
		}

		return $values;
	}

	/**
	 * Map a positional index (1, 2, 3...) to a standard variable name.
	 *
	 * @param int    $index Positional index (1-based).
	 * @param string $context Context ('order' or 'cart').
	 * @return string
	 */
	public static function positional_to_variable( int $index, string $context = 'order' ): string {
		if ( 'cart' === $context ) {
			$map = array(
				1 => 'customer_name',
				2 => 'cart_total',
				3 => 'cart_url',
				4 => 'store_name',
				5 => 'cart_item_count',
				6 => 'coupon_code',
				7 => 'coupon_amount',
				8 => 'coupon_expiry',
			);

			return $map[ $index ] ?? 'customer_name';
		}

		$map = array(
			1 => 'customer_name',
			2 => 'order_number',
			3 => 'order_total',
			4 => 'store_name',
			5 => 'order_date',
			6 => 'payment_method',
			7 => 'order_url',
			8 => 'billing_address',
			9 => 'shipping_address',
		);

		return $map[ $index ] ?? 'customer_name';
	}

	/**
	 * Resolve selected variables for an order with optional per-template mapping dictionary.
	 *
	 * @param WC_Order              $order          WooCommerce order.
	 * @param array<int, string>    $variables      Variable names or positional indices.
	 * @param array<string, string> $custom_mapping Custom variable mapping map (e.g. ['1' => 'customer_name', '3' => 'order_date']).
	 * @return array<string, string>
	 */
	public static function resolve_selected( WC_Order $order, array $variables, array $custom_mapping = array() ): array {
		$values = array();

		foreach ( $variables as $variable ) {
			$raw_key = (string) $variable;

			// Check custom mapping override first.
			if ( ! empty( $custom_mapping[ $raw_key ] ) ) {
				$target_token            = sanitize_key( (string) $custom_mapping[ $raw_key ] );
				$val                     = self::resolve_variable( $target_token, $order );
				$values[ $raw_key ]      = $val;
				$values[ $target_token ] = $val;
				continue;
			}

			if ( is_numeric( $raw_key ) ) {
				$val                    = self::resolve_variable( $raw_key, $order );
				$values[ $raw_key ]     = $val;
				$mapped_name            = self::positional_to_variable( (int) $raw_key, 'order' );
				$values[ $mapped_name ] = $val;
				continue;
			}

			$clean_key = sanitize_key( $raw_key );
			if ( ! in_array( $clean_key, self::supported_variables(), true ) ) {
				continue;
			}

			$values[ $clean_key ] = self::resolve_variable( $clean_key, $order );
		}

		return $values;
	}

	/**
	 * Resolve selected variables for an abandoned cart record.
	 *
	 * @param array<string, mixed> $cart      Cart database row.
	 * @param array<int, string>   $variables Variable names.
	 * @return array<string, string>
	 */
	public static function resolve_for_cart( array $cart, array $variables ): array {
		$values = array();

		foreach ( $variables as $variable ) {
			$raw_key   = (string) $variable;
			$clean_key = sanitize_key( $raw_key );

			if ( is_numeric( $raw_key ) ) {
				$clean_key = self::positional_to_variable( (int) $raw_key, 'cart' );
			}

			switch ( $clean_key ) {
				case 'customer_name':
					$name = '';
					if ( ! empty( $cart['customer_id'] ) && function_exists( 'wc_get_customer' ) ) {
						$customer = wc_get_customer( (int) $cart['customer_id'] );
						if ( $customer ) {
							$name = trim( $customer->get_first_name() . ' ' . $customer->get_last_name() );
						}
					}
					$val = ! empty( $name ) ? $name : __( 'Customer', 'revenuza-revenue-automation' );
					break;

				case 'cart_total':
					$currency = ! empty( $cart['currency'] ) ? (string) $cart['currency'] : get_woocommerce_currency();
					$val      = wp_strip_all_tags( wc_price( floatval( $cart['cart_total'] ?? 0 ), array( 'currency' => $currency ) ) );
					break;

				case 'cart_url':
					$raw_url = RecoveryEndpoint::get_recovery_url( (string) ( $cart['recovery_token'] ?? '' ) );
					$val     = ! empty( $cart['coupon_code'] ) ? add_query_arg( array( 'wacode' => (string) $cart['coupon_code'] ), $raw_url ) : $raw_url;
					break;

				case 'store_name':
					$val = (string) get_option( 'revenuza_store_name', get_bloginfo( 'name' ) );
					break;

				case 'cart_item_count':
					$items = is_array( $cart['cart_data'] ?? null ) ? $cart['cart_data'] : array();
					$count = 0;
					foreach ( $items as $item ) {
						$count += absint( $item['quantity'] ?? 1 );
					}
					$val = (string) $count;
					break;

				case 'coupon_code':
					$val = (string) ( $cart['coupon_code'] ?? '' );
					break;

				case 'coupon_amount':
					$val = (string) ( $cart['coupon_amount'] ?? '' );
					break;

				case 'coupon_expiry':
					$val = (string) ( $cart['coupon_expiry'] ?? '' );
					break;

				default:
					$val = '';
					break;
			}

			$values[ $raw_key ]   = $val;
			$values[ $clean_key ] = $val;
		}

		return $values;
	}

	/**
	 * Resolve selected variables for a customer broadcast recipient.
	 *
	 * @param array<string, mixed> $customer_data Customer data (first_name, last_name, email, phone, etc.).
	 * @param array<int, string>   $variables     Variable names or positional indices.
	 * @return array<string, string>
	 */
	public static function resolve_for_customer( array $customer_data, array $variables ): array {
		$values = array();

		foreach ( $variables as $variable ) {
			$raw_key   = (string) $variable;
			$clean_key = sanitize_key( $raw_key );

			if ( is_numeric( $raw_key ) ) {
				$clean_key = self::positional_to_variable( (int) $raw_key, 'order' );
			}

			switch ( $clean_key ) {
				case 'customer_name':
					$first = trim( (string) ( $customer_data['first_name'] ?? '' ) );
					$last  = trim( (string) ( $customer_data['last_name'] ?? '' ) );
					$name  = trim( $first . ' ' . $last );
					$val   = ! empty( $name ) ? $name : __( 'Customer', 'revenuza-revenue-automation' );
					break;

				case 'customer_email':
					$val = (string) ( $customer_data['email'] ?? '' );
					break;

				case 'customer_phone':
					$val = (string) ( $customer_data['phone'] ?? '' );
					break;

				case 'store_name':
					$val = (string) get_option( 'revenuza_store_name', get_bloginfo( 'name' ) );
					break;

				case 'coupon_code':
					$val = (string) ( $customer_data['coupon_code'] ?? '' );
					break;

				case 'coupon_amount':
					$val = (string) ( $customer_data['coupon_amount'] ?? '' );
					break;

				case 'coupon_expiry':
					$val = (string) ( $customer_data['coupon_expiry'] ?? '' );
					break;

				default:
					$val = (string) ( $customer_data[ $clean_key ] ?? '' );
					break;
			}

			$values[ $raw_key ]   = $val;
			$values[ $clean_key ] = $val;
		}

		return $values;
	}

	/**
	 * Resolve one variable value for an order.
	 *
	 * @param string   $variable Variable name or positional index string.
	 * @param WC_Order $order    WooCommerce order.
	 * @return string
	 */
	public static function resolve_variable( string $variable, WC_Order $order ): string {
		$target_var = $variable;

		if ( is_numeric( $variable ) ) {
			$target_var = self::positional_to_variable( (int) $variable, 'order' );
		}

		switch ( $target_var ) {
			case 'customer_name':
				$name = trim( (string) $order->get_formatted_billing_full_name() );
				return ! empty( $name ) ? $name : __( 'Customer', 'revenuza-revenue-automation' );


			case 'order_number':
				return (string) $order->get_order_number();

			case 'order_total':
				return wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) );

			case 'order_status':
				return wc_get_order_status_name( $order->get_status() );

			case 'payment_method':
				$title = $order->get_payment_method_title();
				return ! empty( $title ) ? $title : __( 'N/A', 'revenuza-revenue-automation' );

			case 'store_name':
				return (string) get_option( 'revenuza_store_name', get_bloginfo( 'name' ) );

			case 'order_date':
				$created = $order->get_date_created();
				return $created ? wc_format_datetime( $created ) : '';

			case 'payment_url':
				return (string) $order->get_checkout_payment_url();

			case 'order_url':
				return method_exists( $order, 'get_checkout_order_received_url' )
					? (string) $order->get_checkout_order_received_url()
					: (string) $order->get_view_order_url();

			case 'customer_email':
				return method_exists( $order, 'get_billing_email' ) ? (string) $order->get_billing_email() : '';

			case 'customer_phone':
				return method_exists( $order, 'get_billing_phone' ) ? (string) $order->get_billing_phone() : '';

			case 'order_items':
				$item_texts = array();
				if ( method_exists( $order, 'get_items' ) ) {
					$raw_items = $order->get_items();
					if ( is_iterable( $raw_items ) ) {
						foreach ( $raw_items as $item ) {
							if ( is_object( $item ) && method_exists( $item, 'get_name' ) && method_exists( $item, 'get_quantity' ) ) {
								$item_texts[] = $item->get_name() . ' (x' . $item->get_quantity() . ')';
							}
						}
					}
				}
				return ! empty( $item_texts ) ? implode( ', ', $item_texts ) : __( 'Order items', 'revenuza-revenue-automation' );

			case 'billing_address':
				return self::format_address( $order->get_address( 'billing' ) );

			case 'shipping_address':
				return self::format_address( $order->get_address( 'shipping' ) );

			case 'cart_total':
				return wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) );

			case 'cart_url':
				return method_exists( $order, 'get_checkout_order_received_url' )
					? (string) $order->get_checkout_order_received_url()
					: (string) $order->get_view_order_url();

			case 'cart_item_count':
				return (string) $order->get_item_count();

			case 'order_status_label':
				return wc_get_order_status_name( $order->get_status() );

			case 'shipping_method':
				$method = method_exists( $order, 'get_shipping_method' ) ? (string) $order->get_shipping_method() : '';
				return ! empty( $method ) ? $method : __( 'Standard Shipping', 'revenuza-revenue-automation' );

			case 'refund_amount':
				$amt = $order->get_meta( '_revenuza_refund_amount' );
				if ( ! empty( $amt ) ) {
					return wp_strip_all_tags( wc_price( floatval( $amt ), array( 'currency' => $order->get_currency() ) ) );
				}
				return wp_strip_all_tags( wc_price( 0, array( 'currency' => $order->get_currency() ) ) );

			case 'refund_reason':
				$reason = (string) $order->get_meta( '_revenuza_refund_reason' );
				return ! empty( $reason ) ? $reason : __( 'N/A', 'revenuza-revenue-automation' );

			case 'tracking_url':
			case 'tracking_number':
			case 'carrier_name':
				$info = apply_filters( 'revenuza_order_tracking_info', null, $order );
				if ( ! is_array( $info ) ) {
					$info = self::extract_tracking_metadata( $order );
				}
				return (string) ( $info[ $target_var ] ?? '' );

			default:
				return '';
		}
	}

	/**
	 * Build WhatsApp template body parameters from resolved values.
	 *
	 * @param array<int, string>    $variable_order  Ordered variable names.
	 * @param array<string, string> $resolved_values Resolved values keyed by variable name.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_body_parameters( array $variable_order, array $resolved_values ): array {
		$parameters = array();

		foreach ( $variable_order as $variable ) {
			$val          = (string) ( $resolved_values[ $variable ] ?? '' );
			$parameters[] = array(
				'type' => 'text',
				'text' => $val,
			);
		}

		return $parameters;
	}

	/**
	 * Build and validate parameters for a specific component.
	 *
	 * @param string                $component_type Component name ('HEADER', 'BODY', etc.).
	 * @param array<int, string>    $variable_order Variable names or positional indices.
	 * @param array<string, string> $resolved_values Resolved values keyed by variable name or index.
	 * @param string                $template_name  Template name for error reporting.
	 * @return array<string, mixed> Array with 'valid' (bool), 'error' (string), and 'parameters' (array).
	 */
	public static function build_component_parameters_with_validation(
		string $component_type,
		array $variable_order,
		array $resolved_values,
		string $template_name
	): array {
		$parameters     = array();
		$component_type = strtoupper( $component_type );

		foreach ( $variable_order as $variable ) {
			$text_val = isset( $resolved_values[ $variable ] ) ? trim( (string) $resolved_values[ $variable ] ) : '';

			if ( '' === $text_val ) {
				return array(
					'valid'      => false,
					'error'      => sprintf(
						'Unable to resolve required %s parameter {{%s}} for template %s.',
						$component_type,
						(string) $variable,
						$template_name
					),
					'parameters' => array(),
				);
			}

			$parameters[] = array(
				'type' => 'text',
				'text' => $text_val,
			);
		}

		return array(
			'valid'      => true,
			'error'      => '',
			'parameters' => $parameters,
		);
	}

	/**
	 * Format an address array as plain text.
	 *
	 * @param array<string, string> $address Address parts.
	 * @return string
	 */
	private static function format_address( array $address ): string {
		$parts = array_filter(
			array(
				$address['first_name'] ?? '',
				$address['last_name'] ?? '',
				$address['company'] ?? '',
				$address['address_1'] ?? '',
				$address['address_2'] ?? '',
				$address['city'] ?? '',
				$address['state'] ?? '',
				$address['postcode'] ?? '',
				$address['country'] ?? '',
			)
		);

		return implode( ', ', array_map( 'trim', $parts ) );
	}

	/**
	 * Extract tracking metadata from known shipment tracking plugin structures.
	 *
	 * @param WC_Order $order WooCommerce Order instance.
	 * @return array<string, string>
	 */
	public static function extract_tracking_metadata( WC_Order $order ): array {
		$info = apply_filters( 'revenuza_order_tracking_info', null, $order );

		if ( is_array( $info ) ) {
			return array(
				'tracking_url'     => (string) ( $info['tracking_url'] ?? '' ),
				'tracking_number' => (string) ( $info['tracking_number'] ?? '' ),
				'carrier_name'    => (string) ( $info['carrier_name'] ?? '' ),
			);
		}

		if ( method_exists( $order, 'get_meta' ) ) {
			$items = $order->get_meta( '_wc_shipment_tracking_items' );

			if ( is_array( $items ) && ! empty( $items[0] ) && is_array( $items[0] ) ) {
				$first = $items[0];
				return array(
					'tracking_number' => isset( $first['tracking_number'] ) ? (string) $first['tracking_number'] : '',
					'carrier_name'    => isset( $first['formatted_tracking_provider'] ) ? (string) $first['formatted_tracking_provider'] : ( isset( $first['tracking_provider'] ) ? (string) $first['tracking_provider'] : '' ),
					'tracking_url'     => isset( $first['custom_tracking_link'] ) ? (string) $first['custom_tracking_link'] : ( isset( $first['tracking_link'] ) ? (string) $first['tracking_link'] : '' ),
				);
			}

			$url      = (string) $order->get_meta( '_tracking_url' );
			$number   = (string) $order->get_meta( '_tracking_number' );
			$provider = (string) $order->get_meta( '_tracking_provider' );

			return array(
				'tracking_url'     => $url,
				'tracking_number' => $number,
				'carrier_name'    => $provider,
			);
		}

		return array(
			'tracking_url'     => '',
			'tracking_number' => '',
			'carrier_name'    => '',
		);
	}
}
