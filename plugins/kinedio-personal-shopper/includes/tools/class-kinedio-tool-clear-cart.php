<?php
/**
 * Tool: clear_cart — remove all lines in one call.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Clear_Cart
 */
class Kinedio_Tool_Clear_Cart extends Kinedio_Tool_Abstract {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'clear_cart';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Remove every line from the current cart in one step. Use when the shopper asks to empty or clear the entire cart — not for removing a single line (use modify_cart_item). Call get_cart first to summarize contents, ask for explicit confirmation, then call clear_cart after the shopper confirms.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => new stdClass(),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		unset( $input );

		if ( ! WC()->cart ) {
			return array(
				'ok'    => false,
				'error' => 'no_cart',
			);
		}

		$removed_count = (int) WC()->cart->get_cart_contents_count();
		if ( $removed_count <= 0 ) {
			return array(
				'ok'            => true,
				'removed_count' => 0,
				'cart_count'    => 0,
				'cart_url'      => (string) wc_get_cart_url(),
				'checkout_url'  => (string) wc_get_checkout_url(),
			);
		}

		WC()->cart->empty_cart();

		return array(
			'ok'            => true,
			'removed_count' => $removed_count,
			'cart_count'    => 0,
			'cart_url'      => (string) wc_get_cart_url(),
			'checkout_url'  => (string) wc_get_checkout_url(),
		);
	}
}
