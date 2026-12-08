<?php
/**
 * Tool: modify_cart_item
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Modify_Cart_Item
 */
class Kinedio_Tool_Modify_Cart_Item extends Kinedio_Tool_Abstract {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'modify_cart_item';
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return 'Change quantity or remove a cart line by line_key from get_cart.';
	}

	/**
	 * Schema.
	 *
	 * @return array
	 */
	public function get_input_schema() {
		return array(
			'type'                 => 'object',
			'required'             => array( 'line_key', 'operation' ),
			'additionalProperties' => false,
			'properties'           => array(
				'line_key'  => array( 'type' => 'string' ),
				'operation' => array(
					'type' => 'string',
					'enum' => array( 'remove', 'set_quantity', 'increase', 'decrease' ),
				),
				'quantity'  => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 99,
				),
			),
		);
	}

	/**
	 * Execute.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function execute( array $input ) {
		if ( ! WC()->cart ) {
			return array(
				'ok'    => false,
				'error' => 'no_cart',
			);
		}
		$key = isset( $input['line_key'] ) ? sanitize_text_field( $input['line_key'] ) : '';
		$op  = isset( $input['operation'] ) ? sanitize_key( $input['operation'] ) : '';
		if ( '' === $key || '' === $op ) {
			return array(
				'ok'    => false,
				'error' => 'invalid',
			);
		}

		$cart = WC()->cart->get_cart();
		if ( ! isset( $cart[ $key ] ) ) {
			return array(
				'ok'    => false,
				'error' => 'line_not_found',
			);
		}

		if ( 'remove' === $op ) {
			WC()->cart->remove_cart_item( $key );
			return array(
				'ok'         => true,
				'cart_count' => WC()->cart->get_cart_contents_count(),
			);
		}

		$cur_qty = (int) $cart[ $key ]['quantity'];
		$d_qty   = isset( $input['quantity'] ) ? max( 1, min( 99, (int) $input['quantity'] ) ) : 1;

		switch ( $op ) {
			case 'set_quantity':
				WC()->cart->set_quantity( $key, $d_qty, true );
				break;
			case 'increase':
				WC()->cart->set_quantity( $key, $cur_qty + $d_qty, true );
				break;
			case 'decrease':
				$new = max( 1, $cur_qty - $d_qty );
				WC()->cart->set_quantity( $key, $new, true );
				break;
			default:
				return array(
					'ok'    => false,
					'error' => 'bad_operation',
				);
		}

		return array(
			'ok'         => true,
			'cart_count' => WC()->cart->get_cart_contents_count(),
		);
	}
}
