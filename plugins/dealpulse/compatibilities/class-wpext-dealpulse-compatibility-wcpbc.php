<?php
/**
 * Price Based on Country for WooCommerce (WCPBC) compatibility.
 *
 * Plugin: Price Based on Country for WooCommerce
 * URL:    https://wordpress.org/plugins/woocommerce-product-price-based-on-countries/
 *
 * WCPBC converts product prices through the WooCommerce getters for the
 * visitor's pricing zone. DealPulse computes deal prices from raw base
 * prices, so its result and standalone amounts are converted with the
 * current zone's exchange rate (`wcpbc_the_zone()->get_exchange_rate_price()`),
 * the public API WCPBC documents for third-party amounts.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Price Based on Country compatibility.
 */
class WPEXT_Dealpulse_Compatibility_WCPBC extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'WC_Product_Price_Based_Country' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters();
	}

	/**
	 * Convert base -> current pricing zone currency.
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Unused (zone rates are relative to the base currency).
	 * @param string|null      $to     Unused (current zone).
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		if ( ! function_exists( 'wcpbc_the_zone' ) ) {
			return $amount;
		}

		$zone = wcpbc_the_zone();
		if ( ! is_object( $zone ) || ! method_exists( $zone, 'get_exchange_rate_price' ) ) {
			return $amount;
		}

		return $zone->get_exchange_rate_price( $amount, false, 'wpext-dealpulse' );
	}
}
