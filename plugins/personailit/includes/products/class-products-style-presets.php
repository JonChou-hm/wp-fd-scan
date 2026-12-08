<?php
/**
 * Product "Element Sets" (style presets) UI + AJAX save handler
 * for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Third collaborator of the product panel, alongside
 * PersoNailit_Products_Elements and PersoNailit_Products_Combinations
 * (see PersoNailit_Products's docblock for the reasoning behind the
 * split).
 *
 * Lets a product's CURRENT element list (even if not yet saved) be
 * saved as a reusable "set", and a saved set added to another
 * product's elements — so the same elements (text, color, box) don't
 * need to be recreated every time several products share the same
 * personalization style.
 *
 * Design:
 * - "Save Element Set" is the only operation that needs a server
 *   round-trip (AJAX): it reads the form's current state (via
 *   PersoNailit_Products_Elements::sanitize_submitted_elements(),
 *   reusing the SAME validation used when saving the product) and
 *   persists it in PersoNailit_Style_Presets.
 * - "Add Set" does NOT need AJAX: each set's HTML is already sent to
 *   the page on load, with the same "__INDEX__" template used by "Add
 *   Element" (see #personailit-element-template in
 *   PersoNailit_Products::add_product_panel()) — but stored as inert
 *   TEXT in an empty <span>'s data-template attribute, never as real,
 *   hidden DOM elements (see render_preset_template_markup()). This
 *   keeps an unapplied set's elements from being picked up by the
 *   plugin's global selectors (sortable, "Active Color/Box" selects,
 *   Combinations cards, etc.) or rewritten by initializers like the
 *   color picker before they're even used. The JS only extracts the
 *   HTML from the attribute and turns it into real DOM the moment the
 *   set is actually applied (see applyStylePreset() in products.js),
 *   then reusing all the re-indexing/initialization logic that
 *   already exists there.
 */
class PersoNailit_Products_Style_Presets {

	/**
	 * Nonce action for the "Save Element Set" AJAX request.
	 *
	 * @var string
	 */
	const SAVE_PRESET_NONCE_ACTION = 'personailit_save_style_preset';

	/**
	 * Existing "Elements" collaborator, injected to reuse
	 * render_element() (rendering each set's hidden templates) and
	 * sanitize_submitted_elements() (validating what will be saved
	 * into a new set).
	 *
	 * @var PersoNailit_Products_Elements
	 */
	private $elements;

	/**
	 * @param PersoNailit_Products_Elements $elements Existing "Elements" collaborator.
	 */
	public function __construct( PersoNailit_Products_Elements $elements ) {
		$this->elements = $elements;
	}

	/**
	 * Renders the "Save Element Set" / "Add Set" bar at the top of the
	 * product's element list, and the hidden templates (one per saved
	 * set) the JS clones when applying one.
	 *
	 * @return void
	 */
	public function render_ui() {

		$presets = PersoNailit_Style_Presets::get_presets();

		echo '<div class="personailit-style-presets-row">';

		echo '<button
			type="button"
			class="button personailit-save-style-preset"
			data-nonce="' . esc_attr( wp_create_nonce( self::SAVE_PRESET_NONCE_ACTION ) ) . '">';
		esc_html_e( 'Save Element Set', 'personailit' );
		echo '</button>';

		echo '<span class="personailit-style-preset-apply">';

		echo '<select class="personailit-style-preset-select">';
		echo '<option value="">' . esc_html__( '— Choose a set —', 'personailit' ) . '</option>';

		foreach ( $presets as $preset ) {
			echo '<option value="' . esc_attr( $preset['id'] ) . '">' . esc_html( $preset['name'] ) . '</option>';
		}

		echo '</select>';

		echo '<button type="button" class="button personailit-apply-style-preset">';
		esc_html_e( 'Add Set', 'personailit' );
		echo '</button>';

		echo '</span>';

		echo '<span class="personailit-style-preset-notice notice-inline" style="display:none;"></span>';

		echo '</div>';

		$this->render_preset_templates( $presets );
	}

	/**
	 * Renders one block per saved set, with its elements' HTML (index
	 * "__INDEX__", exactly like "Add Element"'s template) stored as
	 * INERT TEXT in the data-template attribute — never as real DOM
	 * elements. The JS reads these blocks by data-preset-id when "Add
	 * Set" is clicked, and only then does the HTML become live DOM
	 * (see applyStylePreset() in products.js).
	 *
	 * This is deliberate, not just for ordering/numbering: a set's
	 * elements use the plugin's SAME global selectors
	 * (.personailit-element, .personailit-color-admin,
	 * .personailit-box-admin, etc.). If they existed as real divs just
	 * hidden by CSS, sortable, the "Active Color/Box" selects and other
	 * global initializers would pick them up by mistake — and worse,
	 * initializers like the color picker REWRITE the HTML of the input
	 * they initialize, so the template would stop being a clean
	 * template after the page's first load.
	 *
	 * @param array $presets Saved sets (PersoNailit_Style_Presets::get_presets()).
	 * @return void
	 */
	private function render_preset_templates( $presets ) {

		echo '<div class="personailit-style-preset-templates">';

		foreach ( $presets as $preset ) {
			echo $this->render_preset_template_markup( $preset ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped below.
		}

		echo '</div>';
	}

	/**
	 * Wrapper (no DOM children) for ONE set: an empty <span> with its
	 * id and its elements' HTML held in the data-template attribute,
	 * escaped like any other attribute (esc_attr handles quotes and
	 * the like — the value is never interpreted as HTML while it sits
	 * in there). Reused both on a normal page load
	 * (render_preset_templates()) and in ajax_save_preset()'s response,
	 * so a set that was just saved is already available for "Add Set"
	 * without reloading the page.
	 *
	 * @param array $preset A set (id, name, elements).
	 * @return string
	 */
	private function render_preset_template_markup( $preset ) {

		return '<span'
			. ' class="personailit-style-preset-template"'
			. ' data-preset-id="' . esc_attr( $preset['id'] ) . '"'
			. ' data-template="' . esc_attr( $this->render_preset_elements_markup( $preset['elements'] ) ) . '"'
			. '></span>';
	}

	/**
	 * HTML of a set's elements, with "__INDEX__" as the index — the
	 * same thing render_element() already produces for "Add Element".
	 * Never echoed directly by this class: it only serves as the value
	 * for the data-template attribute in render_preset_template_markup(),
	 * to guarantee this text never ends up as live DOM here.
	 *
	 * @param array $elements Set's elements.
	 * @return string
	 */
	private function render_preset_elements_markup( $elements ) {

		ob_start();

		foreach ( $elements as $element ) {
			$this->elements->render_element( $element, '__INDEX__' );
		}

		return ob_get_clean();
	}

	/**
	 * AJAX handler for "Save Element Set". Reads the form's CURRENT
	 * state (not yet saved on the product) and persists it as a new
	 * set, with the name chosen by the user.
	 *
	 * Note: since there's no real product associated here, the combo-
	 * driven fields disabled by active Combinations (color/box price
	 * and image — see PersoNailit_Element_Color::sanitize()) aren't
	 * preserved from anything already saved; the set stores whatever is
	 * visible/active in the form at the moment it's saved.
	 *
	 * @return void
	 */
	public function ajax_save_preset() {

		check_ajax_referer( self::SAVE_PRESET_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You are not allowed to do this.', 'personailit' ) ),
				403
			);
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( '' === $name ) {
			wp_send_json_error(
				array(
					'code'    => 'empty_name',
					'message' => __( 'Please enter a name for the set.', 'personailit' ),
				),
				400
			);
		}

		if ( PersoNailit_Style_Presets::name_exists( $name ) ) {
			wp_send_json_error(
				array(
					'code'    => 'duplicate_name',
					'message' => __( 'A set with this name already exists. Please choose another name.', 'personailit' ),
				),
				400
			);
		}

		$sanitized = $this->elements->sanitize_submitted_elements( 0 );

		if ( empty( $sanitized ) ) {
			wp_send_json_error(
				array(
					'code'    => 'empty_elements',
					'message' => __( 'There are no elements to save yet.', 'personailit' ),
				),
				400
			);
		}

		$preset_id = PersoNailit_Style_Presets::save_preset( $name, $sanitized );

		wp_send_json_success(
			array(
				'preset_id'     => $preset_id,
				'name'          => $name,
				'template_html' => $this->render_preset_template_markup(
					array(
						'id'       => $preset_id,
						'elements' => $sanitized,
					)
				),
				'message'       => __( 'Set saved.', 'personailit' ),
			)
		);
	}
}
