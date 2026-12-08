<?php
/**
 * Color element — sanitization (product settings + global defaults).
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and cleans the "color" element's data: what comes from
 * the product editor's $_POST (sanitize()) and what comes from the
 * "Element Settings" screen (sanitize_default_settings()).
 *
 * Extracted from PersoNailit_Element_Color (see that file for the
 * reasoning behind the split). Receives the owning instance in the
 * constructor to call back get_default_settings() — the only data
 * shared with the other collaborators.
 */
class PersoNailit_Element_Color_Sanitizer {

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
	 * Fields for this element on the "Element Settings" screen.
	 *
	 * The color list itself ('colors', 'required') doesn't make sense
	 * as a global default — it's always defined per product, through
	 * the repeater in render(). What's configurable here is
	 * 'default_hex' (the pre-selected color in the color picker when
	 * adding a new row), 'title' (the label shown above the swatches on
	 * the frontend), 'show_selected_label' (whether the chosen color's
	 * name appears below the swatches) and 'swatch_size' (each color
	 * swatch's size, in px, on the frontend).
	 *
	 * @param array $values Currently saved default values.
	 * @return array
	 */
	public function get_default_settings_fields( $values = array() ) {

		$type = $this->element->get_type();

		return array(
			array(
				'id'          => 'personailit_defaults_' . $type . '_default_hex',
				'name'        => 'personailit_element_defaults[' . $type . '][default_hex]',
				'type'        => 'text',
				'label'       => __( 'Default Color Picker Value', 'personailit' ),
				'description' => __( 'Hex color pre-filled when adding a new color row.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'type'  => 'field_group',
				'label' => __( 'Choose Color Title', 'personailit' ),
				'description' => __( 'Label shown above the color swatches on the product page.', 'personailit' ),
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
				'id'          => 'personailit_defaults_' . $type . '_show_selected_label',
				'name'        => 'personailit_element_defaults[' . $type . '][show_selected_label]',
				'type'        => 'checkbox',
				'label'       => __( 'Show Selected Color Label', 'personailit' ),
				'description' => __( 'Show the name of the chosen color below the swatches on the product page.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_swatch_size',
				'name'        => 'personailit_element_defaults[' . $type . '][swatch_size]',
				'type'        => 'number',
				'label'       => __( 'Swatch Size (px)', 'personailit' ),
				'description' => __( 'Width and height of each color swatch on the product page, in pixels.', 'personailit' ),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Sanitizes this element's global defaults.
	 *
	 * @param array $raw_settings Raw data (already wp_unslash-ed).
	 * @return array
	 */
	public function sanitize_default_settings( $raw_settings ) {

		$fallback = $this->element->get_default_settings();

		$hex = isset( $raw_settings['default_hex'] ) ? sanitize_hex_color( $raw_settings['default_hex'] ) : '';

		$title = isset( $raw_settings['title'] ) && is_string( $raw_settings['title'] )
			? sanitize_text_field( $raw_settings['title'] )
			: '';

		$swatch_size = isset( $raw_settings['swatch_size'] ) ? $raw_settings['swatch_size'] : null;

		$title_font_size = isset( $raw_settings['title_font_size'] ) ? $raw_settings['title_font_size'] : null;

		return array(
			'default_hex'         => $hex ? $hex : $fallback['default_hex'],
			'title'               => '' !== $title ? $title : $fallback['title'],
			'title_font_size'     => $this->sanitize_pixels_default( $title_font_size, $fallback['title_font_size'] ),
			'show_selected_label' => ! empty( $raw_settings['show_selected_label'] ) ? 'yes' : 'no',
			'swatch_size'         => $this->sanitize_pixels_default( $swatch_size, $fallback['swatch_size'] ),
		);
	}

	/**
	 * Validates a pixel value (swatch size, title font size): a
	 * positive integer (>= 1), falling back to the factory default if
	 * it's not numeric or too small — follows the same pattern as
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
	 * Sanitizes this element's data before saving.
	 *
	 * Incomplete color rows (no valid hex or no label) are silently
	 * dropped — there's no point saving a color option the customer
	 * couldn't use.
	 *
	 * @param array $raw_settings Raw data from $_POST (already wp_unslash-ed).
	 * @param int   $product_id   ID of the product this element belongs to,
	 *                            0 if not applicable (e.g. called outside
	 *                            the context of a specific product). Only
	 *                            used to know whether the combo-driven
	 *                            fields should be preserved from what was
	 *                            already saved — see get_existing_combo_fields().
	 * @return array
	 */
	public function sanitize( $raw_settings, $product_id = 0 ) {

		$colors            = array();
		$default_row_index = isset( $raw_settings['default_color'] ) && '' !== $raw_settings['default_color']
			? absint( $raw_settings['default_color'] )
			: null;
		$default_color     = '';
		$existing_by_id    = $this->get_existing_combo_fields( $product_id, $raw_settings );

		if ( ! empty( $raw_settings['colors'] ) && is_array( $raw_settings['colors'] ) ) {

			foreach ( $raw_settings['colors'] as $row_index => $row ) {

				$hex      = isset( $row['hex'] ) ? sanitize_hex_color( $row['hex'] ) : '';
				$label    = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
				$image_id = isset( $row['image_id'] ) ? absint( $row['image_id'] ) : 0;

				if ( ! $hex || '' === $label ) {
					continue;
				}

				$color_id = ! empty( $row['color_id'] )
					? sanitize_text_field( $row['color_id'] )
					: uniqid( 'pc_', true );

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

				// While Combinations is active, all of this color's
				// combo-driven fields (price, image, reference, sale
				// price, stock, weight, dimensions) are `disabled` in
				// the admin (see render_color_row()) and so may not
				// even arrive in the POST — and even if they do (e.g.
				// someone manually re-enables a field in the browser),
				// they aren't the source of truth while the active
				// combo is in charge. We always preserve what was
				// already saved.
				if ( isset( $existing_by_id[ $color_id ] ) ) {
					$price        = $existing_by_id[ $color_id ]['price'];
					$image_id     = $existing_by_id[ $color_id ]['image_id'];
					$reference    = $existing_by_id[ $color_id ]['reference'];
					$sale_price   = $existing_by_id[ $color_id ]['sale_price'];
					$stock_status = $existing_by_id[ $color_id ]['stock_status'];
					$weight       = $existing_by_id[ $color_id ]['weight'];
					$dimensions   = $existing_by_id[ $color_id ]['dimensions'];
				}

				$colors[] = array(
					'id'           => $color_id,
					'label'        => $label,
					'hex'          => $hex,
					'image_id'     => $image_id,
					'price'        => $price,
					'reference'    => $reference,
					'sale_price'   => $sale_price,
					'stock_status' => $stock_status,
					'weight'       => $weight,
					'dimensions'   => $dimensions,
				);

				// The "default_color" sent by the admin is the row's
				// INDEX (position) in the repeater, not the stable id —
				// new rows don't have an id assigned in the browser yet.
				// We compare against the row's ORIGINAL index (before
				// dropping incomplete rows), to stay aligned with what
				// the admin saw.
				if ( null !== $default_row_index && (int) $row_index === $default_row_index ) {
					$default_color = $color_id;
				}
			}
		}

		return array_merge(
			array(
				'required'      => isset( $raw_settings['required'] ) ? 'yes' : 'no',
				'colors'        => $colors,
				'default_color' => $default_color,
			),
			PersoNailit_Element_Instance_Settings::sanitize( $raw_settings )
		);
	}

	/**
	 * Map color_id => { price, image_id, reference, sale_price,
	 * stock_status, weight, dimensions } as it was saved BEFORE this
	 * submission, used by sanitize() to preserve these fields while
	 * Combinations is active for the product (see note in sanitize()).
	 *
	 * Only makes sense (and only reads) when Combinations is actually
	 * active for this product — in every other case (product with no
	 * active combinations, or no applicable $product_id, e.g. a new
	 * element not yet saved) it returns an empty array, and sanitize()
	 * always uses what came from the submission, as it always did.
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

			$colors = isset( $element['settings']['colors'] ) && is_array( $element['settings']['colors'] )
				? $element['settings']['colors']
				: array();

			foreach ( $colors as $color ) {

				if ( empty( $color['id'] ) ) {
					continue;
				}

				$dimensions_in = isset( $color['dimensions'] ) && is_array( $color['dimensions'] ) ? $color['dimensions'] : array();

				$map[ $color['id'] ] = array(
					'price'        => isset( $color['price'] ) ? $color['price'] : '',
					'image_id'     => isset( $color['image_id'] ) ? (int) $color['image_id'] : 0,
					'reference'    => isset( $color['reference'] ) ? $color['reference'] : '',
					'sale_price'   => isset( $color['sale_price'] ) ? $color['sale_price'] : '',
					'stock_status' => isset( $color['stock_status'] ) ? $color['stock_status'] : 'instock',
					'weight'       => isset( $color['weight'] ) ? $color['weight'] : '',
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
