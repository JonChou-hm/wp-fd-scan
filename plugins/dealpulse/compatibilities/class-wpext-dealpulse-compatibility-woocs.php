<?php
/**
 * FOX - Currency Switcher Professional for WooCommerce (WOOCS) compatibility.
 *
 * Plugin: FOX - Currency Switcher Professional for WooCommerce (WOOCS)
 * URL:    https://wordpress.org/plugins/woocommerce-currency-switcher/
 *
 * WOOCS has two modes:
 * - "Is multiple allowed" ON: product prices are converted by WOOCS getters
 *   and the cart/checkout run in the visitor currency. The DealPulse price
 *   (computed from raw base prices) is converted here with
 * WOOCS::woocs_exchange_value().
 * - OFF: prices stay in the base currency and WOOCS converts only on display
 *   (wc_price). Converting here would double convert, so nothing is done.
 *
 * WOOCS getters do not need to be unhooked around regular price reads,
 * because DealPulse reads raw ('edit') prices.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WOOCS compatibility.
 */
class WPEXT_Dealpulse_Compatibility_WOOCS extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'WOOCS' ) || class_exists( 'WOOCS_STARTER' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters();
	}

	/**
	 * WOOCS instance, when ready.
	 *
	 * @return object|null
	 */
	private function get_woocs() {
		if ( isset( $GLOBALS['WOOCS'] ) && is_object( $GLOBALS['WOOCS'] ) && class_exists( 'WOOCS' ) && $GLOBALS['WOOCS'] instanceof WOOCS ) {
			return $GLOBALS['WOOCS'];
		}

		return null;
	}

	/**
	 * Whether WOOCS converts prices in cart/checkout ("Is multiple allowed").
	 *
	 * @return bool
	 */
	private function is_multiple_allowed(): bool {
		$woocs = $this->get_woocs();

		return $woocs && isset( $woocs->is_multiple_allowed ) && '1' === (string) $woocs->is_multiple_allowed;
	}

	/**
	 * Convert base -> current WOOCS currency.
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Unused (WOOCS converts from its default currency).
	 * @param string|null      $to     Unused (WOOCS converts to its current currency).
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		if ( ! $this->is_multiple_allowed() ) {
			return $amount;
		}

		$woocs = $this->get_woocs();
		if ( ! method_exists( $woocs, 'woocs_exchange_value' ) ) {
			return $amount;
		}

		return $woocs->woocs_exchange_value( $amount );
	}
}
