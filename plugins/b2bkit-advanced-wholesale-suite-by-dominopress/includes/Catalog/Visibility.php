<?php
namespace B2BKit\Catalog;

use B2BKit\Rules\Context;
use B2BKit\Rules\Rule_Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Visibility {

	/**
	 * @var Rule_Engine
	 */
	private $rule_engine;

	public function __construct() {
		$this->rule_engine = new Rule_Engine();
	}

	public function init() {
		// Hook into query to hide products
		add_action( 'woocommerce_product_query', array( $this, 'hide_products_from_query' ) );
		
		// Hook into purchasable status
		add_filter( 'woocommerce_is_purchasable', array( $this, 'maybe_disable_purchasing' ), 10, 2 );

		// Hook into price html
		add_filter( 'woocommerce_get_price_html', array( $this, 'maybe_hide_price' ), 99, 2 );

		// Hook into stock availability text
		add_filter( 'woocommerce_get_availability_text', array( $this, 'maybe_hide_stock' ), 99, 2 );
	}

	public function hide_products_from_query( $q ) {
		if ( is_admin() ) {
			return;
		}

		$context = Context::from_globals();
		$actions = $this->rule_engine->evaluate( 'visibility', $context );

		$hidden_products = array();
		$hidden_categories = array();

		foreach ( $actions as $action ) {
			if ( 'hide_product' === $action['type'] ) {
				$hidden_products[] = (int) $action['value'];
			} elseif ( 'hide_category' === $action['type'] ) {
				$hidden_categories[] = (int) $action['value'];
			}
		}

		if ( ! empty( $hidden_products ) ) {
			$post__not_in = (array) $q->get( 'post__not_in' );
			$q->set( 'post__not_in', array_merge( $post__not_in, $hidden_products ) );
		}

		if ( ! empty( $hidden_categories ) ) {
			$tax_query = (array) $q->get( 'tax_query' );
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => $hidden_categories,
				'operator' => 'NOT IN',
			);
			$q->set( 'tax_query', $tax_query );
		}
	}

	public function maybe_disable_purchasing( $purchasable, $product ) {
		$context = Context::from_globals();
		$context->set_product( $product->get_id() );
		
		$actions = $this->rule_engine->evaluate( 'visibility', $context );
		
		foreach ( $actions as $action ) {
			if ( 'hide_add_to_cart' === $action['type'] ) {
				return false;
			}
		}

		return $purchasable;
	}

	public function maybe_hide_price( $price_html, $product ) {
		$context = Context::from_globals();
		$context->set_product( $product->get_id() );
		
		$actions = $this->rule_engine->evaluate( 'visibility', $context );
		
		foreach ( $actions as $action ) {
			if ( 'hide_price' === $action['type'] ) {
				return '<span class="b2bkit-hidden-price">' . esc_html( $action['value'] ?: __( 'Login for Pricing', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) ) . '</span>';
			}
		}

		return $price_html;
	}

	public function maybe_hide_stock( $availability, $product ) {
		$context = Context::from_globals();
		$context->set_product( $product->get_id() );
		
		$actions = $this->rule_engine->evaluate( 'visibility', $context );
		
		foreach ( $actions as $action ) {
			if ( 'hide_stock_quantity' === $action['type'] ) {
				if ( $product->is_in_stock() ) {
					return __( 'In Stock', 'b2bkit-advanced-wholesale-suite-by-dominopress' );
				}
			}
		}

		return $availability;
	}
}
