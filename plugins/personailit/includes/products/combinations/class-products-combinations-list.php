<?php
/**
 * Product "Combinations" tab — panel, toolbar and list rendering.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Combinations tab's structure: the "Enable Combinations"
 * checkbox, the "Active combo" dropdown + "Generate Combinations"
 * button, the bulk actions bar, and the list of already-generated
 * combos — one rectangle per combo, whose inner content is delegated
 * to PersoNailit_Products_Combinations_Fields.
 *
 * Extracted from PersoNailit_Products_Combinations (see that file for
 * the reasoning behind the split). Receives the Fields collaborator in
 * the constructor — needed for each combo's name, formatted price,
 * swatches, and the edit panel's body.
 */
class PersoNailit_Products_Combinations_List {

	/**
	 * @var PersoNailit_Products_Combinations_Fields
	 */
	private $fields;

	/**
	 * @param PersoNailit_Products_Combinations_Fields $fields Collaborator for each combo's fields.
	 */
	public function __construct( PersoNailit_Products_Combinations_Fields $fields ) {
		$this->fields = $fields;
	}

	/**
	 * Combinations tab: the "Active combo" dropdown at the top — empty
	 * if no combo has been generated yet, or listing the existing ones
	 * — and the "Generate Combinations" button, preceded by the box of
	 * values per combinable element (empty container, filled in by JS),
	 * followed by the actual combo list (render_combinations_list()) —
	 * one rectangle per combo, whose edit panel (price, image, stock
	 * fields, etc.) stays empty until it's rendered by
	 * PersoNailit_Products_Combinations_Fields. This function doesn't
	 * save anything, it only reads the current state via
	 * PersoNailit_Combinations.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function render_combinations_panel( $product_id ) {

		$combinations        = PersoNailit_Combinations::get_product_combinations( $product_id );
		$product_elements    = PersoNailit_Elements::get_product_elements( $product_id );
		$combinable_elements = PersoNailit_Combinations::get_combinable_elements( $product_elements );

		$options = array( '' => __( '— No combination selected —', 'personailit' ) );

		foreach ( $combinations as $combination ) {
			$options[ $combination['id'] ] = $this->fields->get_combination_option_label( $combination, $combinable_elements );
		}

		woocommerce_wp_checkbox(
			array(
				'id'          => '_personailit_combinations_enabled',
				'name'        => '_personailit_combinations_enabled',
				'label'       => __( 'Enable Combinations', 'personailit' ),
				'description' => __( 'Use combination-specific price, image and stock on the frontend instead of the individual values.', 'personailit' ),
				'value'       => PersoNailit_Combinations::is_enabled( $product_id ) ? 'yes' : 'no',
			)
		);

		echo '<p class="personailit-combination-elements-hint description">';
		esc_html_e( 'Drag the options within each box to reorder them — this is the order used when generating combinations below.', 'personailit' );
		echo '</p>';

		// One box per combinable element, with its values (boxes/colors)
		// rendered as on the frontend. Filled in entirely by JS
		// (products-combinations.js, refreshCombinationElementsPanel())
		// from the Elements tab's live state — including changes not
		// yet saved, and appears/disappears on its own based on the
		// combinable elements present in the form.
		echo '<div class="personailit-combination-elements"></div>';

		echo '<div class="personailit-combinations-toolbar">';

		woocommerce_wp_select(
			array(
				'id'      => '_personailit_default_combination',
				'name'    => '_personailit_default_combination',
				'label'   => __( 'Active Combination', 'personailit' ),
				'options' => $options,
				'value'   => PersoNailit_Combinations::get_default_combination_id( $product_id ),
			)
		);

		echo '<button
			type="button"
			class="button personailit-generate-combinations"
			data-product-id="' . esc_attr( $product_id ) . '"
			data-nonce="' . esc_attr( wp_create_nonce( PersoNailit_Products_Combinations::GENERATE_COMBINATIONS_NONCE_ACTION ) ) . '">';
		esc_html_e( 'Generate Combinations', 'personailit' );
		echo '</button>';

		echo '</div>'; // .personailit-combinations-toolbar

		echo '<div class="personailit-combinations-notice" style="display:none;" role="status"></div>';

		// Marker always present (even with zero combos), so
		// PersoNailit_Products_Combinations_Save::save_combinations()
		// can tell "the tab was never rendered in this POST" apart from
		// "it was rendered and the store owner deliberately deleted
		// every combo" — without this, an empty
		// _personailit_combinations array in the POST would be
		// indistinguishable from the field not existing at all, and
		// deleting ALL combos would never get saved.
		echo '<input type="hidden" name="_personailit_combinations_submitted" value="1" />';

		$this->render_bulk_toolbar();

		$this->render_combinations_list( $product_id, $combinations, $combinable_elements );
	}

	/**
	 * Bulk actions: the action bar over the combos selected via the
	 * checkbox added in render_combination_item() — total count
	 * (updated by JS, refreshBulkToolbarCount()), a quick filter to
	 * check "All" or only the combos for a given combinable element
	 * value ("element:{id}:{id}" options added by JS in
	 * refreshCombinationElementsPanel(), from each combo's
	 * data-values), and the action to apply to the checked ones —
	 * delete, or bulk-set price/sale price/stock/weight/dimensions
	 * (all in JS; for normal fields this just writes into each combo's
	 * existing inputs, saved normally when the product is saved — no
	 * dedicated AJAX for this).
	 *
	 * @return void
	 */
	private function render_bulk_toolbar() {

		echo '<div class="personailit-combinations-bulk-bar">';

		echo '<span class="personailit-combinations-bulk-count">' . esc_html__( '0 combinations', 'personailit' ) . '</span>';

		echo '<select class="personailit-combinations-bulk-filter">';
		echo '<option value="">' . esc_html__( 'Select…', 'personailit' ) . '</option>';
		echo '<option value="all">' . esc_html__( 'All', 'personailit' ) . '</option>';
		// "element:{element}:{value}" options added by JS.
		echo '</select>';

		echo '<select class="personailit-combinations-bulk-action">';
		echo '<option value="">' . esc_html__( 'Select Action', 'personailit' ) . '</option>';
		echo '<option value="delete">' . esc_html__( 'Delete Combinations', 'personailit' ) . '</option>';
		echo '<optgroup label="' . esc_attr__( 'Price', 'personailit' ) . '">';
		echo '<option value="price">' . esc_html__( 'Set Price', 'personailit' ) . '</option>';
		echo '<option value="sale_price">' . esc_html__( 'Set Sale Price', 'personailit' ) . '</option>';
		echo '</optgroup>';
		echo '<optgroup label="' . esc_attr__( 'Manage Stock', 'personailit' ) . '">';

		foreach ( $this->fields->get_combination_stock_status_options() as $value => $label ) {
			echo '<option value="stock:' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}

		echo '</optgroup>';
		echo '<optgroup label="' . esc_attr__( 'Shipping, Weight & Dimensions', 'personailit' ) . '">';
		echo '<option value="weight">' . esc_html__( 'Weight', 'personailit' ) . '</option>';
		echo '<option value="dimensions:length">' . esc_html__( 'Length', 'personailit' ) . '</option>';
		echo '<option value="dimensions:width">' . esc_html__( 'Width', 'personailit' ) . '</option>';
		echo '<option value="dimensions:height">' . esc_html__( 'Height', 'personailit' ) . '</option>';
		echo '</optgroup>';
		echo '</select>';

		echo '<button type="button" class="button personailit-combinations-bulk-apply">' . esc_html__( 'Apply', 'personailit' ) . '</button>';

		echo '</div>'; // .personailit-combinations-bulk-bar
	}

	/**
	 * List of already-generated combos, one rectangle per combo (drag
	 * handle, collapsed preview, arrow/click to open the edit panel,
	 * delete button). The edit panel itself (reference, image, price,
	 * sale price, stock, weight, dimensions) is delegated to
	 * PersoNailit_Products_Combinations_Fields::render_combination_edit_fields().
	 *
	 * @param int   $product_id          Product ID.
	 * @param array $combinations        List of combos (get_product_combinations()).
	 * @param array $combinable_elements Product's combinable elements (to render the swatches).
	 * @return void
	 */
	private function render_combinations_list( $product_id, array $combinations, array $combinable_elements ) {

		echo '<div class="personailit-combinations-list">';

		echo '<p class="personailit-combinations-empty description"' . ( empty( $combinations ) ? '' : ' style="display:none;"' ) . '>';
		esc_html_e( 'No combinations generated yet. Use "Generate Combinations" above.', 'personailit' );
		echo '</p>';

		foreach ( $combinations as $combination ) {
			$this->render_combination_item( $combination, $combinable_elements );
		}

		echo '</div>';
	}

	/**
	 * One combo rectangle in the list.
	 *
	 * @param array $combination         Combo (format from PersoNailit_Combinations::sanitize_combination()).
	 * @param array $combinable_elements Product's combinable elements, in the order to show the swatches.
	 * @return void
	 */
	public function render_combination_item( array $combination, array $combinable_elements ) {

		$is_unconfigured = '' === $combination['price'] || ! $combination['image_id'];

		$classes = 'personailit-combination-item' . ( $is_unconfigured ? ' is-unconfigured' : '' );

		echo '<div class="' . esc_attr( $classes ) . '" data-combination-id="' . esc_attr( $combination['id'] ) . '" data-values="' . esc_attr( wp_json_encode( $combination['values'] ) ) . '">';

		// This combo's selection checkbox, for the bulk action bar.
		// Needs to be on the closed row (outside
		// .personailit-combination-body), so its click needs
		// event.stopPropagation() in JS to avoid opening/closing the
		// summary.
		echo '<label class="personailit-combination-select-wrap">';
		echo '<input type="checkbox" class="personailit-combination-select" aria-label="' . esc_attr__( 'Select combination', 'personailit' ) . '" />';
		echo '</label>';

		echo '<span class="personailit-combination-drag-handle" title="' . esc_attr__( 'Drag to reorder', 'personailit' ) . '" aria-hidden="true">&#8942;&#8942;</span>';

		echo '<button type="button" class="personailit-combination-summary" aria-expanded="false">';

		echo '<span class="personailit-combination-swatches">';

		foreach ( $combinable_elements as $element ) {

			$value_id = isset( $combination['values'][ $element['id'] ] ) ? $combination['values'][ $element['id'] ] : '';

			$this->fields->render_combination_value_swatch( $element, $value_id );
		}

		echo '</span>';

		echo '<span class="personailit-combination-info">';

		echo '<span class="personailit-combination-reference">' . esc_html( $this->fields->get_combination_option_label( $combination, $combinable_elements ) ) . '</span>';

		if ( $is_unconfigured ) {
			echo '<span class="personailit-combination-status is-unconfigured">' . esc_html__( 'Needs setup', 'personailit' ) . '</span>';
		} else {
			echo '<span class="personailit-combination-status">' . wp_kses_post( $this->fields->get_combination_price_html( $combination ) ) . '</span>';
		}

		echo '</span>'; // .personailit-combination-info

		echo '<svg class="personailit-combination-arrow" viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">';
		echo '<path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
		echo '</svg>';

		echo '</button>'; // .personailit-combination-summary

		echo '<button
			type="button"
			class="personailit-combination-delete"
			data-confirm="' . esc_attr__( 'Delete this combination? This cannot be undone.', 'personailit' ) . '"
			title="' . esc_attr__( 'Delete combination', 'personailit' ) . '"
			aria-label="' . esc_attr__( 'Delete combination', 'personailit' ) . '">';
		echo '<span aria-hidden="true">&times;</span>';
		echo '</button>';

		// Reference, image, price, sale price, stock status, weight and
		// dimensions of this combo.
		echo '<div class="personailit-combination-body" style="display:none;">';
		$this->fields->render_combination_edit_fields( $combination );
		echo '</div>';

		echo '</div>'; // .personailit-combination-item
	}
}
