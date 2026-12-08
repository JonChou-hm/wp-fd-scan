<?php
namespace B2BKit\Catalog;

use B2BKit\Rules\Context;
use B2BKit\Rules\Rule_Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MOQ_MOV {

	/**
	 * @var Rule_Engine
	 */
	private $rule_engine;

	public function __construct() {
		$this->rule_engine = new Rule_Engine();
	}

	public function init() {
		// Hook into Add to Cart for MOQ validation
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_moq' ), 10, 3 );
		
		// Hook into Cart update for MOQ validation
		add_filter( 'woocommerce_update_cart_validation', array( $this, 'validate_cart_update_moq' ), 10, 4 );

		// Hook into Checkout for MOV validation
		add_action( 'woocommerce_check_cart_items', array( $this, 'validate_mov' ) );
	}

	public function validate_moq( $passed, $product_id, $quantity ) {
		$context = Context::from_globals();
		$context->set_product( $product_id, $quantity );

		$actions = $this->rule_engine->evaluate( 'moq', $context );
		
		foreach ( $actions as $action ) {
			if ( 'set_moq' === $action['type'] ) {
				$moq = (int) $action['value'];
				if ( $quantity < $moq ) {
					wc_add_notice( sprintf( __( 'You must order at least %d of this item.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), $moq ), 'error' );
					return false;
				}
			}
		}

		return $passed;
	}

	public function validate_cart_update_moq( $passed, $cart_item_key, $values, $quantity ) {
		return $this->validate_moq( $passed, $values['product_id'], $quantity );
	}

	public function validate_mov() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$context = Context::from_globals();
		$actions = $this->rule_engine->evaluate( 'mov', $context );
		
		$cart_subtotal = WC()->cart->get_cart_contents_total();

		foreach ( $actions as $action ) {
			if ( 'set_mov' === $action['type'] ) {
				$mov = (float) $action['value'];
				if ( $cart_subtotal < $mov ) {
					wc_add_notice( 
						sprintf( 
							__( 'Minimum order value is %s. Your current order is %s.', 'b2bkit-advanced-wholesale-suite-by-dominopress' ), 
							wc_price( $mov ), 
							wc_price( $cart_subtotal ) 
						), 
						'error' 
					);
					break; // Only show one MOV error
				}
			}
		}
	}
}
