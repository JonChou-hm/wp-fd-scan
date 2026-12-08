<?php
/**
 * Optional contract for elements with globally configurable default
 * values (the plugin menu's "Element Settings" tab).
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Should only be implemented by elements that have settings worth
 * configuring globally (e.g. a default placeholder, a default max
 * size). An element with nothing like that simply doesn't implement
 * it — the defaults admin screen checks with `instanceof` and shows
 * no sub-tab for it.
 *
 * Deliberately kept separate from PersoNailit_Element_Interface: to
 * keep the main contract free of methods that not every element,
 * present or future, needs to have.
 */
interface PersoNailit_Element_Defaults_Interface {

	/**
	 * This element's default values — the central "truth", also used
	 * by the element's own sanitize() and render_frontend(). This is
	 * the method PersoNailit_Settings::get_element_default() calls as
	 * the last resort in its cascade, when nothing is saved in
	 * 'personailit_element_defaults' for this key.
	 *
	 * @return array Simple key => value array.
	 */
	public function get_default_settings();

	/**
	 * Returns this element's defaults config field definitions, in the
	 * same format PersoNailit_Field_Renderer understands
	 * (id/name/type/label/description/options/custom_attributes...),
	 * but with its own naming convention — distinct from the one used
	 * in get_fields() for the "product" context:
	 *
	 * id   => 'personailit_defaults_{type}_{key}'
	 * name => 'personailit_element_defaults[{type}][{key}]'
	 *
	 * @param array $values Default values currently saved for this element.
	 * @return array
	 */
	public function get_default_settings_fields( $values = array() );

	/**
	 * Sanitizes the raw data from the Element Settings screen's
	 * $_POST, before it's saved to the 'personailit_element_defaults'
	 * option.
	 *
	 * Must apply exactly the same validation rules sanitize() uses per
	 * product (the same allowed options, the same limits), so a
	 * default can never be more "permissive" than what would be
	 * accepted at the product level.
	 *
	 * @param array $raw_settings Raw data (already wp_unslash-ed).
	 * @return array
	 */
	public function sanitize_default_settings( $raw_settings );
}
