<?php
/**
 * Color element — admin rendering (product editor repeater).
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the "color" element's fields in the product editor: the
 * color row repeater (name, color picker, image, price, sale price,
 * stock, weight, dimensions), and the "Active color" in the header.
 *
 * Extracted from PersoNailit_Element_Color (see that file for the
 * reasoning behind the split). Receives the owning instance in the
 * constructor to call back get_type()/get_fields()/get_default_settings()
 * — the only data shared with the other collaborators.
 */
class PersoNailit_Element_Color_Admin {

	/**
	 * @var PersoNailit_Element_Color
	 */
	private $element;

	/**
	 * @param PersoNailit_Element_Color $element Owning instance of this collaborator.
	 */
	public function __construct( $element ) {
		$this->element = $element;
	}

	/**
	 * Renders the config fields in the admin: "Required" (via the
	 * renderer) and, after it, the color list's own repeater.
	 *
	 * @param PersoNailit_Field_Renderer $renderer Renderer instance.
	 * @param int|string                 $index    Element's index in the form.
	 * @param array                      $values   Values already saved.
	 * @return void
	 */
	public function render( $renderer, $index, $values = array() ) {

		foreach ( $this->element->get_fields( $index ) as $field ) {
			$renderer->render( $field, $values );
		}

		$colors                   = isset( $values['colors'] ) && is_array( $values['colors'] ) ? $values['colors'] : array();
		$price_and_image_disabled = $this->is_price_and_image_disabled();

		echo '<div class="personailit-color-admin" data-index="' . esc_attr( $index ) . '">';
		echo '<p class="personailit-color-admin-label">' . esc_html__( 'Color Options', 'personailit' ) . '</p>';

		// "Advanced" panel (show/hide title, custom title, description)
		// — shared with Box, see PersoNailit_Element_Instance_Settings.
		// No extra callback here: Color has no advanced field of its
		// own, for now.
		PersoNailit_Element_Instance_Settings::render_panel( $renderer, $index, $values, $this->element->get_type() );

		echo '<p class="personailit-color-admin-hint description">' . esc_html__( 'Drag rows to reorder. Use the "Active color" select next to the Type field to pick the color that appears already selected on the product page.', 'personailit' ) . '</p>';

		// While the product has active Combinations, the chosen combo
		// drives the price and image shown to the customer, so the
		// individual fields here become read-only, with a note
		// explaining why — so the store owner doesn't go looking for a
		// bug when editing one of them does nothing.
		if ( $price_and_image_disabled ) {
			echo '<p class="personailit-color-admin-note description">' . esc_html__( 'This product has active combinations, so each color\'s own price and image are locked here. Set them per combination on the Combinations tab instead.', 'personailit' ) . '</p>';
		}

		// The "personailit-choice-*" classes below are the shared admin
		// markup contract for choice elements (see
		// includes/elements/class-element-choice-interface.php): core
		// admin JS (products-combinations.js) reads ONLY those, so it never
		// needs to know this element exists. The "personailit-color-*"
		// classes stay for this element's own admin.js/CSS.
		echo '<div class="personailit-color-rows personailit-choice-rows" data-choice-fallback-label="' . esc_attr(
			/* translators: %d: color position, used when no name was given. */
			__( 'Color #%d', 'personailit' )
		) . '">';
		foreach ( $colors as $color_index => $color ) {
			$this->render_color_row( $index, $color_index, $color, $price_and_image_disabled );
		}
		echo '</div>';

		echo '<p>';
		echo '<button type="button" class="button personailit-add-color personailit-choice-add">';
		esc_html_e( 'Add Color', 'personailit' );
		echo '</button>';
		echo '</p>';

		// Hidden row used as a template by the JS when adding a new color.
		echo '<div class="personailit-color-row-template" style="display:none;">';
		$defaults    = $this->element->get_default_settings();
		$default_hex = PersoNailit_Settings::resolve_element_default( $this->element->get_type(), 'default_hex', $defaults['default_hex'] );

		$this->render_color_row(
			$index,
			'__COLOR_INDEX__',
			array(
				'id'           => '',
				'label'        => '',
				'hex'          => $default_hex,
				'image_id'     => 0,
				'price'        => '',
				'reference'    => '',
				'sale_price'   => '',
				'stock_status' => 'instock',
				'weight'       => '',
				'dimensions'   => array(
					'length' => '',
					'width'  => '',
					'height' => '',
				),
			),
			$price_and_image_disabled
		);
		echo '</div>';

		echo '</div>';
	}

	/**
	 * True when this product has active Combinations (tab on + at
	 * least one combo generated — see
	 * PersoNailit_Combinations::is_active_for_product()), in which case
	 * each color's individual price and image stop being the source of
	 * truth and should show as disabled in the admin.
	 *
	 * Reads the current product from `global $post`, the same way
	 * render_frontend() reads `global $product` — this method is only
	 * called from the product edit screen (never from "Element
	 * Settings", where there's no specific product), so a missing
	 * $post or one with no ID simply results in "don't disable
	 * anything", rather than breaking.
	 *
	 * @return bool
	 */
	private function is_price_and_image_disabled() {

		global $post;

		$product_id = ( $post && ! empty( $post->ID ) ) ? $post->ID : 0;

		return $product_id && PersoNailit_Combinations::is_active_for_product( $product_id );
	}

	/**
	 * Renders the "Active color" select next to the "Type" field, in
	 * the element's header. It's the single source of truth for the
	 * default active color — it writes directly to "default_color",
	 * the same field PersoNailit_Element_Color_Sanitizer::sanitize()
	 * already expects.
	 *
	 * @param int|string $index  Element's index in the form.
	 * @param array      $values Values already saved (the element's settings).
	 * @return void
	 */
	public function render_header_extra( $index, $values = array() ) {

		$colors        = isset( $values['colors'] ) && is_array( $values['colors'] ) ? $values['colors'] : array();
		$default_color = isset( $values['default_color'] ) ? $values['default_color'] : '';

		echo '<span class="personailit-active-color-field">';
		echo '<label for="_personailit_active_color_' . esc_attr( $index ) . '">' . esc_html__( 'Active color', 'personailit' ) . '</label>';
		echo '<select id="_personailit_active_color_' . esc_attr( $index ) . '" class="personailit-active-color-select" name="_personailit_elements[' . esc_attr( $index ) . '][default_color]">';
		echo '<option value="">' . esc_html__( 'None', 'personailit' ) . '</option>';

		foreach ( $colors as $color_index => $color ) {

			$label = ! empty( $color['label'] )
				? $color['label']
				/* translators: %d: color position, used when no name was given. */
				: sprintf( __( 'Color #%d', 'personailit' ), $color_index + 1 );

			echo '<option value="' . esc_attr( $color_index ) . '"';
			selected( $default_color, isset( $color['id'] ) ? $color['id'] : '' );
			echo '>' . esc_html( $label ) . '</option>';
		}

		echo '</select>';
		echo '</span>';
	}

	/**
	 * Renders one row of the color repeater.
	 *
	 * @param int|string $index       Element's index in the form.
	 * @param int|string $color_index Color's index within the element.
	 * @param array      $color       Color data: id, label, hex, image_id.
	 * @param bool       $price_and_image_disabled When true, the price
	 *                                and image fields become `disabled`
	 *                                (the active combo now drives them)
	 *                                instead of editable.
	 * @return void
	 */
	private function render_color_row( $index, $color_index, $color, $price_and_image_disabled = false ) {

		$name_base = '_personailit_elements[' . $index . '][colors][' . $color_index . ']';
		$id_base   = 'personailit_color_' . $index . '_' . $color_index;
		$renderer  = new PersoNailit_Field_Renderer();

		$color_id     = isset( $color['id'] ) ? $color['id'] : '';
		$label        = isset( $color['label'] ) ? $color['label'] : '';
		$hex          = isset( $color['hex'] ) ? $color['hex'] : '#ffffff';
		$image_id     = isset( $color['image_id'] ) ? (int) $color['image_id'] : 0;
		$image_url    = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		$disabled_attr = $price_and_image_disabled ? ' disabled="disabled"' : '';

		echo '<div class="personailit-color-row personailit-choice-row">';

		echo '<span class="personailit-color-drag-handle" title="' . esc_attr__( 'Drag to reorder', 'personailit' ) . '" aria-hidden="true">&#8942;&#8942;</span>';

		// The summary row is no longer a <button> — it now has its own
		// form controls (name, color, quick image), and a <button>
		// can't reliably contain other interactive controls. Opening/
		// closing the body now lives only in the dedicated arrow button
		// (.personailit-color-toggle).
		echo '<div class="personailit-color-summary">';

		echo '<input type="hidden" class="personailit-color-id personailit-choice-id" name="' . esc_attr( $name_base ) . '[color_id]" value="' . esc_attr( $color_id ) . '" />';

		echo '<input type="text" class="personailit-color-label personailit-choice-label" name="' . esc_attr( $name_base ) . '[label]" value="' . esc_attr( $label ) . '" placeholder="' . esc_attr__( 'Color name', 'personailit' ) . '" />';

		// The dot is no longer decorative — it's the hex field itself,
		// initialized as a wp-color-picker (admin.js). The WordPress
		// widget already renders its own clickable button/swatch that
		// opens the palette right there, no extra JS needed for
		// "open the picker without expanding the row".
		echo '<input type="text" class="personailit-color-hex-picker personailit-choice-swatch-color" name="' . esc_attr( $name_base ) . '[hex]" value="' . esc_attr( $hex ) . '" />';

		// Image shortcut in the closed row — same hidden input/value as
		// the "full" field in the body (see below); only the preview
		// and button are duplicated, kept in sync by JS.
		echo '<span class="personailit-color-image-picker personailit-color-image-picker-summary' . ( $price_and_image_disabled ? ' is-disabled' : '' ) . '">';
		echo '<img class="personailit-color-image-preview personailit-color-image-preview-summary" src="' . esc_url( $image_url ) . '" style="' . ( $image_url ? '' : 'display:none;' ) . '" title="' . esc_attr__( 'Click to remove image', 'personailit' ) . '" />';
		echo '<button type="button" class="button personailit-color-select-image personailit-color-select-image-summary" style="' . ( $image_url ? 'display:none;' : '' ) . '" title="' . esc_attr__( 'Select image', 'personailit' ) . '" aria-label="' . esc_attr__( 'Select image', 'personailit' ) . '"' . $disabled_attr . '>';
		echo '<span class="dashicons dashicons-upload" aria-hidden="true"></span>';
		echo '</button>';
		echo '</span>';

		echo '<button type="button" class="personailit-color-toggle" aria-expanded="false" aria-label="' . esc_attr__( 'Show more options', 'personailit' ) . '">';
		echo '<svg class="personailit-color-arrow" viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">';
		echo '<path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
		echo '</svg>';
		echo '</button>';

		echo '</div>'; // .personailit-color-summary

		echo '<button type="button" class="personailit-remove-color personailit-choice-remove" title="' . esc_attr__( 'Remove color', 'personailit' ) . '" aria-label="' . esc_attr__( 'Remove color', 'personailit' ) . '">';
		echo '<span aria-hidden="true">&times;</span>';
		echo '</button>';

		// Body with the same set of fields as the combo's edit panel
		// (see render_combination_edit_fields() in
		// class-products-combinations-fields.php) — reference, full
		// image field, price, sale price, stock status, weight and
		// dimensions.
		echo '<div class="personailit-color-body" style="display:none;">';

		$renderer->render(
			array(
				'type'              => 'text',
				'id'                => $id_base . '_reference',
				'name'              => $name_base . '[reference]',
				'label'             => __( 'Reference', 'personailit' ),
				'wrapper_class'     => 'personailit-field-reference',
				'custom_attributes' => $price_and_image_disabled ? array( 'disabled' => 'disabled' ) : array(),
			),
			$color
		);

		$this->render_color_image_field( $color, $name_base, $id_base, $price_and_image_disabled );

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
				'custom_attributes' => $price_and_image_disabled
					? array(
						'step'     => '0.01',
						'min'      => '0',
						'disabled' => 'disabled',
					)
					: array(
						'step' => '0.01',
						'min'  => '0',
					),
			),
			$color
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
				'custom_attributes' => $price_and_image_disabled
					? array(
						'step'     => '0.01',
						'min'      => '0',
						'disabled' => 'disabled',
					)
					: array(
						'step' => '0.01',
						'min'  => '0',
					),
			),
			$color
		);

		$renderer->render(
			array(
				'type'     => 'select',
				'id'       => $id_base . '_stock_status',
				'name'     => $name_base . '[stock_status]',
				'label'    => __( 'Stock status', 'personailit' ),
				'options'  => $this->get_stock_status_options(),
				'disabled' => $price_and_image_disabled,
			),
			$color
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
				'custom_attributes' => $price_and_image_disabled
					? array(
						'step'     => '0.01',
						'min'      => '0',
						'disabled' => 'disabled',
					)
					: array(
						'step' => '0.01',
						'min'  => '0',
					),
			),
			$color
		);

		$this->render_color_dimensions_fields( $color, $name_base, $id_base, $price_and_image_disabled );

		echo '</div>'; // .personailit-color-body

		echo '</div>'; // .personailit-color-row
	}

	/**
	 * "Full" image field (label + preview + button), inside the body —
	 * same spirit as
	 * PersoNailit_Products_Combinations_Fields::render_combination_image_field(),
	 * but sharing the SAME hidden input as the summary's shortcut
	 * (there's only one real value; admin.js keeps the two previews in
	 * sync).
	 *
	 * @param array  $color                     Color data.
	 * @param string $name_base                 Name prefix.
	 * @param string $id_base                   Id prefix.
	 * @param bool   $price_and_image_disabled  Lock when Combinations is active.
	 * @return void
	 */
	private function render_color_image_field( $color, $name_base, $id_base, $price_and_image_disabled ) {

		$image_id      = isset( $color['image_id'] ) ? (int) $color['image_id'] : 0;
		$image_url     = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		$disabled_attr = $price_and_image_disabled ? ' disabled="disabled"' : '';

		echo '<p class="form-field personailit-color-image-field">';
		echo '<label for="' . esc_attr( $id_base . '_image' ) . '">' . esc_html__( 'Image', 'personailit' ) . '</label>';

		echo '<span class="personailit-color-image-picker' . ( $price_and_image_disabled ? ' is-disabled' : '' ) . '">';

		// The image_id hidden input is NEVER disabled — the already-
		// saved value still travels in the POST even with the preview
		// and button disabled (see
		// PersoNailit_Combinations::is_active_for_product()).
		echo '<input type="hidden" id="' . esc_attr( $id_base . '_image' ) . '" class="personailit-color-image-id" name="' . esc_attr( $name_base ) . '[image_id]" value="' . esc_attr( $image_id ) . '" />';
		echo '<span class="personailit-image-preview-wrap">';
		echo '<img class="personailit-color-image-preview" src="' . esc_url( $image_url ) . '" style="' . ( $image_url ? '' : 'display:none;' ) . '" title="' . esc_attr__( 'Click to remove image', 'personailit' ) . '" />';
		echo '<span class="personailit-image-remove-hint" aria-hidden="true">' . esc_html__( 'Remove image', 'personailit' ) . '</span>';
		echo '</span>';
		echo '<button type="button" class="button personailit-color-select-image" style="' . ( $image_url ? 'display:none;' : '' ) . '" title="' . esc_attr__( 'Select image', 'personailit' ) . '" aria-label="' . esc_attr__( 'Select image', 'personailit' ) . '"' . $disabled_attr . '>';
		echo '<span class="dashicons dashicons-upload" aria-hidden="true"></span>';
		echo '</button>';

		echo '</span>';
		echo '</p>';
	}

	/**
	 * Map of stock status => label — same set/order as
	 * PersoNailit_Combinations::STOCK_STATUSES.
	 *
	 * @return array
	 */
	private function get_stock_status_options() {

		return array(
			'instock'     => __( 'In stock', 'personailit' ),
			'outofstock'  => __( 'Out of stock', 'personailit' ),
			'onbackorder' => __( 'On backorder', 'personailit' ),
		);
	}

	/**
	 * Dimension fields (length/width/height) — same pattern as
	 * PersoNailit_Products_Combinations_Fields::render_combination_dimensions_fields().
	 *
	 * @param array  $color                    Color data.
	 * @param string $name_base                Name prefix.
	 * @param string $id_base                  Id prefix.
	 * @param bool   $price_and_image_disabled Lock when Combinations is active.
	 * @return void
	 */
	private function render_color_dimensions_fields( $color, $name_base, $id_base, $price_and_image_disabled ) {

		$dimensions_in = isset( $color['dimensions'] ) && is_array( $color['dimensions'] ) ? $color['dimensions'] : array();
		$dimensions    = array(
			'length' => isset( $dimensions_in['length'] ) ? $dimensions_in['length'] : '',
			'width'  => isset( $dimensions_in['width'] ) ? $dimensions_in['width'] : '',
			'height' => isset( $dimensions_in['height'] ) ? $dimensions_in['height'] : '',
		);
		$unit          = get_option( 'woocommerce_dimension_unit' );
		$disabled_attr = $price_and_image_disabled ? ' disabled="disabled"' : '';

		echo '<p class="form-field personailit-color-dimensions-field">';

		echo '<label>' . esc_html(
			sprintf(
				/* translators: %s: dimension unit (cm, in, ...). */
				__( 'Dimensions (%s)', 'personailit' ),
				$unit
			)
		) . '</label>';

		echo '<span class="personailit-color-dimensions-inputs">';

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
				class="personailit-color-dimension"
				name="' . esc_attr( $name_base ) . '[dimensions][' . esc_attr( $key ) . ']"
				value="' . esc_attr( $dimensions[ $key ] ) . '"
				placeholder="' . esc_attr( $placeholder ) . '"' . $disabled_attr . ' />';
		}

		echo '</span>';
		echo '</p>';
	}
}
