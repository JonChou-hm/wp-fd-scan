<?php
/**
 * Product "Elements" tab (reading, rendering and saving) for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracted from PersoNailit_Products, which used to accumulate both
 * the "Elements" and "Combinations" tabs in the same class (over 1000
 * lines). This class only handles reading, rendering and saving a
 * product's personalization element list. PersoNailit_Products still
 * orchestrates (registers WooCommerce hooks, renders the panel's
 * common skeleton) and delegates the elements part here, the same way
 * it delegates combinations to PersoNailit_Products_Combinations.
 */
class PersoNailit_Products_Elements {

	/**
	 * A product's configured elements, with a fallback: a new product
	 * (with nothing saved yet) always shows one default text element,
	 * instead of an empty panel.
	 *
	 * @param int $post_id Product ID.
	 * @return array
	 */
	public function get_elements( $post_id ) {

		$elements = PersoNailit_Elements::get_product_elements( $post_id );

		if ( empty( $elements ) ) {

			$elements = array(
				array(
					'id'       => uniqid(),
					'type'     => 'text',
					'settings' => array(),
				),
			);
		}

		return $elements;
	}

	/**
	 * Renders every already-configured element (or get_elements()'s
	 * fallback above).
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function render_elements( $post_id ) {

		foreach ( $this->get_elements( $post_id ) as $index => $element ) {
			$this->render_element( $element, $index );
		}
	}

	/**
	 * Lets each element type add an extra control next to the "Type"
	 * select (e.g. the "color" element uses this for the "Active
	 * color" select). Elements that don't need this simply don't
	 * implement render_header_extra(), and this call does nothing.
	 *
	 * @param PersoNailit_Elements $elements Element registry.
	 * @param int|string           $index    Element's index in the form.
	 * @param array                $element  Element data (type + settings).
	 * @return void
	 */
	public function render_type_header_extras( $elements, $index, $element ) {

		foreach ( $elements->get_elements() as $type => $definition ) {

			$class = $definition['class'];

			if ( ! class_exists( $class ) || ! method_exists( $class, 'render_header_extra' ) ) {
				continue;
			}

			$instance = new $class();
			$values   = ( $type === $element['type'] ) ? $element['settings'] : array();

			echo '<div class="personailit-element-header-extra" data-element-type="' . esc_attr( $type ) . '">';
			$instance->render_header_extra( $index, $values );
			echo '</div>';
		}
	}

	/**
	 * Renders ONE element (used both for already-saved ones and for
	 * the "__INDEX__" template cloned by "Add Element"'s JS).
	 *
	 * @param array      $element Element data (id, type, settings).
	 * @param int|string $index   Element's index in the form.
	 * @return void
	 */
	public function render_element( $element, $index ) {

		echo '<div class="personailit-element is-collapsed">';

		$element_id = isset( $element['id'] ) ? $element['id'] : '';
		echo '<input type="hidden" class="personailit-element-id" name="_personailit_elements[' . esc_attr( $index ) . '][element_id]" value="' . esc_attr( $element_id ) . '" />';

		$title = is_numeric( $index )
			? $index + 1
			: $index;

		$elements = new PersoNailit_Elements();

		echo '<div class="personailit-element-header">';

		echo '<div class="personailit-element-heading">';

		echo '<h4 class="personailit-element-title">' . esc_html__( 'Element', 'personailit' ) . ' #' . esc_html( $title ) . '</h4>';

		echo '<div class="personailit-element-type-row">';

		woocommerce_wp_select(
			array(
				'id'      => '_personailit_element_type_' . $index,
				'name'    => '_personailit_elements[' . $index . '][type]',
				'label'   => __( 'Type', 'personailit' ),
				'options' => $elements->get_element_options(),
				'value'   => $element['type'],
			)
		);

		$this->render_type_header_extras( $elements, $index, $element );

		echo '</div>'; // .personailit-element-type-row

		echo '</div>'; // .personailit-element-heading

		echo '<button type="button" class="personailit-remove-element" title="' . esc_attr__( 'Remove element', 'personailit' ) . '" aria-label="' . esc_attr__( 'Remove element', 'personailit' ) . '">';
		echo '<span aria-hidden="true">&times;</span>';
		echo '</button>';

		echo '<span class="personailit-element-drag-handle" title="' . esc_attr__( 'Drag to reorder', 'personailit' ) . '" aria-hidden="true">&#8942;&#8942;</span>';

		echo '<button type="button" class="personailit-element-toggle" aria-expanded="false" title="' . esc_attr__( 'Expand', 'personailit' ) . '">';
		echo '<svg class="personailit-element-toggle-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">';
		echo '<path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>';
		echo '</svg>';
		echo '</button>';

		echo '</div>'; // .personailit-element-header

		echo '<div class="personailit-element-body" style="display:none;">';

		$renderer = new PersoNailit_Field_Renderer();

		$elements->render_all(
			$renderer,
			$index,
			$element['settings']
		);

		echo '</div>'; // .personailit-element-body

		echo '</div>'; // .personailit-element
	}

	/**
	 * Saves the element list submitted in the form.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save_elements( $post_id ) {

		if ( empty( $_POST['_personailit_elements'] ) ) {
			delete_post_meta( $post_id, '_personailit_elements' );
			return;
		}

		update_post_meta( $post_id, '_personailit_elements', $this->sanitize_submitted_elements( $post_id ) );
	}

	/**
	 * Reads and sanitizes the element list submitted in
	 * $_POST['_personailit_elements'], without saving it anywhere.
	 *
	 * Extracted from save_elements() (which remains the only one that
	 * saves to post meta) so "Save Element Set"
	 * (PersoNailit_Products_Style_Presets::ajax_save_preset()) can
	 * reuse exactly the same validation when saving a set from the
	 * form's current, not-yet-saved state — without duplicating this
	 * logic or risking a set with data save_elements() would have
	 * rejected.
	 *
	 * @param int $post_id Product ID (0 when there's no associated
	 *                     product, as when saving a set — see the
	 *                     docblock of
	 *                     PersoNailit_Element_Color::sanitize() for what
	 *                     that means for combo-driven fields).
	 * @return array List of sanitized elements (empty if nothing was submitted).
	 */
	public function sanitize_submitted_elements( $post_id = 0 ) {

		if ( empty( $_POST['_personailit_elements'] ) || ! is_array( $_POST['_personailit_elements'] ) ) {
			return array();
		}

		$elements = array();
		$registry = new PersoNailit_Elements();

		foreach ( $_POST['_personailit_elements'] as $index => $element ) {

			if ( ! is_numeric( $index ) ) {
				continue;
			}

			if ( empty( $element['type'] ) ) {
				continue;
			}

			$type  = sanitize_text_field( wp_unslash( $element['type'] ) );
			$class = $registry->get_element_class( $type );

			if ( ! $class || ! class_exists( $class ) ) {
				continue;
			}

			$instance     = new $class();
			$raw_settings = wp_unslash( $element );

			$elements[] = array(
				'id'       => ! empty( $element['element_id'] )
					? sanitize_text_field( wp_unslash( $element['element_id'] ) )
					: uniqid( 'pi_', true ),
				'type'     => $type,
				// $post_id is passed as the 2nd argument so the
				// "color"/"box" elements can preserve price and image
				// from what was already saved while Combinations is
				// active (see PersoNailit_Element_Color::sanitize());
				// other element types simply ignore this extra
				// argument.
				'settings' => $instance->sanitize( $raw_settings, $post_id ),
			);
		}

		return $elements;
	}
}
