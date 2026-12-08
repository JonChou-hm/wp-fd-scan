<?php
/**
 * Product "Combinations" tab — "Generate Combinations" AJAX handler.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX handler for the "Generate Combinations" button.
 *
 * Extracted from PersoNailit_Products_Combinations (see that file for
 * the reasoning behind the split). Receives the List and Fields
 * collaborators in the constructor — List to render the new combos'
 * HTML (the same markup used on the page's initial load), Fields for
 * each combo's name in the response that updates the "Active
 * Combination" dropdown.
 */
class PersoNailit_Products_Combinations_Ajax {

	/**
	 * @var PersoNailit_Products_Combinations_List
	 */
	private $list;

	/**
	 * @var PersoNailit_Products_Combinations_Fields
	 */
	private $fields;

	/**
	 * @param PersoNailit_Products_Combinations_List   $list   List/panel collaborator.
	 * @param PersoNailit_Products_Combinations_Fields $fields Each combo's fields collaborator.
	 */
	public function __construct( PersoNailit_Products_Combinations_List $list, PersoNailit_Products_Combinations_Fields $fields ) {
		$this->list   = $list;
		$this->fields = $fields;
	}

	/**
	 * Always works from the product's already-SAVED elements (post
	 * meta), never from the not-yet-saved state on the Elements tab —
	 * just like WooCommerce's native "Generate variations" requires
	 * attributes to already be saved before generating variations,
	 * here the product needs to be saved first after touching the
	 * combinable elements.
	 *
	 * @return void
	 */
	public function ajax_generate_combinations() {

		check_ajax_referer( PersoNailit_Products_Combinations::GENERATE_COMBINATIONS_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to do this.', 'personailit' ) ),
				403
			);
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid product.', 'personailit' ) ),
				400
			);
		}

		$elements = PersoNailit_Elements::get_product_elements( $product_id );

		if ( ! PersoNailit_Combinations::has_enough_combinable_elements( $elements ) ) {
			wp_send_json_error(
				array( 'message' => __( 'This product does not have 2 or more combinable elements saved yet. Save the product after adding them and try again.', 'personailit' ) ),
				400
			);
		}

		$before_count = count( PersoNailit_Combinations::get_product_combinations( $product_id ) );

		$combinations = PersoNailit_Combinations::generate_missing_combinations( $product_id, $elements );

		$added = count( $combinations ) - $before_count;

		$combinable_elements = PersoNailit_Combinations::get_combinable_elements( $elements );

		$options = array();

		foreach ( $combinations as $combination ) {
			$options[] = array(
				'id'    => $combination['id'],
				'label' => $this->fields->get_combination_option_label( $combination, $combinable_elements ),
			);
		}

		// New combos always land at the end (generate_missing_combinations()
		// assigns them an increasing 'order' after the existing ones),
		// so the last $added items in the list are exactly the ones
		// that still needed rendering. We return the already-rendered
		// HTML (the same render_combination_item() used on the page's
		// initial load) instead of sending raw data for the JS to
		// reconstruct the same logic.
		$items_html = '';

		if ( $added > 0 ) {

			$new_combinations = array_slice( $combinations, -$added );

			ob_start();

			foreach ( $new_combinations as $combination ) {
				$this->list->render_combination_item( $combination, $combinable_elements );
			}

			$items_html = ob_get_clean();
		}

		wp_send_json_success(
			array(
				'message'      => sprintf(
					/* translators: %d: number of combinations added. */
					_n( '%d combination added.', '%d combinations added.', $added, 'personailit' ),
					$added
				),
				'added'        => $added,
				'total'        => count( $combinations ),
				'combinations' => $options,
				'items_html'   => $items_html,
			)
		);
	}
}
