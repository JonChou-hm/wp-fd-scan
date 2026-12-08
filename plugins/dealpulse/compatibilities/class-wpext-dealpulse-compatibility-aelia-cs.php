<?php
/**
 * Aelia Currency Switcher for WooCommerce compatibility.
 *
 * Plugin: Aelia Currency Switcher for WooCommerce
 * URL:    https://aelia.co/shop/currency-switcher-woocommerce/
 *
 * Aelia converts product prices through the `woocommerce_product_get_*`
 * getters at priority 5. DealPulse computes deal prices from raw base
 * prices at priority 9999, so its result is converted here, once, with
 * Aelia's public `wc_aelia_cs_convert` filter.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aelia Currency Switcher compatibility.
 */
class WPEXT_Dealpulse_Compatibility_Aelia_CS extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'Aelia\WC\CurrencySwitcher\WC_Aelia_CurrencySwitcher' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters();
	}

	/**
	 * Convert with Aelia (base -> active by default).
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Source currency.
	 * @param string|null      $to     Target currency.
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		$from = empty( $from ) ? $this->get_base_currency() : $from;
		$to   = empty( $to ) ? $this->get_active_currency() : $to;

		if ( $from === $to ) {
			return $amount;
		}

		return apply_filters( 'wc_aelia_cs_convert', $amount, $from, $to ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook provided by Aelia Currency Switcher.
	}
}
