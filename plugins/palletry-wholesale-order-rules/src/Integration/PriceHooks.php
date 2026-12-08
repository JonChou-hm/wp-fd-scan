<?php
/**
 * Applies wholesale prices to the cart.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Integration;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Application\PricingService;
use WholesaleOrderRules\Infrastructure\CustomerRoles;
use WholesaleOrderRules\Infrastructure\WooCartMapper;

/**
 * Sets cart item prices before totals are calculated.
 *
 * The classic cart and the Store API (Cart and Checkout blocks) both calculate totals
 * through WC_Cart, so this one hook covers both.
 */
final class PriceHooks {

	/**
	 * Pricing service.
	 *
	 * @var PricingService
	 */
	private $pricing;

	/**
	 * Cart mapper.
	 *
	 * @var WooCartMapper
	 */
	private $mapper;

	/**
	 * Customer roles.
	 *
	 * @var CustomerRoles
	 */
	private $roles;

	/**
	 * Constructor.
	 *
	 * @param PricingService $pricing Pricing service.
	 * @param WooCartMapper  $mapper  Cart mapper.
	 * @param CustomerRoles  $roles   Customer roles.
	 */
	public function __construct( PricingService $pricing, WooCartMapper $mapper, CustomerRoles $roles ) {
		$this->pricing = $pricing;
		$this->mapper  = $mapper;
		$this->roles   = $roles;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_prices' ), 20 );
	}

	/**
	 * Sets wholesale prices on cart items. Safe to run many times per request,
	 * because prices are always worked out from the regular price.
	 *
	 * @param mixed $wc_cart WooCommerce cart.
	 * @return void
	 */
	public function apply_prices( $wc_cart ): void {
		if ( ! $wc_cart instanceof \WC_Cart ) {
			return;
		}

		$roles = $this->roles->current();

		/** This filter is documented in src/Integration/CartValidationHooks.php */
		if ( ! apply_filters( 'wsor_has_rules', $this->pricing->has_rules_for( $roles ), $roles ) ) {
			return;
		}

		$cart = $this->mapper->from_wc_cart( $wc_cart );

		/**
		 * Filters the wholesale unit prices for the cart, keyed by cart item key.
		 *
		 * @param array<string, float>             $prices Unit prices.
		 * @param string[]                         $roles  Customer roles.
		 * @param \WholesaleOrderRules\Domain\Cart $cart   Cart snapshot.
		 */
		$prices = (array) apply_filters( 'wsor_cart_prices', $this->pricing->prices( $roles, $cart ), $roles, $cart );
		if ( array() === $prices ) {
			return;
		}

		foreach ( $wc_cart->get_cart() as $key => $item ) {
			if ( ! isset( $prices[ $key ] ) || ! ( $item['data'] ?? null ) instanceof \WC_Product ) {
				continue;
			}

			/**
			 * Filters the wholesale unit price given to a cart item.
			 *
			 * @param float       $price   Unit price.
			 * @param array       $item    Cart item.
			 * @param \WC_Product $product Product.
			 */
			$price = (float) apply_filters( 'wsor_wholesale_price', $prices[ $key ], $item, $item['data'] );

			$item['data']->set_price( $price );
		}
	}
}
