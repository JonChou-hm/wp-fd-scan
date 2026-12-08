<?php
/**
 * Box element — admin rendering (product editor repeater).
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the "box" element's fields in the product editor: the box
 * row repeater (name, box image, product image, price, sale price,
 * stock, weight, dimensions), and the "Active box" in the header.
 *
 * Extracted from PersoNailit_Element_Box (see that file for the
 * reasoning behind the split). Receives the owning instance in the
 * constructor to call back get_type()/get_fields() — the only data
 * shared with the other collaborators.
 */
class PersoNailit_Element_Box_Admin {

	/**
	 * @var PersoNailit_Element_Box
	 */
	private $element;

	/**
	 * @param PersoNailit_Element_Box $element Owning instance of this collaborator.
	 */
	public function __construct( $element ) {
		$this->element = $element;
	}

	/**
	 * Renders the "Active box" select next to the "Type" field, in the
	 * element's header. It's the single source of truth for the
	 * default active box — it writes directly to "default_box", the
	 * same field PersoNailit_Element_Box_Sanitizer::sanitize() already
	 * expects (Step 5).
	 *
	 * @param int|string $index  Element's index in the form.
	 * @param array      $values Values already saved (the element's settings).
	 * @return void
	 */
	public function render_header_extra( $index, $values = array() ) {

		$boxes       = isset( $values['boxes'] ) && is_array( $values['boxes'] ) ? $values['boxes'] : array();
		$default_box = isset( $values['default_box'] ) ? $values['default_box'] : '';

		echo '<span class="personailit-active-box-field">';
		echo '<label for="_personailit_active_box_' . esc_attr( $index ) . '">' . esc_html__( 'Active box', 'personailit' ) . '</label>';
		echo '<select id="_personailit_active_box_' . esc_attr( $index ) . '" class="personailit-active-box-select" name="_personailit_elements[' . esc_attr( $index ) . '][default_box]">';
		echo '<option value="">' . esc_html__( 'None', 'personailit' ) . '</option>';

		foreach ( $boxes as $box_index => $box ) {

			$label = ! empty( $box['label'] )
				? $box['label']
				/* translators: %d: box position, used when no name was given. */
				: sprintf( __( 'Box #%d', 'personailit' ), $box_index + 1 );

			echo '<option value="' . esc_attr( $box_index ) . '"';
			selected( $default_box, isset( $box['id'] ) ? $box['id'] : '' );
			echo '>' . esc_html( $label ) . '</option>';
		}

		echo '</select>';
		echo '</span>';
	}

	/**
	 * Renders the config fields in the admin: "Required" (via the
	 * renderer) and, after it, the box list's own repeater.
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

		$boxes                    = isset( $values['boxes'] ) && is_array( $values['boxes'] ) ? $values['boxes'] : array();
		$price_and_image_disabled = $this->is_price_and_image_disabled();

		echo '<div class="personailit-box-admin" data-index="' . esc_attr( $index ) . '">';
		echo '<p class="personailit-box-admin-label">' . esc_html__( 'Box Options', 'personailit' ) . '</p>';

		// "Advanced" panel — the 3 common fields (title/description, see
		// PersoNailit_Element_Instance_Settings) plus the 2 fields that
		// are Box's own (size, highlighted price), added via a callback
		// in render_advanced_extra_fields(). 'box_size' starts out as ''
		// (empty) — not 'm' — so a new element falls back to the type's
		// GLOBAL default ("Element Settings" screen), the same way
		// 'title' already does; it only gets its own value once the
		// store owner picks a size here, instead of "Use default".
		$advanced_values = $values;
		if ( ! array_key_exists( 'box_size', $advanced_values ) ) {
			$advanced_values['box_size'] = '';
		}

		PersoNailit_Element_Instance_Settings::render_panel(
			$renderer,
			$index,
			$advanced_values,
			$this->element->get_type(),
			function ( $renderer, $index, $values ) use ( $price_and_image_disabled ) {
				$this->render_advanced_extra_fields( $renderer, $index, $values, $price_and_image_disabled );
			}
		);

		echo '<p class="personailit-box-admin-hint description">' . esc_html__( 'Drag rows to reorder. Use the "Active box" select next to the Type field to pick the box that appears already selected on the product page.', 'personailit' ) . '</p>';

		// Step 8: while the product has active Combinations, it's the
		// chosen combo that drives the price and main image shown to
		// the customer (Step 9/10) — so these two individual fields
		// here become read-only, with a note explaining why; the box's
		// own image (box_image_id, used in "Show as image") stays
		// editable, since it has nothing to do with the combo.
		if ( $price_and_image_disabled ) {
			echo '<p class="personailit-box-admin-note description">' . esc_html__( 'This product has active combinations, so each box\'s own price and product image are locked here. Set them per combination on the Combinations tab instead.', 'personailit' ) . '</p>';
		}

		// The "personailit-choice-*" classes below are the shared admin
		// markup contract for choice elements (see
		// includes/elements/class-element-choice-interface.php): core
		// admin JS (products-combinations.js) reads ONLY those, so it never
		// needs to know this element exists. The "personailit-box-*"
		// classes stay for this element's own admin.js/CSS.
		echo '<div class="personailit-box-rows personailit-choice-rows" data-choice-fallback-label="' . esc_attr(
			/* translators: %d: box position, used when no name was given. */
			__( 'Box #%d', 'personailit' )
		) . '">';
		foreach ( $boxes as $box_index => $box ) {
			$this->render_box_row( $index, $box_index, $box, $price_and_image_disabled );
		}
		echo '</div>';

		echo '<p>';
		echo '<button type="button" class="button personailit-add-box personailit-choice-add">';
		esc_html_e( 'Add Box', 'personailit' );
		echo '</button>';
		echo '</p>';

		// Hidden row used as a template by the JS when adding a new box.
		echo '<div class="personailit-box-row-template" style="display:none;">';

		$this->render_box_row(
			$index,
			'__BOX_INDEX__',
			array(
				'id'            => '',
				'label'         => '',
				'show_as_image' => 'no',
				'box_image_id'  => 0,
				'image_id'      => 0,
				'price'         => '',
				'reference'     => '',
				'sale_price'    => '',
				'stock_status'  => 'instock',
				'weight'        => '',
				'dimensions'    => array(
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
	 * Advanced fields specific to Box, rendered INSIDE the same
	 * "Advanced" panel as the 3 common fields — see the call to
	 * PersoNailit_Element_Instance_Settings::render_panel() in render().
	 *
	 * @param PersoNailit_Field_Renderer $renderer            Renderer instance.
	 * @param int|string                 $index               Element's index in the form.
	 * @param array                      $values              Values already saved (with the 'box_size' default already applied).
	 * @param bool                       $combinations_active True when this product has active
	 *                                                         Combinations — in that case "Show
	 *                                                         price inside box" stays savable all
	 *                                                         the same (see the note in render(),
	 *                                                         about why we do NOT disable the
	 *                                                         field), but has no effect at all on
	 *                                                         the frontend — see the equivalent
	 *                                                         note in
	 *                                                         PersoNailit_Element_Box_Frontend::render_frontend().
	 * @return void
	 */
	public function render_advanced_extra_fields( $renderer, $index, $values, $combinations_active = false ) {

		$renderer->render(
			array(
				'id'          => '_personailit_elements_' . $index . '_box_size',
				'name'        => '_personailit_elements[' . $index . '][box_size]',
				'type'        => 'select',
				'label'       => __( 'Box size', 'personailit' ),
				'options'     => array(
					''  => __( 'Use default (Element Settings)', 'personailit' ),
					's' => __( 'Small', 'personailit' ),
					'm' => __( 'Medium', 'personailit' ),
					'l' => __( 'Large', 'personailit' ),
				),
				'description' => __( 'Size of each box on the product page. Leave as "Use default" to follow the global setting.', 'personailit' ),
			),
			$values
		);

		$show_price_description = $combinations_active
			? __( 'Highlight each box\'s own price inside the box itself. Has no effect while this product has active combinations — the combination price is shown there instead.', 'personailit' )
			: __( 'Highlight each box\'s own price inside the box itself.', 'personailit' );

		$renderer->render(
			array(
				'id'          => '_personailit_elements_' . $index . '_show_price_in_box',
				'name'        => '_personailit_elements[' . $index . '][show_price_in_box]',
				'type'        => 'checkbox',
				'label'       => __( 'Show price inside box', 'personailit' ),
				'cbvalue'     => 'yes',
				'description' => $show_price_description,
			),
			$values
		);
	}

	/**
	 * Step 8: true when this product has active Combinations — see
	 * PersoNailit_Element_Color_Admin::is_price_and_image_disabled(),
	 * same logic applied here to the "box" element.
	 *
	 * @return bool
	 */
	private function is_price_and_image_disabled() {

		global $post;

		$product_id = ( $post && ! empty( $post->ID ) ) ? $post->ID : 0;

		return $product_id && PersoNailit_Combinations::is_active_for_product( $product_id );
	}

	/**
	 * Renders one row of the box repeater.
	 *
	 * @param int|string $index     Element's index in the form.
	 * @param int|string $box_index Box's index within the element.
	 * @param array      $box       Box data: id, label, show_as_image, box_image_id, image_id, price.
	 * @param bool       $price_and_image_disabled Step 8: when true, the price and
	 *                                the MAIN image (image_id) become
	 *                                `disabled` — the active combo now
	 *                                drives them. The box's own image
	 *                                (box_image_id) always stays editable.
	 * @return void
	 */
	private function render_box_row( $index, $box_index, $box, $price_and_image_disabled = false ) {

		$name_base = '_personailit_elements[' . $index . '][boxes][' . $box_index . ']';
		$id_base   = 'personailit_box_' . $index . '_' . $box_index;
		$renderer  = new PersoNailit_Field_Renderer();

		$box_id        = isset( $box['id'] ) ? $box['id'] : '';
		$label         = isset( $box['label'] ) ? $box['label'] : '';
		$show_as_image = ! empty( $box['show_as_image'] ) && 'yes' === $box['show_as_image'];
		$box_image_id  = isset( $box['box_image_id'] ) ? (int) $box['box_image_id'] : 0;
		$image_id      = isset( $box['image_id'] ) ? (int) $box['image_id'] : 0;
		$box_image_url = $box_image_id ? wp_get_attachment_image_url( $box_image_id, 'thumbnail' ) : '';
		$image_url     = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		$disabled_attr = $price_and_image_disabled ? ' disabled="disabled"' : '';

		echo '<div class="personailit-box-row personailit-choice-row">';

		echo '<span class="personailit-box-drag-handle" title="' . esc_attr__( 'Drag to reorder', 'personailit' ) . '" aria-hidden="true">&#8942;&#8942;</span>';

		// Step 9: same change as "color" — the summary stops being a
		// <button> (it now has its own form controls: name, toggle, box
		// image, product image) and opening/closing now lives only in
		// the dedicated arrow button.
		echo '<div class="personailit-box-summary">';

		echo '<input type="hidden" class="personailit-box-id personailit-choice-id" name="' . esc_attr( $name_base ) . '[box_id]" value="' . esc_attr( $box_id ) . '" />';

		echo '<input type="text" class="personailit-box-label personailit-choice-label" name="' . esc_attr( $name_base ) . '[label]" value="' . esc_attr( $label ) . '" placeholder="' . esc_attr__( 'Box text', 'personailit' ) . '" />';

		echo '<label class="personailit-box-show-as-image-toggle">';
		echo '<input type="checkbox" class="personailit-box-show-as-image personailit-choice-swatch-image-toggle" name="' . esc_attr( $name_base ) . '[show_as_image]" value="yes"' . checked( $show_as_image, true, false ) . ' />';
		esc_html_e( 'Show as image', 'personailit' );
		echo '</label>';

		// Step 9: the box's own image (box_image_id) — only lives in the
		// closed row (there's no equivalent concept in the combo), now
		// with a real upload button instead of just a passive preview.
		echo '<span class="personailit-box-image-picker personailit-box-summary-thumb-picker" style="' . ( $show_as_image ? '' : 'display:none;' ) . '">';
		echo '<input type="hidden" class="personailit-box-box-image-id" name="' . esc_attr( $name_base ) . '[box_image_id]" value="' . esc_attr( $box_image_id ) . '" />';
		echo '<img class="personailit-box-box-image-preview personailit-choice-swatch-image" src="' . esc_url( $box_image_url ) . '" style="' . ( $box_image_url ? '' : 'display:none;' ) . '" title="' . esc_attr__( 'Click to remove image', 'personailit' ) . '" />';
		echo '<button type="button" class="button personailit-box-select-box-image" style="' . ( $box_image_url ? 'display:none;' : '' ) . '" title="' . esc_attr__( 'Select box image', 'personailit' ) . '" aria-label="' . esc_attr__( 'Select box image', 'personailit' ) . '">';
		echo '<span class="dashicons dashicons-upload" aria-hidden="true"></span>';
		echo '</button>';
		echo '</span>';

		// Step 9: shortcut for the PRODUCT image (image_id) — the same
		// one the combo calls "image"; the real hidden field lives in
		// the body, this is just a second preview/button kept in sync
		// by JS.
		echo '<span class="personailit-box-image-picker personailit-box-image-picker-summary' . ( $price_and_image_disabled ? ' is-disabled' : '' ) . '">';
		echo '<img class="personailit-box-image-preview personailit-box-image-preview-summary" src="' . esc_url( $image_url ) . '" style="' . ( $image_url ? '' : 'display:none;' ) . '" title="' . esc_attr__( 'Click to remove image', 'personailit' ) . '" />';
		echo '<button type="button" class="button personailit-box-select-image personailit-box-select-image-summary" style="' . ( $image_url ? 'display:none;' : '' ) . '" title="' . esc_attr__( 'Select product image', 'personailit' ) . '" aria-label="' . esc_attr__( 'Select product image', 'personailit' ) . '"' . $disabled_attr . '>';
		echo '<span class="dashicons dashicons-upload" aria-hidden="true"></span>';
		echo '</button>';
		echo '</span>';

		echo '<button type="button" class="personailit-box-toggle" aria-expanded="false" aria-label="' . esc_attr__( 'Show more options', 'personailit' ) . '">';
		echo '<svg class="personailit-box-arrow" viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">';
		echo '<path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
		echo '</svg>';
		echo '</button>';

		echo '</div>'; // .personailit-box-summary

		echo '<button type="button" class="personailit-remove-box personailit-choice-remove" title="' . esc_attr__( 'Remove box', 'personailit' ) . '" aria-label="' . esc_attr__( 'Remove box', 'personailit' ) . '">';
		echo '<span aria-hidden="true">&times;</span>';
		echo '</button>';

		// Step 9: body with the same set of fields as the combo's edit
		// panel — reference, product image (full field, shares the
		// hidden input with the shortcut above), price, sale price,
		// stock status, weight and dimensions.
		echo '<div class="personailit-box-body" style="display:none;">';

		$renderer->render(
			array(
				'type'              => 'text',
				'id'                => $id_base . '_reference',
				'name'              => $name_base . '[reference]',
				'label'             => __( 'Reference', 'personailit' ),
				'wrapper_class'     => 'personailit-field-reference',
				'custom_attributes' => $price_and_image_disabled ? array( 'disabled' => 'disabled' ) : array(),
			),
			$box
		);

		$this->render_box_image_field( $box, $name_base, $id_base, $price_and_image_disabled );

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
			$box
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
			$box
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
			$box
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
			$box
		);

		$this->render_box_dimensions_fields( $box, $name_base, $id_base, $price_and_image_disabled );

		echo '</div>'; // .personailit-box-body

		echo '</div>'; // .personailit-box-row
	}

	/**
	 * Step 9: "full" field (label + preview + button) for the PRODUCT
	 * image (image_id), inside the body — same hidden input as the
	 * shortcut in the summary; admin.js keeps the two previews in sync.
	 *
	 * @param array  $box                      Box data.
	 * @param string $name_base                Name prefix.
	 * @param string $id_base                  Id prefix.
	 * @param bool   $price_and_image_disabled Step 8: lock when Combinations is active.
	 * @return void
	 */
	private function render_box_image_field( $box, $name_base, $id_base, $price_and_image_disabled ) {

		$image_id      = isset( $box['image_id'] ) ? (int) $box['image_id'] : 0;
		$image_url     = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		$disabled_attr = $price_and_image_disabled ? ' disabled="disabled"' : '';

		echo '<p class="form-field personailit-box-image-field">';
		echo '<label for="' . esc_attr( $id_base . '_image' ) . '">' . esc_html__( 'Image', 'personailit' ) . '</label>';

		echo '<span class="personailit-box-image-picker' . ( $price_and_image_disabled ? ' is-disabled' : '' ) . '">';

		// Step 8: the image_id hidden input is NEVER disabled — the
		// already-saved value still travels in the POST even with the
		// preview and button disabled (see
		// PersoNailit_Combinations::is_active_for_product()).
		echo '<input type="hidden" id="' . esc_attr( $id_base . '_image' ) . '" class="personailit-box-image-id" name="' . esc_attr( $name_base ) . '[image_id]" value="' . esc_attr( $image_id ) . '" />';
		echo '<span class="personailit-image-preview-wrap">';
		echo '<img class="personailit-box-image-preview" src="' . esc_url( $image_url ) . '" style="' . ( $image_url ? '' : 'display:none;' ) . '" title="' . esc_attr__( 'Click to remove image', 'personailit' ) . '" />';
		echo '<span class="personailit-image-remove-hint" aria-hidden="true">' . esc_html__( 'Remove image', 'personailit' ) . '</span>';
		echo '</span>';
		echo '<button type="button" class="button personailit-box-select-image" style="' . ( $image_url ? 'display:none;' : '' ) . '" title="' . esc_attr__( 'Select product image', 'personailit' ) . '" aria-label="' . esc_attr__( 'Select product image', 'personailit' ) . '"' . $disabled_attr . '>';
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
	 * PersoNailit_Products_Combinations::render_combination_dimensions_fields().
	 *
	 * @param array  $box                      Box data.
	 * @param string $name_base                Name prefix.
	 * @param string $id_base                  Id prefix.
	 * @param bool   $price_and_image_disabled Step 8: lock when Combinations is active.
	 * @return void
	 */
	private function render_box_dimensions_fields( $box, $name_base, $id_base, $price_and_image_disabled ) {

		$dimensions_in = isset( $box['dimensions'] ) && is_array( $box['dimensions'] ) ? $box['dimensions'] : array();
		$dimensions    = array(
			'length' => isset( $dimensions_in['length'] ) ? $dimensions_in['length'] : '',
			'width'  => isset( $dimensions_in['width'] ) ? $dimensions_in['width'] : '',
			'height' => isset( $dimensions_in['height'] ) ? $dimensions_in['height'] : '',
		);
		$unit          = get_option( 'woocommerce_dimension_unit' );
		$disabled_attr = $price_and_image_disabled ? ' disabled="disabled"' : '';

		echo '<p class="form-field personailit-box-dimensions-field">';

		echo '<label>' . esc_html(
			sprintf(
				/* translators: %s: dimension unit (cm, in, ...). */
				__( 'Dimensions (%s)', 'personailit' ),
				$unit
			)
		) . '</label>';

		echo '<span class="personailit-box-dimensions-inputs">';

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
				class="personailit-box-dimension"
				name="' . esc_attr( $name_base ) . '[dimensions][' . esc_attr( $key ) . ']"
				value="' . esc_attr( $dimensions[ $key ] ) . '"
				placeholder="' . esc_attr( $placeholder ) . '"' . $disabled_attr . ' />';
		}

		echo '</span>';
		echo '</p>';
	}
}
