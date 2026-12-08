<?php
/**
 * Color swatches element.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This class's admin/sanitize/frontend responsibilities are split
// across dedicated collaborators — same split as
// PersoNailit_Element_Box. This file keeps only the "glue": the
// methods PersoNailit_Elements::get_elements() needs to call directly
// on this instance (via glob(), see includes/class-elements.php),
// each delegating to the right collaborator.
//
// The collaborators live in includes/elements/color/class/ (more than
// 2 PHP files of the same kind already justifies its own folder) —
// this file HAS to stay here, at the root of
// includes/elements/color/, because it's the only one
// PersoNailit_Elements's glob() looks for (pattern
// includes/elements/*/class-element-*.php).
require_once __DIR__ . '/../class-element-instance-settings.php';
require_once __DIR__ . '/../class-element-choice-interface.php';
require_once __DIR__ . '/../class-element-choice-values.php';
require_once __DIR__ . '/class/class-element-color-admin.php';
require_once __DIR__ . '/class/class-element-color-sanitizer.php';
require_once __DIR__ . '/class/class-element-color-frontend.php';
require_once __DIR__ . '/class/class-element-color-choices.php';

/**
 * Element that presents a set of clickable colors to the customer,
 * each linked to an image (e.g. product photos in each color).
 * Clicking a color changes the preview image (via JS).
 */
class PersoNailit_Element_Color implements PersoNailit_Element_Interface, PersoNailit_Element_Defaults_Interface, PersoNailit_Element_Choice_Interface {

	/**
	 * @var PersoNailit_Element_Color_Admin
	 */
	private $admin;

	/**
	 * @var PersoNailit_Element_Color_Sanitizer
	 */
	private $sanitizer;

	/**
	 * @var PersoNailit_Element_Color_Frontend
	 */
	private $frontend;

	/**
	 * @var PersoNailit_Element_Color_Choices
	 */
	private $choices;

	/**
	 * The 4 collaborators receive $this (see their constructors) so
	 * they can call back get_type()/get_label()/get_fields()/
	 * get_default_settings() — the only methods that stay right here,
	 * since they're small, have no HTML or validation logic, and are
	 * needed by all of them.
	 */
	public function __construct() {
		$this->admin     = new PersoNailit_Element_Color_Admin( $this );
		$this->sanitizer = new PersoNailit_Element_Color_Sanitizer( $this );
		$this->frontend  = new PersoNailit_Element_Color_Frontend( $this );
		$this->choices   = new PersoNailit_Element_Color_Choices( $this );
	}

	/**
	 * This element's technical identifier.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'color';
	}

	/**
	 * Name shown in the admin select.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Color Swatches', 'personailit' );
	}

	/**
	 * This element's default values.
	 *
	 * @return array
	 */
	public function get_default_settings() {
		return array(
			'required'            => 'no',
			'default_hex'         => '#ffffff',
			'title'               => __( 'Choose a color:', 'personailit' ),
			'title_font_size'     => 14,
			'show_selected_label' => 'yes',
			'swatch_size'         => 42,
		);
	}

	/**
	 * This element doesn't use PersoNailit_Field_Renderer for the color
	 * fields (the color list is its own repeater, with a color picker
	 * and image selector), so get_fields() only describes "Required".
	 *
	 * @param int|string $index Element's index in the admin form.
	 * @return array
	 */
	public function get_fields( $index ) {
		return array(
			array(
				'id'      => '_personailit_elements_' . $index . '_required',
				'name'    => '_personailit_elements[' . $index . '][required]',
				'type'    => 'checkbox',
				'label'   => __( 'Required', 'personailit' ),
				'cbvalue' => 'yes',
			),
		);
	}

	/**
	 * Fields for this element on the "Element Settings" screen.
	 *
	 * @param array $values Currently saved default values.
	 * @return array
	 */
	public function get_default_settings_fields( $values = array() ) {
		return $this->sanitizer->get_default_settings_fields( $values );
	}

	/**
	 * Sanitizes this element's global defaults.
	 *
	 * @param array $raw_settings Raw data (already wp_unslash-ed).
	 * @return array
	 */
	public function sanitize_default_settings( $raw_settings ) {
		return $this->sanitizer->sanitize_default_settings( $raw_settings );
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
		$this->admin->render( $renderer, $index, $values );
	}

	/**
	 * Renders the "Active color" select next to the "Type" field, in
	 * the element's header.
	 *
	 * @param int|string $index  Element's index in the form.
	 * @param array      $values Values already saved (the element's settings).
	 * @return void
	 */
	public function render_header_extra( $index, $values = array() ) {
		$this->admin->render_header_extra( $index, $values );
	}

	/**
	 * Sanitizes this element's data before saving.
	 *
	 * @param array $raw_settings Raw data from $_POST (already wp_unslash-ed).
	 * @param int   $product_id   ID of the product this element belongs to, 0 if not applicable.
	 * @return array
	 */
	public function sanitize( $raw_settings, $product_id = 0 ) {
		return $this->sanitizer->sanitize( $raw_settings, $product_id );
	}

	/**
	 * Prints the color swatches on the product page.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return void
	 */
	public function render_frontend( $element_id, $settings ) {
		$this->frontend->render_frontend( $element_id, $settings );
	}

	/**
	 * Validates the color submitted by the customer against the colors
	 * configured in the admin.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return array
	 */
	public function validate_submission( $element_id, $settings ) {
		return $this->frontend->validate_submission( $element_id, $settings );
	}

	/**
	 * PersoNailit_Element_Choice_Interface — delegates to the "choices"
	 * collaborator.
	 *
	 * @param array $settings The element's saved settings.
	 * @return array[]
	 */
	public function get_choice_values( array $settings ) {
		return $this->choices->get_choice_values( $settings );
	}
}
