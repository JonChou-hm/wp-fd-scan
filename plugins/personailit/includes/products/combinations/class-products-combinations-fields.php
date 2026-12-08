<?php
/**
 * Product "Combinations" tab — per-combination field rendering and
 * small display helpers.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything related to the CONTENT of ONE combo: the edit fields
 * (reference, image, price, sale price, stock, weight, dimensions —
 * Step 7), a combinable element value's swatch inside the collapsed
 * preview (Step 6), and the small display helpers (formatted price,
 * combo name).
 *
 * Extracted from PersoNailit_Products_Combinations (see that file for
 * the reasoning behind the split). Doesn't depend on any other
 * collaborator — it's the "base" that
 * PersoNailit_Products_Combinations_List and
 * PersoNailit_Products_Combinations_Ajax use to render each combo.
 */
class PersoNailit_Products_Combinations_Fields {

	/**
	 * Step 7: edit panel for ONE combo — reference, image, price, sale
	 * price, stock status, weight and dimensions. Reuses the same
	 * PersoNailit_Field_Renderer used by the elements' fields (Step 1),
	 * with a "name" indexed by the combo's STABLE id (instead of a
	 * numeric position) — since the id never changes when reordering,
	 * the hidden "order" field below is the only thing the JS needs to
	 * update when the store owner drags a combo to another position
	 * (see .personailit-combination-order-field in
	 * products-combinations.js).
	 *
	 * @param array $combination Combo (format from PersoNailit_Combinations::sanitize_combination()).
	 * @return void
	 */
	public function render_combination_edit_fields( array $combination ) {

		$name_base = '_personailit_combinations[' . $combination['id'] . ']';
		$id_base   = 'personailit_combination_' . $combination['id'];
		$renderer  = new PersoNailit_Field_Renderer();

		echo '<div class="personailit-combination-fields">';

		echo '<input type="hidden" class="personailit-combination-order-field" name="' . esc_attr( $name_base ) . '[order]" value="' . esc_attr( $combination['order'] ) . '" />';

		$renderer->render(
			array(
				'type'          => 'text',
				'id'            => $id_base . '_reference',
				'name'          => $name_base . '[reference]',
				'label'         => __( 'Reference', 'personailit' ),
				'wrapper_class' => 'personailit-field-reference',
			),
			$combination
		);

		$this->render_combination_image_field( $combination, $name_base, $id_base );

		$renderer->render(
			array(
				'type'              => 'number',
				'id'                => $id_base . '_price',
				'name'              => $name_base . '[price]',
				'label'             => sprintf(
					/* translators: %s: currency symbol. */
					__( 'Price (%s)', 'personailit' ),
					get_woocommerce_currency_symbol()
				),
				'wrapper_class'     => 'personailit-field-price',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
			),
			$combination
		);

		$renderer->render(
			array(
				'type'              => 'number',
				'id'                => $id_base . '_sale_price',
				'name'              => $name_base . '[sale_price]',
				'label'             => sprintf(
					/* translators: %s: currency symbol. */
					__( 'Sale Price (%s)', 'personailit' ),
					get_woocommerce_currency_symbol()
				),
				'wrapper_class'     => 'personailit-field-sale-price',
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
			),
			$combination
		);

		$renderer->render(
			array(
				'type'    => 'select',
				'id'      => $id_base . '_stock_status',
				'name'    => $name_base . '[stock_status]',
				'label'   => __( 'Stock status', 'personailit' ),
				'options' => $this->get_combination_stock_status_options(),
			),
			$combination
		);

		$renderer->render(
			array(
				'type'              => 'number',
				'id'                => $id_base . '_weight',
				'name'              => $name_base . '[weight]',
				'label'             => sprintf(
					/* translators: %s: weight unit (kg, lbs, ...). */
					__( 'Weight (%s)', 'personailit' ),
					get_option( 'woocommerce_weight_unit' )
				),
				'custom_attributes' => array(
					'step' => '0.01',
					'min'  => '0',
				),
			),
			$combination
		);

		$this->render_combination_dimensions_fields( $combination, $name_base, $id_base );

		echo '</div>'; // .personailit-combination-fields
	}

	/**
	 * Map of stock status => label, in the same order/set as
	 * PersoNailit_Combinations::STOCK_STATUSES.
	 *
	 * @return array
	 */
	public function get_combination_stock_status_options() {

		return array(
			'instock'     => __( 'In stock', 'personailit' ),
			'outofstock'  => __( 'Out of stock', 'personailit' ),
			'onbackorder' => __( 'On backorder', 'personailit' ),
		);
	}

	/**
	 * Combo image field (image_id) — media picker in the same spirit as
	 * the one used by the "box" element
	 * (includes/elements/box/class/class-element-box-admin.php), here
	 * with its own classes (personailit-combination-image-*) because
	 * the logic to open the media library lives in
	 * products-combinations.js, not in box/admin.js.
	 *
	 * @param array  $combination Combo.
	 * @param string $name_base   "_personailit_combinations[id]" prefix, ready to append "[image_id]".
	 * @param string $id_base     Prefix used to generate unique field ids.
	 * @return void
	 */
	private function render_combination_image_field( array $combination, $name_base, $id_base ) {

		$image_id  = $combination['image_id'];
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';

		echo '<p class="form-field personailit-combination-image-field">';

		echo '<label for="' . esc_attr( $id_base . '_image' ) . '">' . esc_html__( 'Image', 'personailit' ) . '</label>';

		echo '<span class="personailit-combination-image-picker">';

		echo '<input type="hidden" id="' . esc_attr( $id_base . '_image' ) . '" class="personailit-combination-image-id" name="' . esc_attr( $name_base ) . '[image_id]" value="' . esc_attr( $image_id ) . '" />';

		echo '<span class="personailit-image-preview-wrap">';
		echo '<img class="personailit-combination-image-preview" src="' . esc_url( $image_url ) . '" style="' . ( $image_url ? '' : 'display:none;' ) . '" title="' . esc_attr__( 'Click to remove image', 'personailit' ) . '" alt="" />';
		echo '<span class="personailit-image-remove-hint" aria-hidden="true">' . esc_html__( 'Remove image', 'personailit' ) . '</span>';
		echo '</span>';

		echo '<button type="button" class="button personailit-combination-select-image" style="' . ( $image_url ? 'display:none;' : '' ) . '" title="' . esc_attr__( 'Select image', 'personailit' ) . '" aria-label="' . esc_attr__( 'Select image', 'personailit' ) . '">';
		echo '<span class="dashicons dashicons-upload" aria-hidden="true"></span>';
		echo '</button>';

		echo '</span>';

		echo '</p>';
	}

	/**
	 * Combo dimension fields (length/width/height) — all three together
	 * on the same line, just as WooCommerce does on its own product
	 * dimension fields.
	 *
	 * @param array  $combination Combo.
	 * @param string $name_base   "_personailit_combinations[id]" prefix, ready to append "[dimensions][...]".
	 * @param string $id_base     Prefix used to generate unique field ids.
	 * @return void
	 */
	private function render_combination_dimensions_fields( array $combination, $name_base, $id_base ) {

		$dimensions = $combination['dimensions'];
		$unit       = get_option( 'woocommerce_dimension_unit' );

		echo '<p class="form-field personailit-combination-dimensions-field">';

		echo '<label>' . esc_html(
			sprintf(
				/* translators: %s: dimension unit (cm, in, ...). */
				__( 'Dimensions (%s)', 'personailit' ),
				$unit
			)
		) . '</label>';

		echo '<span class="personailit-combination-dimensions-inputs">';

		$rows = array(
			'length' => __( 'Length', 'personailit' ),
			'width'  => __( 'Width', 'personailit' ),
			'height' => __( 'Height', 'personailit' ),
		);

		foreach ( $rows as $key => $placeholder ) {

			echo '<input
				type="number"
				step="0.01"
				min="0"
				id="' . esc_attr( $id_base . '_dimensions_' . $key ) . '"
				class="personailit-combination-dimension"
				name="' . esc_attr( $name_base ) . '[dimensions][' . esc_attr( $key ) . ']"
				value="' . esc_attr( $dimensions[ $key ] ) . '"
				placeholder="' . esc_attr( $placeholder ) . '" />';
		}

		echo '</span>';

		echo '</p>';
	}

	/**
	 * ONE option (box/color/any choice element) of a combinable element,
	 * in the normalized format of
	 * PersoNailit_Element_Choice_Interface::get_choice_values() — used by
	 * render_combination_value_swatch() to know how to draw it.
	 *
	 * @param array  $element  Combinable element (format from PersoNailit_Elements::get_product_elements()).
	 * @param string $value_id Id of the option to look for.
	 * @return array|null Option found, or null if it doesn't exist/isn't a choice element.
	 */
	public function find_combination_value_row( array $element, $value_id ) {

		return PersoNailit_Combinations::get_choice_value( $element, $value_id );
	}

	/**
	 * Label to show for ONE option of a combinable element: the saved
	 * label, if it exists; otherwise the element's own fallback name
	 * based on the option's position ("Box #1", "Color #1"...) — never
	 * the internally generated technical $value_id (e.g.
	 * "pc_67b3f2a1c4e9d8"), which tells the store owner nothing about
	 * which option it is.
	 *
	 * Used both in the combo's automatic name
	 * (get_combination_option_label()) and in each option's swatch
	 * (render_combination_value_swatch()) — a single point, so the two
	 * can never disagree about what to show when an "image only" box
	 * has no name.
	 *
	 * @param array  $element  Combinable element.
	 * @param string $value_id Id of the option to look for.
	 * @return string
	 */
	public function get_value_label( array $element, $value_id ) {

		$value = PersoNailit_Combinations::get_choice_value( $element, $value_id );

		if ( ! $value ) {
			return $value_id;
		}

		return '' !== $value['label'] ? $value['label'] : $value['fallback_label'];
	}

	/**
	 * Renders the swatch for ONE option inside a combo's collapsed
	 * preview — same visual spirit as the swatch used in Step 4
	 * (personailit-combo-swatch), here rendered server-side from the
	 * element's already-saved data.
	 *
	 * Drawn from the option's swatch KIND (color / image / text, see
	 * PersoNailit_Element_Choice_Interface), never from the element's
	 * type — so a new choice element is drawn correctly with no change
	 * here. The "-{type}" class is kept only as a styling hook.
	 *
	 * @param array  $element  Combinable element (format from PersoNailit_Elements::get_product_elements()).
	 * @param string $value_id Id of the option chosen in this combo for this element.
	 * @return void
	 */
	public function render_combination_value_swatch( array $element, $value_id ) {

		$type = isset( $element['type'] ) ? $element['type'] : '';

		if ( '' === $type ) {
			return;
		}

		$value   = PersoNailit_Combinations::get_choice_value( $element, $value_id );
		$label   = $this->get_value_label( $element, $value_id );
		$swatch  = $value ? $value['swatch'] : $this->get_missing_value_swatch( $element );
		$kind    = isset( $swatch['kind'] ) ? $swatch['kind'] : PersoNailit_Element_Choice_Interface::SWATCH_TEXT;
		$classes = 'personailit-combo-swatch personailit-combo-swatch-' . $type . ' personailit-combo-swatch--' . $kind;

		if ( PersoNailit_Element_Choice_Interface::SWATCH_COLOR === $kind ) {

			$hex = ! empty( $swatch['value'] ) ? $swatch['value'] : '#ffffff';

			echo '<span class="' . esc_attr( $classes ) . '" style="background-color:' . esc_attr( $hex ) . ';" title="' . esc_attr( $label ) . '">';
			echo '<span class="personailit-combo-swatch-text">' . esc_html( $label ) . '</span>';
			echo '</span>';

			return;
		}

		if ( PersoNailit_Element_Choice_Interface::SWATCH_IMAGE === $kind && ! empty( $swatch['image_id'] ) ) {

			echo '<span class="' . esc_attr( $classes ) . ' has-image" title="' . esc_attr( $label ) . '">';
			echo wp_get_attachment_image( absint( $swatch['image_id'] ), array( 36, 36 ) );
			echo '</span>';

			return;
		}

		echo '<span class="' . esc_attr( $classes ) . '" title="' . esc_attr( $label ) . '">';
		echo '<span class="personailit-combo-swatch-text">' . esc_html( $label ) . '</span>';
		echo '</span>';
	}

	/**
	 * Swatch for an option that no longer exists (e.g. deleted from the
	 * element after the combo was generated): drawn the same KIND as the
	 * element's other options (a blank color dot for a color-like
	 * element, its name for the rest), with no color/image of its own.
	 *
	 * @param array $element Combinable element.
	 * @return array Swatch descriptor (see PersoNailit_Element_Choice_Interface).
	 */
	private function get_missing_value_swatch( array $element ) {

		$values = PersoNailit_Combinations::get_choice_values( $element );
		$kind   = ! empty( $values[0]['swatch']['kind'] ) ? $values[0]['swatch']['kind'] : PersoNailit_Element_Choice_Interface::SWATCH_TEXT;

		return array( 'kind' => $kind );
	}

	/**
	 * Price HTML to show in the collapsed preview of an already
	 * configured combo (with the sale price highlighted, the way
	 * WooCommerce usually shows it). Only called when the combo HAS a
	 * price set — otherwise the "Needs setup" badge is shown instead.
	 *
	 * @param array $combination Combo.
	 * @return string
	 */
	public function get_combination_price_html( array $combination ) {

		if ( '' !== $combination['sale_price'] && (float) $combination['sale_price'] < (float) $combination['price'] ) {
			return '<del>' . wc_price( $combination['price'] ) . '</del> <ins>' . wc_price( $combination['sale_price'] ) . '</ins>';
		}

		return wc_price( $combination['price'] );
	}

	/**
	 * Name to display for a combo — both in each combo's collapsed
	 * summary (render_combination_item(), in
	 * PersoNailit_Products_Combinations_List) and in the "Active combo"
	 * dropdown. Uses the reference if the store owner has already set
	 * one; otherwise joins the LABELS of the values chosen in this
	 * combo (e.g. "Red · Large"), in the same order as the combinable
	 * elements — unlike a technical id (e.g. "combo_sdjfiwens2"), this
	 * name doesn't change when reordering combos (the id is still the
	 * real key, it just stopped being shown to the store owner) and
	 * already tells you what the combo is on its own, without having
	 * to open it. Only falls back to the id itself in the (rare) case
	 * where no combinable element has a valid value saved in this
	 * combo — just so an option in the list is never shown blank.
	 *
	 * @param array $combination         Combo (format from PersoNailit_Combinations::sanitize_combination()).
	 * @param array $combinable_elements Product's combinable elements, in the same order to use in the name.
	 * @return string
	 */
	public function get_combination_option_label( array $combination, array $combinable_elements ) {

		if ( '' !== $combination['reference'] ) {
			return $combination['reference'];
		}

		$labels = array();

		foreach ( $combinable_elements as $element ) {

			$value_id = isset( $combination['values'][ $element['id'] ] ) ? $combination['values'][ $element['id'] ] : '';

			if ( '' === $value_id ) {
				continue;
			}

			$labels[] = $this->get_value_label( $element, $value_id );
		}

		return $labels ? implode( ' · ', $labels ) : $combination['id'];
	}
}
