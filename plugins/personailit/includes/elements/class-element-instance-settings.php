<?php
/**
 * Instance-level "Advanced" settings — shared between elements.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Advanced" panel shown below an element's admin-label, in the
 * product editor. Stores configuration PER INSTANCE (i.e. per element,
 * within ONE specific product) — none of this is shared between
 * products. Not to be confused with PersoNailit_Settings, which
 * handles the GLOBAL defaults per element type ("Element Settings"
 * screen).
 *
 * Frontend read cascade, from most to least specific:
 * 1) this instance (what's saved here);
 * 2) the type's global default (PersoNailit_Settings::resolve_element_default);
 * 3) the element's factory default (get_default_settings()).
 * This file only handles level 1 — the other two already existed.
 *
 * Starts out with 3 fields common to Color and Box (show/hide title,
 * custom title, description). Designed to grow: an element with its
 * OWN advanced fields (e.g. 'box_size' on Box) passes an extra
 * callback to render_panel() — no need to touch the panel itself,
 * just add ITS OWN rows inside it.
 */
class PersoNailit_Element_Instance_Settings {

	/**
	 * Defaults for the common fields, used when the key hasn't been
	 * saved yet (new element, not yet saved). Note: the merge in
	 * with_defaults() uses array_key_exists (not empty()) — once 'no'
	 * has been explicitly saved, that has to keep holding, it can't
	 * fall back to 'yes' again.
	 *
	 * @return array
	 */
	private static function get_defaults() {
		return array(
			'show_title'      => 'yes',
			'title_override'  => '',
			'description'     => '',
			'show_in_listing' => 'no',
		);
	}

	/**
	 * Fills $values with the defaults above for any keys not already
	 * present — same "explicit save counts" logic already used in
	 * PersoNailit_Settings::get_element_default().
	 *
	 * @param array $values Values already saved for this instance (may be empty).
	 * @return array
	 */
	private static function with_defaults( $values ) {

		$values = (array) $values;

		foreach ( self::get_defaults() as $key => $default_value ) {
			if ( ! array_key_exists( $key, $values ) ) {
				$values[ $key ] = $default_value;
			}
		}

		return $values;
	}

	/**
	 * Definition of the 3 common fields, for PersoNailit_Field_Renderer.
	 * The NAME follows the same convention already used by each
	 * element's "Required" field (_personailit_elements[$index][key])
	 * — sanitize() relies on this to read $raw_settings['show_title']
	 * directly.
	 *
	 * The ID, unlike the name, also carries the $type
	 * (_personailit_elements_{index}_{type}_show_title). This is
	 * because PersoNailit_Elements::render_all() renders the fields for
	 * ALL element types for the SAME index (only one stays visible, the
	 * others are hidden via CSS — see refreshElementFields() in
	 * products-elements.js) — without $type, two different elements
	 * that use this panel (Color and Box) would generate the same
	 * id="..." twice for the same index, which is invalid HTML and
	 * makes $('#id')/label[for] always pick up the FIRST one, not the
	 * right one. The name can stay without $type because
	 * products-elements.js disables the hidden blocks' fields before
	 * submit — see refreshElementFields() — so only the block for the
	 * actually selected type ever gets submitted.
	 *
	 * @param int|string $index Element's index in the admin form.
	 * @param string     $type  Type of the element that owns this panel ('color', 'box', ...).
	 * @return array
	 */
	public static function get_common_fields( $index, $type ) {

		$id_prefix = '_personailit_elements_' . $index . '_' . $type . '_';

		$fields = array(
			array(
				'id'          => $id_prefix . 'show_title',
				'name'        => '_personailit_elements[' . $index . '][show_title]',
				'type'        => 'checkbox',
				'label'       => __( 'Show title', 'personailit' ),
				'cbvalue'     => 'yes',
				'description' => __( 'Uncheck to hide the field title on this product only.', 'personailit' ),
			),
			array(
				'id'          => $id_prefix . 'title_override',
				'name'        => '_personailit_elements[' . $index . '][title_override]',
				'type'        => 'text',
				'label'       => __( 'Custom title', 'personailit' ),
				'placeholder' => __( 'Leave empty to use the default title', 'personailit' ),
				'description' => __( 'Overrides the title shown above this field, on this product only.', 'personailit' ),
			),
			array(
				'id'          => $id_prefix . 'description',
				'name'        => '_personailit_elements[' . $index . '][description]',
				'type'        => 'textarea',
				'rows'        => 3,
				'label'       => __( 'Description', 'personailit' ),
				'description' => __( 'Extra instructions shown under the title, on the product page.', 'personailit' ),
			),
		);

		// Only choice elements (fixed options the customer picks from)
		// can be previewed in the shop listing — asked through the
		// choice contract, never by naming a type.
		if ( PersoNailit_Combinations::get_choice_element( $type ) ) {
			$fields[] = array(
				'id'          => $id_prefix . 'show_in_listing',
				'name'        => '_personailit_elements[' . $index . '][show_in_listing]',
				'type'        => 'checkbox',
				'label'       => __( 'Show in shop listing', 'personailit' ),
				'cbvalue'     => 'yes',
				'description' => __( 'Show these options on the product image in the shop and category pages (when enabled in Global Settings). Check it on every element you want there; when none is checked, all of them are shown (up to "Max elements").', 'personailit' ),
			);
		}

		return $fields;
	}

	/**
	 * Renders the full "Advanced" panel: the toggle button (JS shared
	 * in assets/js/products/products-elements.js — see
	 * .personailit-instance-settings-toggle) and, inside it, the 3
	 * common fields via $renderer, followed by any extra fields the
	 * owning element wants to add (e.g. box size).
	 *
	 * @param PersoNailit_Field_Renderer $renderer       Renderer instance.
	 * @param int|string                 $index          Element's index in the form.
	 * @param array                      $values         Values already saved for this instance.
	 * @param string                     $type           Type of the owning element ('color', 'box', ...) — see get_common_fields().
	 * @param callable|null              $extra_callback Optional. Receives ($renderer, $index, $values)
	 *                                                    and prints extra fields inside the same panel.
	 * @return void
	 */
	public static function render_panel( $renderer, $index, $values, $type, $extra_callback = null ) {

		$values   = self::with_defaults( $values );
		$panel_id = 'personailit-instance-settings-' . $index . '-' . $type;

		echo '<button type="button" class="personailit-instance-settings-toggle" aria-expanded="false" aria-controls="' . esc_attr( $panel_id ) . '">';
		echo '<span class="personailit-instance-settings-toggle-icon" aria-hidden="true">&#9656;</span> ';
		echo esc_html__( 'Advanced', 'personailit' );
		echo '</button>';

		echo '<div class="personailit-instance-settings-panel" id="' . esc_attr( $panel_id ) . '" hidden>';

		foreach ( self::get_common_fields( $index, $type ) as $field ) {
			$renderer->render( $field, $values );
		}

		if ( is_callable( $extra_callback ) ) {
			call_user_func( $extra_callback, $renderer, $index, $values );
		}

		echo '</div>';
	}

	/**
	 * Sanitizes the 3 common fields from an instance's raw $_POST.
	 * Each element's sanitizer (Color, Box, ...) calls this and
	 * array_merge()s it into its own sanitize() return.
	 *
	 * 'show_title' follows the same rule as "Required" already used
	 * throughout the plugin: an unchecked checkbox isn't present in
	 * the POST, so the key's absence counts as 'no'.
	 *
	 * @param array $raw_settings Raw data from $_POST (already wp_unslash-ed).
	 * @return array
	 */
	public static function sanitize( $raw_settings ) {

		return array(
			'show_title'      => ( isset( $raw_settings['show_title'] ) && 'yes' === $raw_settings['show_title'] ) ? 'yes' : 'no',
			'title_override'  => isset( $raw_settings['title_override'] ) ? sanitize_text_field( $raw_settings['title_override'] ) : '',
			'description'     => isset( $raw_settings['description'] ) ? sanitize_textarea_field( $raw_settings['description'] ) : '',
			'show_in_listing' => ( isset( $raw_settings['show_in_listing'] ) && 'yes' === $raw_settings['show_in_listing'] ) ? 'yes' : 'no',
		);
	}

	/**
	 * True unless this instance explicitly has 'show_title' => 'no'
	 * saved. Older instances (saved before this panel existed) don't
	 * have the key — so the title stays visible by default, without
	 * breaking already-configured products.
	 *
	 * @param array $settings Instance's already-sanitized configuration.
	 * @return bool
	 */
	public static function is_title_visible( $settings ) {
		return ! ( isset( $settings['show_title'] ) && 'no' === $settings['show_title'] );
	}

	/**
	 * Title to show on the frontend: this instance's override, if one
	 * has been set, otherwise $fallback_title (which, from the outside,
	 * already comes with the type's global cascade / factory default
	 * already resolved — see the calls in *_frontend.php).
	 *
	 * @param array  $settings       Instance's already-sanitized configuration.
	 * @param string $fallback_title Title to use if there's no override.
	 * @return string
	 */
	public static function resolve_title( $settings, $fallback_title ) {

		if ( ! empty( $settings['title_override'] ) ) {
			return $settings['title_override'];
		}

		return $fallback_title;
	}

	/**
	 * This instance's description, or '' if it hasn't been filled in
	 * (in that case, the caller shouldn't print anything).
	 *
	 * @param array $settings Instance's already-sanitized configuration.
	 * @return string
	 */
	public static function get_description( $settings ) {
		return isset( $settings['description'] ) ? $settings['description'] : '';
	}
}
