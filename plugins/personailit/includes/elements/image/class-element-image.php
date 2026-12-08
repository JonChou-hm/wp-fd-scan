<?php
/**
 * Image element.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PersoNailit_Element_Image implements PersoNailit_Element_Interface, PersoNailit_Element_Defaults_Interface {

	/**
	 * Valid options for 'allowed_types'. Shared between sanitize() (per
	 * product) and sanitize_default_settings() (global defaults).
	 *
	 * Each key is an independent toggle button — 'allowed_types' is
	 * stored as an array (one or more of these keys), not a single
	 * string. There's no "any/all" option: by default every button is
	 * active, and the user turns off the ones they don't want.
	 *
	 * @var array<string,string>
	 */
	private const ALLOWED_TYPES_OPTIONS = array(
		'png' => 'PNG',
		'jpg' => 'JPG / JPEG',
		'gif' => 'GIF',
		// SVG removed by default: without content sanitization it's an
		// XSS vector, and WordPress core already blocks this mime type
		// in wp_handle_upload() by default. See
		// PersoNailit_Upload::ALLOWED_TYPES_MAP.
		'pdf' => 'PDF',
	);

	/**
	 * This element's technical identifier.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'image';
	}

	/**
	 * Name shown in the admin select.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Image Upload', 'personailit' );
	}

	/**
	 * This element's default values.
	 *
	 * 'max_size_hint' always reflects
	 * PersoNailit_Upload::get_default_max_size_mb(), so the hint shown
	 * on the frontend can never drift from the limit actually enforced
	 * during upload validation.
	 *
	 * @return array
	 */
	public function get_default_settings() {
		return array(
			'required'           => 'no',
			'max_size'           => '',
			'max_size_hint'      => PersoNailit_Upload::get_default_max_size_mb(),
			'allowed_types'      => array_keys( self::ALLOWED_TYPES_OPTIONS ),
			'multiple'           => 'no',
			'dropzone_cta'       => __( 'Choose a file', 'personailit' ),
			'dropzone_drag_hint' => __( 'or drag it here', 'personailit' ),
		);
	}

	/**
	 * Fields for this element on the "Element Settings" screen.
	 *
	 * @param array $values Currently saved default values.
	 * @return array
	 */
	public function get_default_settings_fields( $values = array() ) {

		$type = $this->get_type();

		return array(
			array(
				'id'                => 'personailit_defaults_' . $type . '_max_size',
				'name'              => 'personailit_element_defaults[' . $type . '][max_size]',
				'type'              => 'number',
				'label'             => __( 'Default Maximum File Size (MB)', 'personailit' ),
				'description'       => __( 'Used when a product does not set its own maximum size.', 'personailit' ),
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => '1',
					'step' => '1',
				),
			),
			array(
				'id'      => 'personailit_defaults_' . $type . '_allowed_types',
				'name'    => 'personailit_element_defaults[' . $type . '][allowed_types][]',
				'type'    => 'button_group',
				'label'   => __( 'Default Allowed File Types', 'personailit' ),
				'description' => __( 'All active by default; click a type to turn it off.', 'personailit' ),
				'desc_tip'    => true,
				'options' => self::ALLOWED_TYPES_OPTIONS,
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_dropzone_cta',
				'name'        => 'personailit_element_defaults[' . $type . '][dropzone_cta]',
				'type'        => 'text',
				'label'       => __( 'Default "Choose File" Text', 'personailit' ),
				'description' => __( 'E.g. "Choose a file".', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_dropzone_drag_hint',
				'name'        => 'personailit_element_defaults[' . $type . '][dropzone_drag_hint]',
				'type'        => 'text',
				'label'       => __( 'Default "Drag Here" Text', 'personailit' ),
				'description' => __( 'E.g. "or drag it here".', 'personailit' ),
				'desc_tip'    => true,
			),
		);
	}

	/**
	 * Sanitizes this element's global defaults. Uses exactly the same
	 * valid options as sanitize() (per product).
	 *
	 * @param array $raw_settings Raw data (already wp_unslash-ed).
	 * @return array
	 */
	public function sanitize_default_settings( $raw_settings ) {

		$fallback = $this->get_default_settings();

		return array(
			'max_size'           => isset( $raw_settings['max_size'] ) && '' !== $raw_settings['max_size']
				? absint( $raw_settings['max_size'] )
				: $fallback['max_size_hint'],
			'allowed_types'      => $this->sanitize_allowed_types( isset( $raw_settings['allowed_types'] ) ? $raw_settings['allowed_types'] : null, $fallback['allowed_types'] ),
			'dropzone_cta'       => isset( $raw_settings['dropzone_cta'] ) && '' !== trim( $raw_settings['dropzone_cta'] )
				? sanitize_text_field( $raw_settings['dropzone_cta'] )
				: $fallback['dropzone_cta'],
			'dropzone_drag_hint' => isset( $raw_settings['dropzone_drag_hint'] ) && '' !== trim( $raw_settings['dropzone_drag_hint'] )
				? sanitize_text_field( $raw_settings['dropzone_drag_hint'] )
				: $fallback['dropzone_drag_hint'],
		);
	}

	/**
	 * Sanitizes the 'allowed_types' value coming from $_POST (toggle
	 * button group, name ending in "[]"): filters down to valid keys
	 * and falls back if it ends up empty (no button active, or nothing
	 * sent) — an element with no allowed type would block every
	 * upload, which is never the intent here.
	 *
	 * @param mixed $raw_value Raw value from $_POST['allowed_types'] (array expected).
	 * @param array $fallback  Value to use when $raw_value is invalid or ends up empty.
	 * @return array
	 */
	private function sanitize_allowed_types( $raw_value, $fallback ) {

		if ( ! is_array( $raw_value ) ) {
			return $fallback;
		}

		$valid = array_values(
			array_intersect(
				array_unique( $raw_value ),
				array_keys( self::ALLOWED_TYPES_OPTIONS )
			)
		);

		return empty( $valid ) ? $fallback : $valid;
	}

	/**
	 * Renders the "Extra price" field next to the "Type" select, in the
	 * element's header. Same mechanism used by color/box/text
	 * (render_header_extra + the div.personailit-element-header-extra
	 * already handled generically in class-products.php).
	 *
	 * @param int|string $index  Element's index in the form.
	 * @param array      $values Values already saved (the element's settings).
	 * @return void
	 */
	public function render_header_extra( $index, $values = array() ) {

		$extra_price = isset( $values['extra_price'] ) && '' !== $values['extra_price'] ? $values['extra_price'] : '';

		echo '<span class="personailit-extra-price-field">';
		echo '<label for="_personailit_extra_price_image_' . esc_attr( $index ) . '">' . esc_html__( 'Extra price', 'personailit' ) . '</label>';
		echo '<span class="personailit-extra-price-picker">';
		echo '<span class="personailit-extra-price-symbol">' . esc_html( get_woocommerce_currency_symbol() ) . '</span>';
		echo '<input type="number" step="0.01" min="0" id="_personailit_extra_price_image_' . esc_attr( $index ) . '" class="personailit-extra-price-input" name="_personailit_elements[' . esc_attr( $index ) . '][image_extra_price]" value="' . esc_attr( $extra_price ) . '" />';
		echo '</span>';
		echo '</span>';
	}

	public function get_fields( $index ) {
		return array(
			array(
				'id'      => '_personailit_elements_' . $index . '_required',
				'name'    => '_personailit_elements[' . $index . '][required]',
				'type'    => 'checkbox',
				'label'   => __( 'Required', 'personailit' ),
				'cbvalue' => 'yes',
			),
			array(
				'id'                => '_personailit_elements_' . $index . '_max_size',
				'name'              => '_personailit_elements[' . $index . '][max_size]',
				'type'              => 'number',
				'label'             => __( 'Maximum File Size (MB)', 'personailit' ),
				'description'       => __( 'Maximum upload size allowed.', 'personailit' ),
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => '1',
					'step' => '1',
				),
			),
			array(
				'id'          => '_personailit_elements_' . $index . '_allowed_types',
				'name'        => '_personailit_elements[' . $index . '][allowed_types][]',
				'type'        => 'button_group',
				'label'       => __( 'Allowed File Types', 'personailit' ),
				'description' => __( 'All active by default; click a type to turn it off.', 'personailit' ),
				'desc_tip'    => true,
				'options'     => self::ALLOWED_TYPES_OPTIONS,
			),
			array(
				'id'      => '_personailit_elements_' . $index . '_multiple',
				'name'    => '_personailit_elements[' . $index . '][multiple]',
				'type'    => 'checkbox',
				'label'   => __( 'Allow Multiple Files', 'personailit' ),
				'cbvalue' => 'yes',
			),
		);
	}

	public function render( $renderer, $index, $values = array() ) {
		foreach ( $this->get_fields( $index ) as $field ) {
			$renderer->render( $field, $values );
		}
	}

	/**
	 * Sanitizes this element's data before saving.
	 *
	 * @param array $raw_settings Raw data from $_POST (already wp_unslash-ed).
	 * @return array
	 */
	public function sanitize( $raw_settings ) {

		$type     = $this->get_type();
		$defaults = $this->get_default_settings();

		return array(
			'required'      => isset( $raw_settings['required'] ) ? 'yes' : 'no',
			'extra_price'   => isset( $raw_settings['image_extra_price'] ) && '' !== $raw_settings['image_extra_price']
				? wc_format_decimal( $raw_settings['image_extra_price'] )
				: '',
			'max_size'      => isset( $raw_settings['max_size'] ) && '' !== $raw_settings['max_size']
				? absint( $raw_settings['max_size'] )
				: PersoNailit_Settings::resolve_element_default( $type, 'max_size', $defaults['max_size'] ),
			'allowed_types' => $this->sanitize_allowed_types(
				isset( $raw_settings['allowed_types'] ) ? $raw_settings['allowed_types'] : null,
				PersoNailit_Settings::resolve_element_default( $type, 'allowed_types', $defaults['allowed_types'] )
			),
			'multiple'      => isset( $raw_settings['multiple'] ) ? 'yes' : 'no',
		);
	}

	/**
	 * Prints the upload field on the product page.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return void
	 */
	public function render_frontend( $element_id, $settings ) {

		$field_id = 'personailit_' . $element_id;
		$required = ! empty( $settings['required'] ) && 'yes' === $settings['required'];
		$multiple = ! empty( $settings['multiple'] ) && 'yes' === $settings['multiple'];

		$field_name = $multiple
			? 'personailit[' . $element_id . '][files][]'
			: 'personailit[' . $element_id . '][file]';

		echo '<div class="personailit-field personailit-field-image" data-element-id="' . esc_attr( $element_id ) . '" data-extra-price="' . esc_attr( ! empty( $settings['extra_price'] ) ? $settings['extra_price'] : 0 ) . '">';

		if ( ! is_user_logged_in() ) {
			$this->render_login_prompt();
			echo '</div>';
			return;
		}

		$defaults = $this->get_default_settings();
		$type     = $this->get_type();

		$max_size           = isset( $settings['max_size'] ) && '' !== $settings['max_size'] ? $settings['max_size'] : $defaults['max_size_hint'];
		$dropzone_cta       = PersoNailit_Settings::resolve_element_default( $type, 'dropzone_cta', $defaults['dropzone_cta'] );
		$dropzone_drag_hint = PersoNailit_Settings::resolve_element_default( $type, 'dropzone_drag_hint', $defaults['dropzone_drag_hint'] );

		echo '<div class="personailit-dropzone" data-element-id="' . esc_attr( $element_id ) . '">';

		echo '<label class="personailit-dropzone-inner" for="' . esc_attr( $field_id ) . '">';

		echo '<span class="personailit-dropzone-icon" aria-hidden="true">';
		echo '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" xmlns="http://www.w3.org/2000/svg">';
		echo '<path d="M12 16V4M12 4L7 9M12 4l5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>';
		echo '<path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>';
		echo '</svg>';
		echo '</span>';

		echo '<span class="personailit-dropzone-text">';
		echo '<strong class="personailit-dropzone-cta">' . esc_html( $dropzone_cta ) . '</strong> ';
		echo esc_html( $dropzone_drag_hint );
		echo '</span>';

		echo '<span class="personailit-dropzone-hint">';
		printf(
			/* translators: %s: maximum file size in MB. */
			esc_html__( 'Max %s MB', 'personailit' ),
			esc_html( $max_size )
		);
		if ( ! empty( $settings['extra_price'] ) ) {
			echo ' <span class="personailit-extra-price-note">(+ ';
			echo wp_kses_post( wc_price( $settings['extra_price'] ) );
			echo ')</span>';
		}
		echo '</span>';

		echo '<input';
		echo ' type="file"';
		echo ' class="personailit-file-input"';
		echo ' id="' . esc_attr( $field_id ) . '"';
		echo ' name="' . esc_attr( $field_name ) . '"';
		echo ' accept="' . esc_attr( $this->get_accept_attribute( isset( $settings['allowed_types'] ) ? $settings['allowed_types'] : array_keys( self::ALLOWED_TYPES_OPTIONS ) ) ) . '"';
		echo $multiple ? ' multiple' : '';
		echo $required ? ' required' : '';
		echo ' />';

		echo '</label>';

		echo '</div>'; // .personailit-dropzone

		echo '<div class="personailit-file-chips" data-element-id="' . esc_attr( $element_id ) . '"></div>';

		echo '</div>';
	}

	/**
	 * Validates and processes the customer's upload submission.
	 *
	 * Delegates the heavy lifting (extension/size validation, copying
	 * to the temp folder) to the PersoNailit_Upload service, which
	 * already knows how to handle the multidimensional array the name
	 * "personailit[element_id][file]" (or "[files][]" when 'multiple'
	 * is on) produces in $_FILES.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return array
	 */
	public function validate_submission( $element_id, $settings ) {

		$required = ! empty( $settings['required'] ) && 'yes' === $settings['required'];
		$multiple = ! empty( $settings['multiple'] ) && 'yes' === $settings['multiple'];

		$result = PersoNailit_Upload::process_element_upload( $element_id, $settings );

		if ( ! $result['valid'] ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => $result['error'],
			);
		}

		if ( empty( $result['files'] ) ) {

			if ( $required ) {
				return array(
					'valid' => false,
					'value' => '',
					'error' => __( 'Please select a file to upload.', 'personailit' ),
				);
			}

			return array(
				'valid' => true,
				'value' => null,
				'error' => '',
			);
		}

		// A single file field: returns the file directly. A multiple
		// field: returns the full list of files.
		$value = $multiple ? $result['files'] : $result['files'][0];

		return array(
			'valid'       => true,
			'value'       => $value,
			'price_extra' => ! empty( $settings['extra_price'] ) ? (float) $settings['extra_price'] : 0,
			'error'       => '',
		);
	}

	/**
	 * Shows a login prompt instead of the upload field.
	 *
	 * @return void
	 */
	private function render_login_prompt() {

		$login_url = wc_get_page_permalink( 'myaccount' );

		echo '<div class="personailit-login-prompt">';
		echo '<p>' . esc_html__( 'You need to be logged in to upload files.', 'personailit' ) . '</p>';
		echo '<a class="button personailit-login-link" href="' . esc_url( $login_url ) . '">';
		echo esc_html__( 'Login', 'personailit' );
		echo '</a>';
		echo '</div>';
	}

	/**
	 * Converts the allowed file types (array of ALLOWED_TYPES_OPTIONS
	 * keys) into an HTML accept attribute — joins the mime types of
	 * every active type, comma-separated.
	 *
	 * @param array $allowed_types Types configured in the admin.
	 * @return string
	 */
	private function get_accept_attribute( $allowed_types ) {

		$map = array(
			'png' => 'image/png',
			'jpg' => 'image/jpeg',
			'gif' => 'image/gif',
			'pdf' => 'application/pdf',
		);

		if ( ! is_array( $allowed_types ) || empty( $allowed_types ) ) {
			return implode( ',', $map );
		}

		$mimes = array();

		foreach ( $allowed_types as $type ) {
			if ( isset( $map[ $type ] ) ) {
				$mimes[] = $map[ $type ];
			}
		}

		return empty( $mimes ) ? implode( ',', $map ) : implode( ',', $mimes );
	}
}
