<?php
/**
 * Rule Context
 *
 * @package B2BKit\Rules
 */

namespace B2BKit\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Context {

	private $user_id;
	private $company_id;
	private $group_id;
	private $product_id;
	private $quantity;
	private $cart_subtotal;
	private $currency;

	/**
	 * Create a context from current environment variables.
	 *
	 * @return self
	 */
	public static function from_globals() {
		static $is_fetching_cart = false;
		
		$context = new self();
		$context->user_id = get_current_user_id();
		
		// Fetch company_id and group_id from user meta or session
		// $context->company_id = get_user_meta( $context->user_id, 'b2bkit_company_id', true );
		
		if ( ! $is_fetching_cart && function_exists( 'WC' ) && isset( WC()->cart ) ) {
			$is_fetching_cart = true;
			try {
				// We use subtotal to avoid triggering full recalculation loops
				$context->cart_subtotal = WC()->cart->get_subtotal();
			} catch ( \Exception $e ) {
				// Ignore
			}
			$is_fetching_cart = false;
		}
		
		return $context;
	}

	// Getters and Setters

	public function set_product( $product_id, $quantity = 1 ) {
		$this->product_id = $product_id;
		$this->quantity   = $quantity;
		return $this;
	}

	public function get_user_id() { return $this->user_id; }
	public function get_company_id() { return $this->company_id; }
	public function get_group_id() { return $this->group_id; }
	public function get_product_id() { return $this->product_id; }
	public function get_quantity() { return $this->quantity; }
	public function get_cart_subtotal() { return $this->cart_subtotal; }
}
