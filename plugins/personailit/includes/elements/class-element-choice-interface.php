<?php
/**
 * Contract for "choice" elements.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional interface for elements whose customer input is picking ONE of
 * a fixed list of options configured in the admin (e.g. Color, Box) — as
 * opposed to input elements, where the customer types or uploads
 * something (Text, Image Upload).
 *
 * Implementing it is all an element needs to take part in every feature
 * built on fixed options — Combinations (combinable elements, combo
 * labels and swatches), per-option stock in the cart, and any future one
 * — WITHOUT any other plugin file knowing the element's type or how it
 * stores its options. Core code only ever asks "is this a choice
 * element?" (PersoNailit_Combinations::get_choice_element()) and reads
 * the normalized list returned below.
 *
 * Discovery stays the same as for any element (drop the folder in
 * includes/elements/{type}/, see docs/hooks.md); the element's glue class
 * just adds this interface to its `implements` list.
 */
interface PersoNailit_Element_Choice_Interface {

	/**
	 * Swatch kinds a choice option can be drawn as. Core code draws a
	 * swatch from its kind, never from the element's type, so a new
	 * element only has to pick one of these.
	 */
	const SWATCH_COLOR = 'color';
	const SWATCH_IMAGE = 'image';
	const SWATCH_TEXT  = 'text';

	/**
	 * The element's options, in the order the store owner arranged them,
	 * normalized to a single format shared by every choice element.
	 *
	 * Options without a stable id must be left out (they can't be
	 * referenced by combos or cart items).
	 *
	 * @param array $settings The element's saved settings (as stored in post meta).
	 * @return array[] List of options, each an array with:
	 *     - 'id'             (string) Stable id of the option.
	 *     - 'label'          (string) Name typed by the store owner ('' when none).
	 *     - 'fallback_label' (string) Name to show when 'label' is empty (e.g. "Color #2").
	 *     - 'price'          (string) Own price ('' when none).
	 *     - 'sale_price'     (string) Own sale price ('' when none).
	 *     - 'stock_status'   (string) 'instock', 'outofstock' or 'onbackorder'.
	 *     - 'image_id'       (int)    Product image shown when chosen (0 when none).
	 *     - 'reference'      (string) Reference/SKU ('' when none).
	 *     - 'weight'         (string) Weight ('' when none).
	 *     - 'dimensions'     (array)  'length'/'width'/'height' ('' when none).
	 *     - 'swatch'         (array)  How to draw it: 'kind' (one of the SWATCH_* constants),
	 *                                 plus 'value' (hex) for SWATCH_COLOR or
	 *                                 'image_id' (int) for SWATCH_IMAGE.
	 *     - 'is_default'     (bool)   Whether the store owner set it as the option
	 *                                 selected by default (at most one per element).
	 */
	public function get_choice_values( array $settings );
}
