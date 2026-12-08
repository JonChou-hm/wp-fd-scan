<?php
/**
 * Contract every PersoNailit element must fulfill.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface PersoNailit_Element_Interface {

	/**
	 * Unique, "technical" identifier of the element type. Used
	 * internally (saved in the DB, used in field names, etc).
	 * Example: 'text', 'image', 'date_picker'.
	 *
	 * @return string
	 */
	public function get_type();

	/**
	 * Readable name shown to the user in the admin <select>.
	 * Example: 'Text', 'Image Upload'.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Returns this element's config field definitions, in the format
	 * PersoNailit_Field_Renderer understands.
	 *
	 * @param int|string $index Element's index in the admin form.
	 * @return array
	 */
	public function get_fields( $index );

	/**
	 * Prints (echoes) the config fields in the product admin.
	 *
	 * @param PersoNailit_Field_Renderer $renderer Renderer instance.
	 * @param int|string                 $index    Element's index in the form.
	 * @param array                      $values   Values already saved (if any).
	 * @return void
	 */
	public function render( $renderer, $index, $values = array() );

	/**
	 * Sanitizes the raw data from $_POST before it's saved as post
	 * meta. Each element knows best how to validate its own fields.
	 *
	 * @param array $raw_settings Raw data (already wp_unslash-ed).
	 * @return array Clean data, ready to save.
	 */
	public function sanitize( $raw_settings );

	/**
	 * Prints (echoes) this element's field on the product page, for
	 * the customer to fill in. The element is responsible for
	 * generating its own field name/id based on $element_id, so
	 * several elements of the same type on the same product are
	 * supported.
	 *
	 * Naming convention: personailit[{element_id}][...]
	 *
	 * @param string $element_id Stable element id (e.g. 'pi_abc123').
	 * @param array  $settings   Element's already-sanitized configuration (saved in the admin).
	 * @return void
	 */
	public function render_frontend( $element_id, $settings );

	/**
	 * Validates and sanitizes what the customer submitted for this
	 * element (via $_POST or $_FILES, depending on the type), before
	 * it goes to the cart.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Element's already-sanitized configuration.
	 * @return array {
	 *     @type bool   $valid Whether the submission passed validation.
	 *     @type mixed  $value Clean value, ready to save on the cart (if $valid).
	 *     @type string $error Error message to show the customer (if !$valid).
	 * }
	 */
	public function validate_submission( $element_id, $settings );
}
