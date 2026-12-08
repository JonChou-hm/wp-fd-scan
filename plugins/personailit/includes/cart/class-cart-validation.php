<?php
/**
 * Add-to-cart validation for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracted from PersoNailit_Cart (see PersoNailit_Cart for the
 * overall rationale behind the split). This class handles only the
 * validate_add_to_cart() / add_personailit_data() pair — it has to be
 * a separate class because the two share instance state (the
 * already-validated result) between two WooCommerce filters fired in
 * sequence within the same "add to cart" request.
 *
 * Knows nothing about specific element types — it only knows how to
 * walk the product's element list and ask each one (via
 * validate_submission) to validate and return its own value. Adding a
 * new element type requires no changes here.
 */
class PersoNailit_Cart_Validation {

	/**
	 * Result of validating the current product's elements, computed
	 * once in validate_add_to_cart() and reused in
	 * add_personailit_data(), so it isn't processed (and, for images,
	 * uploaded) twice in the same request.
	 *
	 * @var array
	 */
	private $processed_elements = array();

	/**
	 * Id of the combo resolved in validate_add_to_cart() from the
	 * values chosen by the customer, saved on the cart item in
	 * add_personailit_data() without having to recalculate everything
	 * again. '' when there's no matching combo (or Combinations isn't
	 * active for the product).
	 *
	 * @var string
	 */
	private $processed_combination_id = '';

	/**
	 * Validates the submission for all of a product's elements before
	 * adding it to the cart. If a required element fails, blocks the
	 * add to cart and shows the error returned by the element itself.
	 *
	 * @param bool $passed     Whether the add to cart can proceed.
	 * @param int  $product_id Product ID.
	 * @param int  $quantity   Quantity.
	 * @return bool
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity ) {

		$elements = PersoNailit_Elements::get_product_elements( $product_id );

		if ( empty( $elements ) ) {
			return $passed;
		}

		$registry  = new PersoNailit_Elements();
		$processed = array();

		// Calculated once, before the loop — used both to decide
		// whether it's worth validating each color/box's INDIVIDUAL
		// stock_status (only makes sense with no active combo: with an
		// active combo those fields stay locked/preserved in the admin
		// and stop being the source of truth, see render_color_row()/
		// render_box_row()), and for resolving the combo further below.
		$has_combinations = PersoNailit_Combinations::is_active_for_product( $product_id );

		foreach ( $elements as $element ) {

			if ( empty( $element['id'] ) || empty( $element['type'] ) ) {
				continue;
			}

			$class = $registry->get_element_class( $element['type'] );

			if ( ! $class || ! class_exists( $class ) ) {
				continue;
			}

			$settings = isset( $element['settings'] ) && is_array( $element['settings'] )
				? $element['settings']
				: array();

			$instance = new $class();
			$result   = $instance->validate_submission( $element['id'], $settings );

			if ( ! $result['valid'] ) {
				wc_add_notice( $result['error'], 'error' );
				$passed = false;
				continue;
			}

			$processed[ $element['id'] ] = array(
				'type'           => $element['type'],
				'value'          => $result['value'],
				// Raw id (e.g. 'color_2'), distinct from the formatted
				// 'value' above — this is what matches what's saved in
				// each combo (values[element_id]), see
				// PersoNailit_Combinations::find_combination_by_values().
				'value_id'       => isset( $result['value_id'] ) ? $result['value_id'] : null,
				'price_override' => isset( $result['price_override'] ) ? $result['price_override'] : null,
				'price_extra'    => ! empty( $result['price_extra'] ) ? (float) $result['price_extra'] : 0,
				'image_id'       => ! empty( $result['image_id'] ) ? (int) $result['image_id'] : 0,
				// Combo-driven fields of the chosen value (already
				// returned in validate_submission()) — used by
				// PersoNailit_Cart_Pricing (shipping weight/dimensions)
				// and PersoNailit_Cart_Order_Data (order meta).
				'reference'      => isset( $result['reference'] ) ? $result['reference'] : '',
				'weight'         => isset( $result['weight'] ) ? $result['weight'] : '',
				'dimensions'     => isset( $result['dimensions'] ) && is_array( $result['dimensions'] )
					? $result['dimensions']
					: array(
						'length' => '',
						'width'  => '',
						'height' => '',
					),
				'stock_status'   => isset( $result['stock_status'] ) ? $result['stock_status'] : 'instock',
			);

			// Same rule that already exists further below for the
			// combo — blocks the add-to-cart if the chosen VALUE is
			// sold out. Only when there's no active combo (see note on
			// $has_combinations above).
			if ( ! $has_combinations && 'outofstock' === $processed[ $element['id'] ]['stock_status'] ) {

				wc_add_notice(
					sprintf(
						/* translators: %s: chosen value (e.g. color/box name). */
						__( '"%s" is currently out of stock.', 'personailit' ),
						$result['value']
					),
					'error'
				);

				$passed = false;
			}
		}

		$this->processed_elements = $processed;

		// Resolves, server-side, which combo exactly matches the
		// values chosen by the customer on each combinable element
		// (box/color), and blocks the add to cart if that combo is
		// marked as sold out. Never trusts what the JS (pricing.js) has
		// already shown on screen — repeats the same resolution here
		// from the data already validated above.
		$this->processed_combination_id = '';

		if ( $has_combinations ) {

			$selected_values = array();

			foreach ( $processed as $element_id => $element_data ) {
				if ( ! empty( $element_data['value_id'] ) && PersoNailit_Combinations::is_combinable_type( $element_data['type'] ) ) {
					$selected_values[ $element_id ] = (string) $element_data['value_id'];
				}
			}

			$combination = PersoNailit_Combinations::find_combination_by_values( $product_id, $selected_values );

			if ( $combination ) {

				if ( 'outofstock' === $combination['stock_status'] ) {
					wc_add_notice( __( 'The selected combination is currently out of stock.', 'personailit' ), 'error' );
					$passed = false;
				} else {
					$this->processed_combination_id = $combination['id'];
				}
			}
		}

		return $passed;
	}

	/**
	 * Saves the result already validated in validate_add_to_cart() on
	 * the cart item.
	 *
	 * @param array $cart_item_data Cart item's current data.
	 * @param int   $product_id     Product ID.
	 * @return array
	 */
	public function add_personailit_data( $cart_item_data, $product_id ) {

		if ( ! empty( $this->processed_elements ) ) {
			$cart_item_data['personailit_data']   = $this->processed_elements;
			$cart_item_data['personailit_unique'] = md5( microtime() . wp_rand() );
		}

		// Saves the combo resolved in validate_add_to_cart() as meta on
		// the cart item itself — this is what
		// PersoNailit_Cart_Pricing::apply_elements_price() and
		// PersoNailit_Cart_Order_Data::order_meta() use afterward, so
		// they never depend on the price calculated in JS nor on the
		// customer manually reconstructing this selection.
		if ( ! empty( $this->processed_combination_id ) ) {
			$cart_item_data['personailit_combination_id'] = $this->processed_combination_id;
		}

		return $cart_item_data;
	}
}
