<?php
/**
 * Box element — sanitization (product settings + global defaults).
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and cleans the "box" element's data: what comes from the
 * product editor's $_POST (sanitize()) and what comes from the
 * "Element Settings" screen (sanitize_default_settings()).
 *
 * Extracted from PersoNailit_Element_Box (see that file for the
 * reasoning behind the split). Receives the owning instance in the
 * constructor to call back get_type()/get_default_settings() — the
 * only data shared with the other collaborators.
 */
class PersoNailit_Element_Box_Sanitizer {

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
	 * Fields for this element on the "Element Settings" screen.
	 *
	 * The box list itself ('boxes', 'required') doesn't make sense as
	 * a global default — it's always defined per product, through
	 * render()'s own repeater. What's configurable here is 'title'
	 * (the label shown above the boxes on the frontend) and
	 * 'show_selected_label' (whether the chosen box's name appears
	 * below the boxes).
	 *
	 * @param array $values Currently saved default values.
	 * @return array
	 */
	public function get_default_settings_fields( $values = array() ) {

		$type = $this->element->get_type();

		return array(
			array(
				'type'        => 'field_group',
				'label'       => __( 'Choose Option Title', 'personailit' ),
				'description' => __( 'Label shown above the boxes on the product page.', 'personailit' ),
				'desc_tip'    => true,
				'fields'      => array(
					array(
						'id'   => 'personailit_defaults_' . $type . '_title',
						'name' => 'personailit_element_defaults[' . $type . '][title]',
						'type' => 'text',
					),
					array(
						'id'                => 'personailit_defaults_' . $type . '_title_font_size',
						'name'              => 'personailit_element_defaults[' . $type . '][title_font_size]',
						'type'              => 'number',
						'label'             => __( 'Font size (px)', 'personailit' ),
						'custom_attributes' => array( 'min' => '8' ),
					),
				),
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_box_size',
				'name'        => 'personailit_element_defaults[' . $type . '][box_size]',
				'type'        => 'select',
				'label'       => __( 'Default Box Size', 'personailit' ),
				'description' => __( 'Which size a box starts with. Can be overridden per product in the element\'s own "Advanced" settings.', 'personailit' ),
				'desc_tip'    => true,
				'options'     => array(
					's' => __( 'Small', 'personailit' ),
					'm' => __( 'Medium', 'personailit' ),
					'l' => __( 'Large', 'personailit' ),
				),
			),
			array(
				'type'        => 'field_group',
				'label'       => __( 'Box Sizes (px)', 'personailit' ),
				'description' => __( 'The actual size, in pixels, of each of the 3 sizes above (Small/Medium/Large).', 'personailit' ),
				'desc_tip'    => true,
				'fields'      => array(
					array(
						'id'                => 'personailit_defaults_' . $type . '_box_size_s',
						'name'              => 'personailit_element_defaults[' . $type . '][box_size_s]',
						'type'              => 'number',
						'label'             => __( 'Small', 'personailit' ),
						'custom_attributes' => array( 'min' => '1' ),
					),
					array(
						'id'                => 'personailit_defaults_' . $type . '_box_size_m',
						'name'              => 'personailit_element_defaults[' . $type . '][box_size_m]',
						'type'              => 'number',
						'label'             => __( 'Medium', 'personailit' ),
						'custom_attributes' => array( 'min' => '1' ),
					),
					array(
						'id'                => 'personailit_defaults_' . $type . '_box_size_l',
						'name'              => 'personailit_element_defaults[' . $type . '][box_size_l]',
						'type'              => 'number',
						'label'             => __( 'Large', 'personailit' ),
						'custom_attributes' => array( 'min' => '1' ),
					),
				),
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_show_selected_label',
				'name'        => 'personailit_element_defaults[' . $type . '][show_selected_label]',
				'type'        => 'checkbox',
				'label'       => __( 'Show Selected Option Label', 'personailit' ),
				'description' => __( 'Show the name of the chosen box below the boxes on the product page.', 'personailit' ),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Validates a pixel value (title font size): a positive integer
	 * (>= 1), falling back to the factory default if it's not numeric
	 * or too small — same pattern as
	 * PersoNailit_Admin_Global_Settings::sanitize_pixels().
	 *
	 * @param mixed $value    Submitted value.
	 * @param int   $fallback Factory default for this key.
	 * @return int
	 */
	private function sanitize_pixels_default( $value, $fallback ) {

		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}

		$value = (int) $value;

		return $value >= 1 ? $value : $fallback;
	}

	/**
	 * Sanitizes this element's global defaults.
	 *
	 * @param array $raw_settings Raw data (already wp_unslash-ed).
	 * @return array
	 */
	public function sanitize_default_settings( $raw_settings ) {

		$fallback = $this->element->get_default_settings();

		$title = isset( $raw_settings['title'] ) && is_string( $raw_settings['title'] )
			? sanitize_text_field( $raw_settings['title'] )
			: '';

		$title_font_size = isset( $raw_settings['title_font_size'] ) ? $raw_settings['title_font_size'] : null;

		$box_size = isset( $raw_settings['box_size'] ) ? $raw_settings['box_size'] : '';

		if ( ! in_array( $box_size, array( 's', 'm', 'l' ), true ) ) {
			$box_size = $fallback['box_size'];
		}

		return array(
			'title'               => '' !== $title ? $title : $fallback['title'],
			'title_font_size'     => $this->sanitize_pixels_default( $title_font_size, $fallback['title_font_size'] ),
			'box_size'            => $box_size,
			'box_size_s'          => $this->sanitize_pixels_default(
				isset( $raw_settings['box_size_s'] ) ? $raw_settings['box_size_s'] : null,
				$fallback['box_size_s']
			),
			'box_size_m'          => $this->sanitize_pixels_default(
				isset( $raw_settings['box_size_m'] ) ? $raw_settings['box_size_m'] : null,
				$fallback['box_size_m']
			),
			'box_size_l'          => $this->sanitize_pixels_default(
				isset( $raw_settings['box_size_l'] ) ? $raw_settings['box_size_l'] : null,
				$fallback['box_size_l']
			),
			'show_selected_label' => ! empty( $raw_settings['show_selected_label'] ) ? 'yes' : 'no',
		);
	}

	/**
	 * Sanitizes this element's data before saving.
	 *
	 * A row is valid if it has a label (text mode) OR a box image
	 * (image mode) — it's only dropped if it has neither, because in
	 * that case there'd be nothing to show on the frontend.
	 *
	 * @param array $raw_settings Raw data from $_POST (already wp_unslash-ed).
	 * @param int   $product_id   ID of the product this element belongs to,
	 *                            0 if not applicable. Only used to know
	 *                            whether the combo-driven fields should be
	 *                            preserved from what was already saved —
	 *                            see get_existing_combo_fields().
	 * @return array
	 */
	public function sanitize( $raw_settings, $product_id = 0 ) {

		$boxes             = array();
		$default_row_index = isset( $raw_settings['default_box'] ) && '' !== $raw_settings['default_box']
			? absint( $raw_settings['default_box'] )
			: null;
		$default_box       = '';
		$existing_by_id    = $this->get_existing_combo_fields( $product_id, $raw_settings );

		if ( ! empty( $raw_settings['boxes'] ) && is_array( $raw_settings['boxes'] ) ) {

			foreach ( $raw_settings['boxes'] as $row_index => $row ) {

				$label         = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
				$show_as_image = ! empty( $row['show_as_image'] ) ? 'yes' : 'no';
				$box_image_id  = isset( $row['box_image_id'] ) ? absint( $row['box_image_id'] ) : 0;
				$image_id      = isset( $row['image_id'] ) ? absint( $row['image_id'] ) : 0;

				if ( '' === $label && ! $box_image_id ) {
					continue;
				}

				$box_id = ! empty( $row['box_id'] )
					? sanitize_text_field( $row['box_id'] )
					: uniqid( 'pb_', true );

				$price        = isset( $row['price'] ) && '' !== $row['price'] ? wc_format_decimal( $row['price'] ) : '';
				$reference    = isset( $row['reference'] ) ? sanitize_text_field( $row['reference'] ) : '';
				$sale_price   = isset( $row['sale_price'] ) && '' !== $row['sale_price'] ? wc_format_decimal( $row['sale_price'] ) : '';
				$stock_status = isset( $row['stock_status'] ) ? $row['stock_status'] : 'instock';
				$weight       = isset( $row['weight'] ) && '' !== $row['weight'] ? wc_format_decimal( $row['weight'] ) : '';

				if ( ! in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					$stock_status = 'instock';
				}

				$dimensions_in = isset( $row['dimensions'] ) && is_array( $row['dimensions'] ) ? $row['dimensions'] : array();
				$dimensions    = array(
					'length' => isset( $dimensions_in['length'] ) && '' !== $dimensions_in['length'] ? wc_format_decimal( $dimensions_in['length'] ) : '',
					'width'  => isset( $dimensions_in['width'] ) && '' !== $dimensions_in['width'] ? wc_format_decimal( $dimensions_in['width'] ) : '',
					'height' => isset( $dimensions_in['height'] ) && '' !== $dimensions_in['height'] ? wc_format_decimal( $dimensions_in['height'] ) : '',
				);

				// While Combinations is active, all of this box's
				// combo-driven fields (price, product image, reference,
				// sale price, stock, weight, dimensions) are `disabled`
				// in the admin (see render_box_row()) and so may not
				// even arrive in the POST — we always preserve what was
				// already saved. box_image_id is deliberately left out:
				// it's never overridden by any combo, it always comes
				// from the current submission.
				if ( isset( $existing_by_id[ $box_id ] ) ) {
					$price        = $existing_by_id[ $box_id ]['price'];
					$image_id     = $existing_by_id[ $box_id ]['image_id'];
					$reference    = $existing_by_id[ $box_id ]['reference'];
					$sale_price   = $existing_by_id[ $box_id ]['sale_price'];
					$stock_status = $existing_by_id[ $box_id ]['stock_status'];
					$weight       = $existing_by_id[ $box_id ]['weight'];
					$dimensions   = $existing_by_id[ $box_id ]['dimensions'];
				}

				$boxes[] = array(
					'id'            => $box_id,
					'label'         => $label,
					'show_as_image' => $show_as_image,
					'box_image_id'  => $box_image_id,
					'image_id'      => $image_id,
					'price'         => $price,
					'reference'     => $reference,
					'sale_price'    => $sale_price,
					'stock_status'  => $stock_status,
					'weight'        => $weight,
					'dimensions'    => $dimensions,
				);

				// The "default_box" sent by the admin is the row's
				// INDEX (position) in the repeater, not the stable id —
				// new rows don't have an id assigned in the browser
				// yet. We compare against the row's ORIGINAL index
				// (before dropping incomplete rows), to stay aligned
				// with what the admin saw.
				if ( null !== $default_row_index && (int) $row_index === $default_row_index ) {
					$default_box = $box_id;
				}
			}
		}

		$box_size = isset( $raw_settings['box_size'] ) ? $raw_settings['box_size'] : '';

		if ( ! in_array( $box_size, array( 's', 'm', 'l' ), true ) ) {
			// '' (not 'm') deliberately: with no explicit choice on this
			// instance, the frontend falls back to the type's GLOBAL
			// default ("Element Settings" screen), the same way 'title'
			// already does — see
			// PersoNailit_Element_Box_Frontend::render_frontend().
			$box_size = '';
		}

		return array_merge(
			array(
				'required'          => isset( $raw_settings['required'] ) ? 'yes' : 'no',
				'boxes'             => $boxes,
				'default_box'       => $default_box,
				'box_size'          => $box_size,
				'show_price_in_box' => ( isset( $raw_settings['show_price_in_box'] ) && 'yes' === $raw_settings['show_price_in_box'] ) ? 'yes' : 'no',
			),
			PersoNailit_Element_Instance_Settings::sanitize( $raw_settings )
		);
	}

	/**
	 * Map box_id => { price, image_id, reference, sale_price,
	 * stock_status, weight, dimensions } as it was saved BEFORE this
	 * submission — same logic as
	 * PersoNailit_Element_Color_Sanitizer::get_existing_combo_fields(),
	 * here for the "box" element ('boxes' key instead of 'colors').
	 *
	 * @param int   $product_id   Product ID (0 if not applicable).
	 * @param array $raw_settings This submission's raw data, to get the element_id.
	 * @return array
	 */
	private function get_existing_combo_fields( $product_id, $raw_settings ) {

		if ( ! $product_id || ! PersoNailit_Combinations::is_active_for_product( $product_id ) ) {
			return array();
		}

		$element_id = isset( $raw_settings['element_id'] ) ? sanitize_text_field( $raw_settings['element_id'] ) : '';

		if ( '' === $element_id ) {
			return array();
		}

		$map = array();

		foreach ( PersoNailit_Elements::get_product_elements( $product_id ) as $element ) {

			if ( ! isset( $element['id'] ) || $element['id'] !== $element_id ) {
				continue;
			}

			$boxes = isset( $element['settings']['boxes'] ) && is_array( $element['settings']['boxes'] )
				? $element['settings']['boxes']
				: array();

			foreach ( $boxes as $box ) {

				if ( empty( $box['id'] ) ) {
					continue;
				}

				$dimensions_in = isset( $box['dimensions'] ) && is_array( $box['dimensions'] ) ? $box['dimensions'] : array();

				$map[ $box['id'] ] = array(
					'price'        => isset( $box['price'] ) ? $box['price'] : '',
					'image_id'     => isset( $box['image_id'] ) ? (int) $box['image_id'] : 0,
					'reference'    => isset( $box['reference'] ) ? $box['reference'] : '',
					'sale_price'   => isset( $box['sale_price'] ) ? $box['sale_price'] : '',
					'stock_status' => isset( $box['stock_status'] ) ? $box['stock_status'] : 'instock',
					'weight'       => isset( $box['weight'] ) ? $box['weight'] : '',
					'dimensions'   => array(
						'length' => isset( $dimensions_in['length'] ) ? $dimensions_in['length'] : '',
						'width'  => isset( $dimensions_in['width'] ) ? $dimensions_in['width'] : '',
						'height' => isset( $dimensions_in['height'] ) ? $dimensions_in['height'] : '',
					),
				);
			}

			break;
		}

		return $map;
	}
}
