<?php
/**
 * Multi-currency for WooCommerce by TIV.NET INC compatibility.
 *
 * Plugin: Multi-currency for WooCommerce (TIV.NET INC)
 * URL:    https://woocommerce.com/products/multi-currency/
 *
 * The deal price is converted with the plugin's own price controller
 * (WOOMC\Price\Controller::convert()). The controller is built once per
 * request instead of on every price read, and converted prices are never
 * cached in a global, so each product keeps its own price.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * TIV.NET Multi-currency compatibility.
 */
class WPEXT_Dealpulse_Compatibility_Multi_Currency_Tivnet extends WPEXT_Dealpulse_Compatibility {

	/**
	 * Price controller.
	 *
	 * @var object|null|false False when it could not be built.
	 */
	private $controller = null;

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'WOOMC\Price\Controller' )
			&& class_exists( 'WOOMC\Currency\Detector' )
			&& class_exists( 'WOOMC\Rate\Storage' )
			&& class_exists( 'WOOMC\Price\Rounder' )
			&& class_exists( 'WOOMC\Price\Calculator' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		$this->register_currency_filters();
	}

	/**
	 * Build (once) the plugin's price controller.
	 *
	 * @return object|null
	 */
	private function get_controller() {
		if ( null !== $this->controller ) {
			return $this->controller ? $this->controller : null;
		}

		$this->controller = false;

		try {
			$currency_detector = new \WOOMC\Currency\Detector();
			$currency_detector->setup_hooks();

			$rate_storage = new \WOOMC\Rate\Storage();
			$rate_storage->setup_hooks();

			$price_calculator = new \WOOMC\Price\Calculator( $rate_storage, new \WOOMC\Price\Rounder() );
			$controller       = new \WOOMC\Price\Controller( $price_calculator, $currency_detector );

			if ( method_exists( $controller, 'convert' ) ) {
				$this->controller = $controller;
			}
		} catch ( \Throwable $e ) {
			$this->controller = false;
		}

		return $this->controller ? $this->controller : null;
	}

	/**
	 * Convert a product price with the product context.
	 *
	 * @param float           $amount  Base amount.
	 * @param WC_Product|null $product Product.
	 * @return float|int|string
	 */
	protected function convert_product_price( $amount, $product = null ) {
		$controller = $this->get_controller();
		if ( ! $controller ) {
			return $amount;
		}

		try {
			return $product instanceof WC_Product ? $controller->convert( $amount, $product ) : $controller->convert( $amount );
		} catch ( \Throwable $e ) {
			return $amount;
		}
	}

	/**
	 * Convert base -> active currency.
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
