<?php
/**
 * Currency Switcher for WooCommerce by Algoritmika (free and Pro) compatibility.
 *
 * Plugin: Currency Switcher for WooCommerce (Pro)
 * URL:    https://wordpress.org/plugins/currency-switcher-woocommerce/
 *
 * The switcher converts product getters with
 * `alg_wc_currency_switcher_plugin()->core->change_price_by_currency()` at
 * PHP_INT_MAX, i.e. AFTER DealPulse's discount filter (9999). Left as is,
 * it would convert the already converted deal price again. The callbacks are moved to
 * priority 9998 so they run before DealPulse, and DealPulse converts its
 * own base-currency result once through `wpext_dealpulse_discounted_price`.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Algoritmika Currency Switcher compatibility.
 */
class WPEXT_Dealpulse_Compatibility_Alg_WC_Currency_Switcher extends WPEXT_Dealpulse_Compatibility {

	/**
	 * Priority the switcher callbacks are moved to (just before DealPulse at 9999).
	 */
	const SWITCHER_PRIORITY = 9998;

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'Alg_WC_Currency_Switcher' ) && function_exists( 'alg_wc_currency_switcher_plugin' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters();
		add_action( 'wp_loaded', array( $this, 'reprioritize_switcher_filters' ), 0 );
	}

	/**
	 * Switcher core object, when available.
	 *
	 * @return object|null
	 */
	private function get_core() {
		$plugin = alg_wc_currency_switcher_plugin();

		return ( is_object( $plugin ) && isset( $plugin->core ) && is_object( $plugin->core ) && method_exists( $plugin->core, 'change_price_by_currency' ) ) ? $plugin->core : null;
	}

	/**
	 * Move the switcher's PHP_INT_MAX getter callbacks before DealPulse.
	 *
	 * @return void
	 */
	public function reprioritize_switcher_filters() {
		$core = $this->get_core();
		if ( ! $core ) {
			return;
		}

		$callback = array( $core, 'change_price_by_currency' );
		$hooks    = array(
			'woocommerce_product_get_price',
			'woocommerce_product_get_sale_price',
			'woocommerce_product_get_regular_price',
			'woocommerce_product_variation_get_price',
			'woocommerce_product_variation_get_sale_price',
			'woocommerce_product_variation_get_regular_price',
		);

		foreach ( $hooks as $hook ) {
			if ( PHP_INT_MAX === has_filter( $hook, $callback ) ) {
				remove_filter( $hook, $callback, PHP_INT_MAX );
				add_filter( $hook, $callback, self::SWITCHER_PRIORITY, 2 );
			}
		}
	}

	/**
	 * Convert a product price with the product context (per-product prices).
	 *
	 * @param float           $amount  Base amount.
	 * @param WC_Product|null $product Product.
	 * @return float|int|string
	 */
	protected function convert_product_price( $amount, $product = null ) {
		$core = $this->get_core();
		if ( ! $core ) {
			return $amount;
		}

		try {
			return $core->change_price_by_currency( $amount, $product instanceof WC_Product ? $product : null );
		} catch ( \Throwable $e ) {
			return $amount;
		}
	}

	/**
	 * Convert base -> current switcher currency.
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Unused.
	 * @param string|null      $to     Unused.
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		return $this->convert_product_price( $amount, null );
	}
}
