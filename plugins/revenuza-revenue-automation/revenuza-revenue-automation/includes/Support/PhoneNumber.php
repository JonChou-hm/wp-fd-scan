<?php
/**
 * Phone number normalization and validation.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Support;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class PhoneNumber
 */
final class PhoneNumber {

	/**
	 * Minimum digits required for a plausible WhatsApp number.
	 */
	private const MIN_DIGITS = 8;

	/**
	 * Maximum digits accepted.
	 */
	private const MAX_DIGITS = 15;

	/**
	 * Extract and validate a phone number from an order.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @return array{valid: bool, phone: string, error: string}
	 */
	public static function from_order( WC_Order $order ): array {
		$phone = trim( (string) $order->get_billing_phone() );

		if ( '' === $phone ) {
			$phone = trim( (string) $order->get_shipping_phone() );
		}

		return self::validate( $phone );
	}

	/**
	 * Normalize and validate a phone number.
	 *
	 * @param string $phone Raw phone number.
	 * @return array{valid: bool, phone: string, error: string}
	 */
	public static function validate( string $phone ): array {
		$phone = trim( $phone );

		if ( '' === $phone ) {
			return array(
				'valid' => false,
				'phone' => '',
				'error' => __( 'Customer phone number is missing.', 'revenuza-revenue-automation' ),
			);
		}

		$digits = self::normalize( $phone );

		if ( '' === $digits ) {
			return array(
				'valid' => false,
				'phone' => '',
				'error' => __( 'Customer phone number is invalid.', 'revenuza-revenue-automation' ),
			);
		}

		if ( strlen( $digits ) < self::MIN_DIGITS || strlen( $digits ) > self::MAX_DIGITS ) {
			return array(
				'valid' => false,
				'phone' => $digits,
				'error' => __( 'Customer phone number is invalid.', 'revenuza-revenue-automation' ),
			);
		}

		return array(
			'valid' => true,
			'phone' => $digits,
			'error' => '',
		);
	}

	/**
	 * Normalize a phone number to digits only.
	 *
	 * @param string $phone Raw phone number.
	 * @return string
	 */
	public static function normalize( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone );

		return is_string( $digits ) ? $digits : '';
	}
}
