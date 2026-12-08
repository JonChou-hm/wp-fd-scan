<?php
/**
 * Product "Combinations" tab — saving.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves everything the Combinations tab submits: the combo chosen in
 * the "Active Combination" dropdown, and the fields edited in each
 * combo's panel (reference, image, price, sale price, stock, weight,
 * dimensions).
 *
 * Extracted from PersoNailit_Products_Combinations (see that file for
 * the reasoning behind the split). Doesn't depend on any other
 * collaborator — it only reads $_POST and calls
 * PersoNailit_Combinations.
 */
class PersoNailit_Products_Combinations_Save {

	/**
	 * Saves the combo id selected in the "Active Combination" dropdown
	 * (_personailit_default_combination). Empty ('') is a valid value
	 * — it means "no pre-selected combo".
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save_default_combination( $post_id ) {

		$combination_id = isset( $_POST['_personailit_default_combination'] )
			? sanitize_text_field( wp_unslash( $_POST['_personailit_default_combination'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: '';

		PersoNailit_Combinations::set_default_combination_id( $post_id, $combination_id );
	}

	/**
	 * Saves the fields edited in each combo's panel (reference, image,
	 * price, sale price, stock, weight, dimensions).
	 *
	 * The array arrives from the POST indexed by each combo's STABLE id
	 * (not by position), exactly the way
	 * PersoNailit_Products_Combinations_Fields::render_combination_edit_fields()
	 * renders it — so there's no renumbering to do here, unlike
	 * PersoNailit_Products_Elements::save_elements(). 'values' (which
	 * value of each combinable element this combo represents) isn't an
	 * editable field in this panel, so it's always preserved from what
	 * was already saved; a combo whose id no longer exists in the
	 * current data (e.g. deleted on another tab in the meantime) is
	 * ignored, never invented from scratch.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save_combinations( $post_id ) {

		// FIX: previously, an empty _POST['_personailit_combinations']
		// (because the store owner deleted EVERY combo, so no hidden
		// input was left) was treated exactly like "this tab was never
		// even rendered" — the function exited without saving anything,
		// and the "deleted" combos reappeared on page reload. The
		// marker below is always present when the tab is rendered (even
		// with zero combos), so now we only exit early when the panel
		// genuinely wasn't part of this POST.
		if ( ! isset( $_POST['_personailit_combinations_submitted'] ) ) {
			return;
		}

		$existing = array();

		foreach ( PersoNailit_Combinations::get_product_combinations( $post_id ) as $combination ) {
			$existing[ $combination['id'] ] = $combination;
		}

		$submitted = isset( $_POST['_personailit_combinations'] ) && is_array( $_POST['_personailit_combinations'] )
			? wp_unslash( $_POST['_personailit_combinations'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: array();

		$combinations = array();

		foreach ( $submitted as $id => $raw ) {

			$id = sanitize_text_field( $id );

			if ( ! isset( $existing[ $id ] ) || ! is_array( $raw ) ) {
				continue;
			}

			$dimensions_in = isset( $raw['dimensions'] ) && is_array( $raw['dimensions'] ) ? $raw['dimensions'] : array();

			$combinations[] = array(
				'id'           => $id,
				'values'       => $existing[ $id ]['values'],
				'order'        => isset( $raw['order'] ) ? $raw['order'] : $existing[ $id ]['order'],
				'reference'    => isset( $raw['reference'] ) ? $raw['reference'] : '',
				'image_id'     => isset( $raw['image_id'] ) ? $raw['image_id'] : 0,
				'price'        => isset( $raw['price'] ) ? $raw['price'] : '',
				'sale_price'   => isset( $raw['sale_price'] ) ? $raw['sale_price'] : '',
				'stock_status' => isset( $raw['stock_status'] ) ? $raw['stock_status'] : 'instock',
				'weight'       => isset( $raw['weight'] ) ? $raw['weight'] : '',
				'dimensions'   => array(
					'length' => isset( $dimensions_in['length'] ) ? $dimensions_in['length'] : '',
					'width'  => isset( $dimensions_in['width'] ) ? $dimensions_in['width'] : '',
					'height' => isset( $dimensions_in['height'] ) ? $dimensions_in['height'] : '',
				),
			);
		}

		// PersoNailit_Combinations::sanitize_combination() (called inside
		// save_product_combinations()) handles validating/sanitizing
		// each field above — this function only assembles the
		// structure, it never decides on its own what a valid value is.
		PersoNailit_Combinations::save_product_combinations( $post_id, $combinations );
	}
}