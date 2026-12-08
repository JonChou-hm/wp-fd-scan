<?php
/**
 * Shared helper for choice elements: builds one normalized option.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns one saved option row into the single format every choice element
 * returns from PersoNailit_Element_Choice_Interface::get_choice_values().
 *
 * Shared the same way PersoNailit_Element_Instance_Settings is: each
 * choice element's "choices" collaborator only knows WHERE its options
 * are stored and how its swatch looks, and hands each row to build() —
 * so the common fields (price, stock, image, reference, weight,
 * dimensions) and their defaults are written in exactly one place.
 */
class PersoNailit_Element_Choice_Values {

	/**
	 * Builds one normalized option from a saved row.
	 *
	 * @param array  $row            The option as saved in the element's settings (must have an 'id').
	 * @param string $fallback_label Name to show when the row has no label (e.g. "Color #2").
	 * @param array  $swatch         How to draw it (see the SWATCH_* constants of PersoNailit_Element_Choice_Interface).
	 * @param bool   $is_default     Whether it's the element's option selected by default.
	 * @return array See PersoNailit_Element_Choice_Interface::get_choice_values().
	 */
	public static function build( array $row, $fallback_label, array $swatch, $is_default = false ) {

		$dimensions = isset( $row['dimensions'] ) && is_array( $row['dimensions'] ) ? $row['dimensions'] : array();

		return array(
			'id'             => (string) $row['id'],
			'label'          => isset( $row['label'] ) ? (string) $row['label'] : '',
			'fallback_label' => (string) $fallback_label,
			'price'          => isset( $row['price'] ) ? (string) $row['price'] : '',
			'sale_price'     => isset( $row['sale_price'] ) ? (string) $row['sale_price'] : '',
			'stock_status'   => ! empty( $row['stock_status'] ) ? (string) $row['stock_status'] : 'instock',
			'image_id'       => ! empty( $row['image_id'] ) ? absint( $row['image_id'] ) : 0,
			'reference'      => isset( $row['reference'] ) ? (string) $row['reference'] : '',
			'weight'         => isset( $row['weight'] ) ? (string) $row['weight'] : '',
			'dimensions'     => array(
				'length' => isset( $dimensions['length'] ) ? (string) $dimensions['length'] : '',
				'width'  => isset( $dimensions['width'] ) ? (string) $dimensions['width'] : '',
				'height' => isset( $dimensions['height'] ) ? (string) $dimensions['height'] : '',
			),
			'swatch'         => $swatch,
			'is_default'     => (bool) $is_default,
		);
	}
}
