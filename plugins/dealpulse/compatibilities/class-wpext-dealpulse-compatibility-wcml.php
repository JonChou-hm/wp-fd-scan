<?php
/**
 * WPML WooCommerce Multilingual & Multicurrency (WCML) compatibility.
 *
 * Plugin: WooCommerce Multilingual & Multicurrency
 * URL:    https://wordpress.org/plugins/woocommerce-multilingual/
 *
 * Unlike getter based switchers, WCML converts product prices when the
 * price meta is read (`get_post_metadata`), so even raw ('edit') product
 * prices are already in the visitor currency. Therefore:
 * - the DealPulse deal price is NOT converted again;
 * - amounts derived from product prices (`regular_price`, `sale_price`,
 *   `price` contexts) are NOT converted again;
 * - admin-entered fixed amounts (fixed discount, thresholds, cart discount)
 *   ARE converted with WCML's public `wcml_raw_price_amount` filter.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCML multi-currency compatibility.
 */
class WPEXT_Dealpulse_Compatibility_WCML extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'woocommerce_wpml' ) && defined( 'WCML_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters( false );
		add_filter( 'wpext_dealpulse_deal_amount_fixed', array( $this, 'filter_fixed_amount' ), 10, 1 );
	}

	/**
	 * Whether WCML multi-currency is enabled.
	 *
	 * @return bool
	 */
	private function is_multi_currency_on(): bool {
		return function_exists( 'wcml_is_multi_currency_on' ) && wcml_is_multi_currency_on();
	}

	/**
	 * Contexts whose amounts come from (already converted) product prices.
	 *
	 * @return string[]
	 */
	private function get_product_price_contexts(): array {
		/**
		 * Filter `wpext_dealpulse_convert_amount` contexts that WCML has already converted.
		 *
		 * @param string[] $contexts Contexts.
		 */
		return (array) apply_filters( 'wpext_dealpulse_wcml_preconverted_contexts', array( 'regular_price', 'sale_price', 'price' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function filter_convert_amount( $amount, $context = '' ) {
		if ( in_array( (string) $context, $this->get_product_price_contexts(), true ) ) {
			return $amount;
		}

		return parent::filter_convert_amount( $amount, $context );
	}

	/**
	 * Convert the fixed discount amount (product prices are already converted).
	 *
	 * @param float|string $amount Fixed amount in base currency.
	 * @return float|string
	 */
	public function filter_fixed_amount( $amount ) {
		return is_numeric( $amount ) ? $this->convert( (float) $amount ) : $amount;
	}

	/**
	 * Convert base -> client currency (or $to).
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Unused (WCML converts from the default currency).
	 * @param string|null      $to     Target currency (null = client currency).
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		if ( ! $this->is_multi_currency_on() ) {
			return $amount;
		}

		return empty( $to )
			? apply_filters( 'wcml_raw_price_amount', $amount ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook provided by WCML.
			: apply_filters( 'wcml_raw_price_amount', $amount, $to ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook provided by WCML.
	}
}
