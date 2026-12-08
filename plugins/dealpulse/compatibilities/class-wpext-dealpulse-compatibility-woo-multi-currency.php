<?php
/**
 * CURCY - Multi Currency for WooCommerce (VillaTheme) compatibility.
 *
 * Plugin: CURCY - Multi Currency for WooCommerce (free and premium)
 * URL:    https://wordpress.org/plugins/woo-multi-currency/
 *
 * CURCY converts product prices through the WooCommerce getters. DealPulse
 * computes deal prices from raw base prices on the same getters at a later
 * priority, so the result (and standalone amounts) is converted here with
 * CURCY's public wmc_get_price() helper. DealPulse applies the
 * cart price through the getters (no one-time set_price()), so there is no
 * cart-specific double conversion.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CURCY compatibility.
 */
class WPEXT_Dealpulse_Compatibility_Woo_Multi_Currency extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'WOOMULTI_CURRENCY_VERSION' ) || defined( 'WOOMULTI_CURRENCY_F_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters();
	}

	/**
	 * Convert base -> current CURCY currency (or $to).
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Unused (CURCY converts from the default currency).
	 * @param string|null      $to     Target currency (null = current).
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		if ( ! function_exists( 'wmc_get_price' ) ) {
			return $amount;
		}

		return wmc_get_price( $amount, empty( $to ) ? false : $to );
	}
}
