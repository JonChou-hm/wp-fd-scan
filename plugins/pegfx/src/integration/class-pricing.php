<?php
/**
 * Currency and product price filters.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Domain\Currency_Symbol;
use PegFX\Exchange;

/**
 * Makes WooCommerce work in the active currency on frontend requests.
 *
 * Filtering `woocommerce_currency` is what makes the cart, the Store API, new orders and
 * payment gateways such as PayPal Payments use the visitor's currency. Product prices are
 * converted in the getter filters, which only run in 'view' context on stored base values,
 * so a price is converted exactly once and never saved converted. Order line items keep the
 * amounts they were placed with and are never touched.
 */
final class Pricing {

	private const PRODUCT_PRICE_FILTERS = array(
		'woocommerce_product_get_price',
		'woocommerce_product_get_regular_price',
		'woocommerce_product_get_sale_price',
		'woocommerce_product_variation_get_price',
		'woocommerce_product_variation_get_regular_price',
		'woocommerce_product_variation_get_sale_price',
		'woocommerce_variation_prices_price',
		'woocommerce_variation_prices_regular_price',
		'woocommerce_variation_prices_sale_price',
	);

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
		add_filter( 'woocommerce_currency', array( $this, 'filter_currency' ), 999 );
		add_filter( 'wc_get_price_decimals', array( $this, 'filter_decimals' ), 999 );
		add_filter( 'wc_price_args', array( $this, 'filter_price_args' ), 999 );
		add_filter( 'woocommerce_currency_symbol', array( $this, 'filter_currency_symbol' ), 999, 2 );

		foreach ( self::PRODUCT_PRICE_FILTERS as $hook ) {
			add_filter( $hook, array( $this, 'convert_product_price' ), 999, 1 );
		}

		add_filter( 'woocommerce_get_variation_prices_hash', array( $this, 'filter_variation_prices_hash' ), 999 );
		add_filter( 'woocommerce_cart_hash', array( $this, 'filter_cart_hash' ), 999 );
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'recalculate_after_switch' ), 999 );
	}

	/**
	 * Active currency code.
	 *
	 * @param mixed $code Store currency from the option.
	 * @return mixed
	 */
	public function filter_currency( $code ) {
		return $this->context->is_frontend() ? $this->context->active() : $code;
	}

	/**
	 * Use an unambiguous symbol (CA$, A$…) when a currency shares the base currency's symbol.
	 *
	 * Applies everywhere, so admin screens and emails also show which dollars an order is in.
	 *
	 * @param mixed $symbol   Symbol.
	 * @param mixed $currency Currency code.
	 * @return mixed
	 */
	public function filter_currency_symbol( $symbol, $currency ) {
		if ( ! is_string( $symbol ) || ! is_string( $currency ) ) {
			return $symbol;
		}
		$base    = $this->exchange->base();
		$symbols = get_woocommerce_currency_symbols();
		return Currency_Symbol::for_display( $currency, $symbol, $base, (string) ( $symbols[ $base ] ?? '' ) );
	}

	/**
	 * Decimals of the active currency, except inside an order's own methods and while shipping
	 * methods calculate in base amounts.
	 *
	 * @param mixed $decimals Store default decimals.
	 * @return mixed
	 */
	public function filter_decimals( $decimals ) {
		$order_currency = self::currency_of_calling_order();
		if ( null !== $order_currency ) {
			return $order_currency === $this->exchange->base() ? $decimals : $this->exchange->order_decimals( $order_currency );
		}
		if ( $this->context->in_base_precision() || ! $this->context->is_frontend() || $this->context->is_base() ) {
			return $decimals;
		}
		return $this->exchange->decimals( $this->context->active() );
	}

	/**
	 * Currency of the order whose method asked for the price decimals, or null.
	 *
	 * Orders round with wc_get_price_decimals() while they are read (set_total(), set_total_tax()),
	 * recalculated (calculate_totals()) and displayed (get_line_subtotal()). An order is always in
	 * its own currency, whatever the visitor browses in and whichever currencies are still
	 * configured: otherwise a USD order loaded in a JPY session rounds to whole dollars, and
	 * WooCommerce's order cache can keep that copy. No hook exposes the order there, so the nearest
	 * order on the call stack decides. Both data stores set the currency before the totals.
	 *
	 * @return string|null
	 */
	private static function currency_of_calling_order(): ?string {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- No hook exposes the order; see above.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 12 ) as $frame ) {
			if ( isset( $frame['object'] ) && $frame['object'] instanceof \WC_Abstract_Order ) {
				$currency = strtoupper( (string) $frame['object']->get_currency( 'edit' ) );
				return '' === $currency ? null : $currency;
			}
		}
		return null;
	}

	/**
	 * Format an amount in an explicitly named currency with that currency's own decimals.
	 *
	 * The wc_price() default for decimals is wc_get_price_decimals(), which follows the visitor's
	 * currency. An existing order in another currency (My Account, admin, emails) must keep its own.
	 *
	 * @param mixed $args wc_price() arguments.
	 * @return mixed
	 */
	public function filter_price_args( $args ) {
		if ( ! is_array( $args ) || empty( $args['currency'] ) || ! is_string( $args['currency'] ) ) {
			return $args;
		}
		$currency = strtoupper( $args['currency'] );
		if ( $this->context->is_frontend() && $currency === $this->context->active() ) {
			return $args;
		}
		$args['decimals'] = $this->exchange->decimals( $currency );
		return $args;
	}

	/**
	 * Convert a stored base price into the active currency.
	 *
	 * @param mixed $price Raw price from the getter ('' when unset).
	 * @return mixed
	 */
	public function convert_product_price( $price ) {
		if ( '' === $price || null === $price || ! is_numeric( $price ) || ! $this->context->is_frontend() || $this->context->is_base() ) {
			return $price;
		}
		$converted = $this->exchange->product_price( (float) $price, $this->context->active() );
		return null === $converted ? $price : wc_format_decimal( $converted, $this->exchange->decimals( $this->context->active() ) );
	}

	/**
	 * Separate cached variation prices per currency and price signature (rate, decimals, add-ons).
	 *
	 * @param mixed $hash Hash parts.
	 * @return mixed
	 */
	public function filter_variation_prices_hash( $hash ) {
		if ( is_array( $hash ) && $this->context->is_frontend() ) {
			$hash[] = 'pegfx:' . $this->exchange->signature( $this->context->active() );
		}
		return $hash;
	}

	/**
	 * Change the cart hash when the currency changes, so cached mini-cart fragments refresh.
	 *
	 * @param mixed $hash Cart hash ('' for an empty cart).
	 * @return mixed
	 */
	public function filter_cart_hash( $hash ) {
		if ( ! is_string( $hash ) || '' === $hash || ! $this->context->is_frontend() || $this->context->is_base() ) {
			return $hash;
		}
		return md5( $hash . $this->exchange->signature( $this->context->active() ) );
	}

	/**
	 * Recalculate stored cart totals when they were calculated in another currency.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return void
	 */
	public function recalculate_after_switch( $cart ): void {
		if ( ! $this->context->is_frontend() || ! function_exists( 'WC' ) || null === WC()->session ) {
			return;
		}
		$signature = $this->exchange->signature( $this->context->active() );
		if ( WC()->session->get( 'pegfx_signature' ) === $signature ) {
			return;
		}
		WC()->session->set( 'pegfx_signature', $signature );
		if ( $cart instanceof \WC_Cart && ! $cart->is_empty() ) {
			$cart->calculate_totals();
		}
	}
}
