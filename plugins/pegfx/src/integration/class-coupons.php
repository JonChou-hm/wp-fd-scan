<?php
/**
 * Coupon amount conversion.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Exchange;

/**
 * Converts fixed coupon amounts and spend limits; percentage coupons need no conversion.
 */
final class Coupons {

	private const FIXED_TYPES = array( 'fixed_cart', 'fixed_product' );

	/**
	 * Create the hooks.
	 *
	 * @param Context  $context  Request context.
	 * @param Exchange $exchange Conversions.
	 */
	public function __construct(
		private readonly Context $context,
		private readonly Exchange $exchange
	) {
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_coupon_get_amount', array( $this, 'convert_amount' ), 999, 2 );
		add_filter( 'woocommerce_coupon_get_minimum_amount', array( $this, 'convert_limit' ), 999 );
		add_filter( 'woocommerce_coupon_get_maximum_amount', array( $this, 'convert_limit' ), 999 );
	}

	/**
	 * Convert the amount of a fixed coupon.
	 *
	 * @param mixed      $amount Stored amount in base currency.
	 * @param \WC_Coupon $coupon Coupon.
	 * @return mixed
	 */
	public function convert_amount( $amount, $coupon ) {
		if ( ! $coupon instanceof \WC_Coupon || ! in_array( $coupon->get_discount_type(), self::FIXED_TYPES, true ) ) {
			return $amount;
		}
		return $this->convert( $amount );
	}

	/**
	 * Convert a minimum or maximum spend.
	 *
	 * @param mixed $amount Stored amount in base currency ('' when unset).
	 * @return mixed
	 */
	public function convert_limit( $amount ) {
		return $this->convert( $amount );
	}

	/**
	 * Convert a positive amount into the active currency.
	 *
	 * @param mixed $amount Amount in base currency.
	 * @return mixed
	 */
	private function convert( $amount ) {
		if ( ! is_numeric( $amount ) || (float) $amount <= 0 || ! $this->context->is_frontend() || $this->context->is_base() ) {
			return $amount;
		}
		$converted = $this->exchange->amount( (float) $amount, $this->context->active() );
		return null === $converted ? $amount : wc_format_decimal( $converted );
	}
}
