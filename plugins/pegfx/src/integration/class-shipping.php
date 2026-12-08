<?php
/**
 * Generic shipping conversion.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Domain\Conversion;
use PegFX\Exchange;

/**
 * Lets every shipping method calculate in the base currency, then converts its rates.
 *
 * 1. `woocommerce_cart_shipping_packages`: each package gets the active currency and rate
 *    (which also keys WooCommerce's per-session rate cache), and its money values
 *    (contents_cost, cart_subtotal, line totals and taxes) are converted back to base. Methods
 *    with price bands or cost formulas therefore see base amounts, exactly as configured.
 * 2. `woocommerce_package_rates`: each rate's cost and taxes are multiplied by the rate and
 *    rounded to the currency's decimals. Product price filters do not apply to shipping.
 * 3. Free shipping compares its minimum with the cart's displayed subtotal, which is in the
 *    active currency, so its `min_amount` is converted to the active currency instead.
 *
 * A method that reads product prices from the package's product objects directly sees
 * converted prices; core methods do not.
 */
final class Shipping {

	private const LINE_KEYS = array( 'line_total', 'line_subtotal', 'line_tax', 'line_subtotal_tax' );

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
		add_filter( 'woocommerce_cart_shipping_packages', array( $this, 'packages_to_base' ), 9999 );
		add_filter( 'woocommerce_shipping_method_add_rate_args', array( $this, 'enter_base_precision' ), 9999 );
		add_filter( 'woocommerce_shipping_method_add_rate', array( $this, 'leave_base_precision' ), PHP_INT_MAX );
		add_filter( 'woocommerce_package_rates', array( $this, 'leave_base_precision' ), PHP_INT_MIN );
		add_filter( 'woocommerce_package_rates', array( $this, 'convert_rates' ), 9999, 2 );
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'leave_base_precision' ) );
		add_filter( 'woocommerce_shipping_free_shipping_instance_option', array( $this, 'convert_free_shipping_minimum' ), 999, 2 );
		add_filter( 'woocommerce_shipping_free_shipping_option', array( $this, 'convert_free_shipping_minimum' ), 999, 2 );
	}

	/**
	 * Tag packages with the currency and convert their money values back to base.
	 *
	 * @param mixed $packages Shipping packages.
	 * @return mixed
	 */
	public function packages_to_base( $packages ) {
		$quote = $this->active_quote();
		if ( null === $quote || ! is_array( $packages ) ) {
			return $packages;
		}

		foreach ( $packages as $index => $package ) {
			if ( ! is_array( $package ) || isset( $package['pegfx_currency'] ) ) {
				continue;
			}
			$package['pegfx_currency'] = $quote->code;
			$package['pegfx_rate']     = $quote->rate;

			foreach ( array( 'contents_cost', 'cart_subtotal' ) as $key ) {
				if ( isset( $package[ $key ] ) && is_numeric( $package[ $key ] ) ) {
					$package[ $key ] = Conversion::to_base( (float) $package[ $key ], $quote->rate );
				}
			}

			foreach ( (array) ( $package['contents'] ?? array() ) as $key => $item ) {
				if ( is_array( $item ) ) {
					$package['contents'][ $key ] = $this->item_to_base( $item, $quote->rate );
				}
			}

			$packages[ $index ] = $package;
		}

		return $packages;
	}

	/**
	 * Calculate shipping in the base currency's precision while a non-base currency is active.
	 *
	 * @param mixed $args add_rate() arguments.
	 * @return mixed
	 */
	public function enter_base_precision( $args ) {
		if ( null === $this->active_quote() ) {
			return $args;
		}
		// Shipping methods work in base amounts, so they must also round in the base precision:
		// add_rate() rounds with wc_get_price_decimals(), which otherwise follows the visitor's
		// currency (a $2.50 rate would become $3 before a zero-decimal conversion).
		$this->context->set_base_precision( true );
		// WooCommerce 9.8 fills price_decimals with wc_get_price_decimals() before this filter runs,
		// i.e. with the visitor's decimals; 10+ leaves it false. Replace either default, keep a
		// value a method chose itself.
		if ( is_array( $args ) ) {
			$given = $args['price_decimals'] ?? false;
			if ( false === $given || (int) $given === $this->exchange->decimals( $this->context->active() ) ) {
				$args['price_decimals'] = $this->exchange->decimals( $this->exchange->base() );
			}
		}
		return $args;
	}

	/**
	 * Leave the base precision as soon as add_rate() has built its rate.
	 *
	 * Methods that run next check availability in the visitor's currency: free shipping rounds
	 * the visitor-currency subtotal with wc_get_price_decimals() before comparing it with its
	 * minimum. The later hooks are fallbacks for a method that never reaches the end of add_rate().
	 *
	 * @param mixed $value Filtered value, passed through.
	 * @return mixed
	 */
	public function leave_base_precision( $value = null ) {
		$this->context->set_base_precision( false );
		return $value;
	}

	/**
	 * Convert calculated rates from base into the package's currency.
	 *
	 * @param mixed $rates   Rates keyed by rate id.
	 * @param mixed $package Package the rates were calculated for.
	 * @return mixed
	 */
	public function convert_rates( $rates, $package ) {
		if ( ! is_array( $rates ) || ! is_array( $package ) || empty( $package['pegfx_currency'] ) || empty( $package['pegfx_rate'] ) ) {
			return $rates;
		}

		$rate     = (float) $package['pegfx_rate'];
		$decimals = $this->exchange->decimals( (string) $package['pegfx_currency'] );

		foreach ( $rates as $shipping_rate ) {
			if ( ! $shipping_rate instanceof \WC_Shipping_Rate ) {
				continue;
			}
			$shipping_rate->set_cost( (string) Conversion::amount( (float) $shipping_rate->get_cost(), $rate, $decimals ) );
			$taxes = array();
			foreach ( (array) $shipping_rate->get_taxes() as $tax_id => $tax ) {
				$taxes[ $tax_id ] = is_numeric( $tax ) ? Conversion::amount( (float) $tax, $rate, $decimals ) : $tax;
			}
			$shipping_rate->set_taxes( $taxes );
		}

		return $rates;
	}

	/**
	 * Convert the free shipping minimum to the active currency.
	 *
	 * @param mixed  $value Option value.
	 * @param string $key   Option key.
	 * @return mixed
	 */
	public function convert_free_shipping_minimum( $value, $key ) {
		if ( 'min_amount' !== $key || ! is_numeric( $value ) || (float) $value <= 0 ) {
			return $value;
		}
		$quote = $this->active_quote();
		if ( null === $quote ) {
			return $value;
		}
		return (string) Conversion::amount( (float) $value, $quote->rate, $this->exchange->decimals( $quote->code ) );
	}

	/**
	 * Convert one package line's totals back to base.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @param float                $rate Effective rate.
	 * @return array<string, mixed>
	 */
	private function item_to_base( array $item, float $rate ): array {
		foreach ( self::LINE_KEYS as $key ) {
			if ( isset( $item[ $key ] ) && is_numeric( $item[ $key ] ) ) {
				$item[ $key ] = Conversion::to_base( (float) $item[ $key ], $rate );
			}
		}
		if ( isset( $item['line_tax_data'] ) && is_array( $item['line_tax_data'] ) ) {
			foreach ( $item['line_tax_data'] as $group => $taxes ) {
				if ( is_array( $taxes ) ) {
					$item['line_tax_data'][ $group ] = array_map(
						static fn( $tax ) => is_numeric( $tax ) ? Conversion::to_base( (float) $tax, $rate ) : $tax,
						$taxes
					);
				}
			}
		}
		return $item;
	}

	/**
	 * Quote of the active currency when it is not the base currency.
	 *
	 * @return \PegFX\Domain\Rate_Quote|null
	 */
	private function active_quote() {
		if ( ! $this->context->is_frontend() || $this->context->is_base() ) {
			return null;
		}
		return $this->exchange->quote( $this->context->active() );
	}
}
