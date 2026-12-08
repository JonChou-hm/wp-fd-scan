<?php
/**
 * Pricing Engine
 *
 * @package B2BKit\Pricing
 */

namespace B2BKit\Pricing;

use B2BKit\Rules\Context;
use B2BKit\Rules\Rule_Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pricing_Engine {

	/**
	 * @var Rule_Engine
	 */
	private $rule_engine;

	/**
	 * @var array In-memory cache of calculated prices per product ID
	 */
	private $price_cache = array();

	public function __construct( Rule_Engine $rule_engine ) {
		$this->rule_engine = $rule_engine;
	}

	/**
	 * Initialize hooks.
	 */
	public function init() {
		// Hook into WooCommerce product price
		add_filter( 'woocommerce_product_get_price', array( $this, 'calculate_b2b_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'calculate_b2b_price' ), 99, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( $this, 'calculate_b2b_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'calculate_b2b_price' ), 99, 2 );
	}

	/**
	 * Calculate the B2B price for a product.
	 *
	 * @param string      $price   The original price.
	 * @param \WC_Product $product The product object.
	 * @return string The modified price.
	 */
	public function calculate_b2b_price( $price, $product ) {
		// Only run in front-end or AJAX calls where we need actual prices
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $price;
		}

		// Don't modify empty prices
		if ( '' === $price ) {
			return $price;
		}

		$product_id = $product->get_id();

		// Use in-memory cache to prevent multiple DB queries for the same product in a single request
		if ( isset( $this->price_cache[ $product_id ] ) ) {
			return $this->price_cache[ $product_id ];
		}

		$context = Context::from_globals();
		$context->set_product( $product_id );

		// Get actions from Rule Engine
		$actions = $this->rule_engine->evaluate( 'pricing', $context );

		// Resolve final price based on actions
		$resolver = new Price_Resolver();
		$final_price = $resolver->resolve( $price, $actions, $product, $context );

		// Cache it for this request
		$this->price_cache[ $product_id ] = (string) $final_price;

		return $this->price_cache[ $product_id ];
	}
}
