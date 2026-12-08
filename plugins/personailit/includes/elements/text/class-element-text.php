<?php
/**
 * Text element.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PersoNailit_Element_Text implements PersoNailit_Element_Interface, PersoNailit_Element_Defaults_Interface {

	/**
	 * Valid options for 'allowed_chars'. Shared between sanitize()
	 * (per product) and sanitize_default_settings() (global defaults),
	 * so the two can never disagree on what counts as a valid option.
	 *
	 * @var string[]
	 */
	private const ALLOWED_CHARS_OPTIONS = array( 'all', 'letters', 'numbers' );

	/**
	 * Valid options for 'text_transform'. See the note on ALLOWED_CHARS_OPTIONS.
	 *
	 * @var string[]
	 */
	private const TEXT_TRANSFORM_OPTIONS = array( 'none', 'uppercase', 'lowercase', 'capitalize' );

	/**
	 * Technical identifier for this element.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'text';
	}

	/**
	 * Name shown in the admin select dropdown.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Text', 'personailit' );
	}

	/**
	 * Default values for this element.
	 *
	 * The single source of truth for these defaults. sanitize() and
	 * render_frontend() always come here for them — these values should
	 * never be hardcoded again elsewhere in the logic. In the future,
	 * this is the method the admin defaults screen (and
	 * PersoNailit_Settings) will consult as the last resort of the
	 * cascade.
	 *
	 * @return array
	 */
	public function get_default_settings() {
		return array(
			'required'       => 'no',
			'max_characters' => '',
			'placeholder'    => '',
			'allowed_chars'  => 'all',
			'text_transform' => 'none',
			'label'          => __( 'Write your text:', 'personailit' ),
			'instructions'   => '',
		);
	}

	/**
	 * Fields for the "Element Settings" screen for this element.
	 * Reuses PersoNailit_Field_Renderer — same field shape as
	 * get_fields(), but with id/name following the global-defaults
	 * convention (no product index).
	 *
	 * @param array $values Currently saved default values.
	 * @return array
	 */
	public function get_default_settings_fields( $values = array() ) {

		$type = $this->get_type();

		return array(
			array(
				'id'          => 'personailit_defaults_' . $type . '_placeholder',
				'name'        => 'personailit_element_defaults[' . $type . '][placeholder]',
				'type'        => 'text',
				'label'       => __( 'Default Placeholder', 'personailit' ),
				'description' => __( 'Used when a product does not set its own placeholder.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_label',
				'name'        => 'personailit_element_defaults[' . $type . '][label]',
				'type'        => 'text',
				'label'       => __( 'Default Field Label', 'personailit' ),
				'description' => __( 'Text shown above the field on the product page (e.g. "Write your text:").', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => 'personailit_defaults_' . $type . '_instructions',
				'name'        => 'personailit_element_defaults[' . $type . '][instructions]',
				'type'        => 'text',
				'label'       => __( 'Default Instructions', 'personailit' ),
				'description' => __( 'Text shown below the field on the product page. Only displayed when not empty.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'      => 'personailit_defaults_' . $type . '_allowed_chars',
				'name'    => 'personailit_element_defaults[' . $type . '][allowed_chars]',
				'type'    => 'select',
				'label'   => __( 'Default Allowed Characters', 'personailit' ),
				'options' => array(
					'all'     => 'Any',
					'letters' => 'Letters only',
					'numbers' => 'Numbers only',
				),
			),
			array(
				'id'      => 'personailit_defaults_' . $type . '_text_transform',
				'name'    => 'personailit_element_defaults[' . $type . '][text_transform]',
				'type'    => 'select',
				'label'   => __( 'Default Text Transform', 'personailit' ),
				'options' => array(
					'none'       => 'None',
					'uppercase'  => 'UPPERCASE',
					'lowercase'  => 'lowercase',
					'capitalize' => 'Capitalize',
				),
			),
		);
	}

	/**
	 * Sanitizes this element's global defaults. Uses exactly the same
	 * valid options as sanitize() (per product), so a default can never
	 * be more permissive than what the product would allow.
	 *
	 * @param array $raw_settings Raw data (already passed through wp_unslash).
	 * @return array
	 */
	public function sanitize_default_settings( $raw_settings ) {

		$fallback = $this->get_default_settings();

		return array(
			'placeholder'    => isset( $raw_settings['placeholder'] )
				? sanitize_text_field( $raw_settings['placeholder'] )
				: $fallback['placeholder'],
			'label'          => isset( $raw_settings['label'] ) && '' !== trim( $raw_settings['label'] )
				? sanitize_text_field( $raw_settings['label'] )
				: $fallback['label'],
			'instructions'   => isset( $raw_settings['instructions'] )
				? sanitize_text_field( $raw_settings['instructions'] )
				: $fallback['instructions'],
			'allowed_chars'  => isset( $raw_settings['allowed_chars'] ) && in_array( $raw_settings['allowed_chars'], self::ALLOWED_CHARS_OPTIONS, true )
				? $raw_settings['allowed_chars']
				: $fallback['allowed_chars'],
			'text_transform' => isset( $raw_settings['text_transform'] ) && in_array( $raw_settings['text_transform'], self::TEXT_TRANSFORM_OPTIONS, true )
				? $raw_settings['text_transform']
				: $fallback['text_transform'],
		);
	}

	/**
	 * Renders the "Extra price" field next to the "Type" select, in the
	 * element's header — same field the Image Upload element has (see
	 * PersoNailit_Element_Image::render_header_extra()).
	 *
	 * The input is named "text_extra_price" (not just "extra_price")
	 * because every type's header extra is rendered for the same index
	 * and only hidden with CSS, so all of them are submitted — each type
	 * needs its own key to never read another type's value.
	 *
	 * @param int|string $index  Element's index in the form.
	 * @param array      $values Values already saved (the element's settings).
	 * @return void
	 */
	public function render_header_extra( $index, $values = array() ) {

		$extra_price = isset( $values['extra_price'] ) && '' !== $values['extra_price'] ? $values['extra_price'] : '';

		echo '<span class="personailit-extra-price-field">';
		echo '<label for="_personailit_extra_price_text_' . esc_attr( $index ) . '">' . esc_html__( 'Extra price', 'personailit' ) . '</label>';
		echo '<span class="personailit-extra-price-picker">';
		echo '<span class="personailit-extra-price-symbol">' . esc_html( get_woocommerce_currency_symbol() ) . '</span>';
		echo '<input type="number" step="0.01" min="0" id="_personailit_extra_price_text_' . esc_attr( $index ) . '" class="personailit-extra-price-input" name="_personailit_elements[' . esc_attr( $index ) . '][text_extra_price]" value="' . esc_attr( $extra_price ) . '" />';
		echo '</span>';
		echo '</span>';
	}

	public function get_fields( $index ) {
		return array(
			array(
				'id'          => '_personailit_elements_' . $index . '_required',
				'name'        => '_personailit_elements[' . $index . '][required]',
				'type'        => 'checkbox',
				'label'       => __( 'Required', 'personailit' ),
				'description' => __( 'Customer must fill this field before add to cart.', 'personailit' ),
				'cbvalue'     => 'yes',
			),
			array(
				'id'                => '_personailit_elements_' . $index . '_max_characters',
				'name'              => '_personailit_elements[' . $index . '][max_characters]',
				'type'              => 'number',
				'label'             => __( 'Maximum Characters', 'personailit' ),
				'description'       => __( 'Maximum number of characters allowed.', 'personailit' ),
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => '1',
					'step' => '1',
				),
			),
			array(
				'id'          => '_personailit_elements_' . $index . '_label',
				'name'        => '_personailit_elements[' . $index . '][label]',
				'type'        => 'text',
				'label'       => __( 'Field Label', 'personailit' ),
				'description' => __( 'Text shown above the field on the product page (e.g. "Write your text:"). Leave empty to use the default.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => '_personailit_elements_' . $index . '_placeholder',
				'name'        => '_personailit_elements[' . $index . '][placeholder]',
				'type'        => 'text',
				'label'       => __( 'Placeholder', 'personailit' ),
				'description' => __( 'Placeholder text shown in the input field.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => '_personailit_elements_' . $index . '_instructions',
				'name'        => '_personailit_elements[' . $index . '][instructions]',
				'type'        => 'text',
				'label'       => __( 'Instructions', 'personailit' ),
				'description' => __( 'Text shown below the field on the product page. Only displayed when not empty. Leave empty to use the default.', 'personailit' ),
				'desc_tip'    => true,
			),
			array(
				'id'          => '_personailit_elements_' . $index . '_allowed_chars',
				'name'        => '_personailit_elements[' . $index . '][allowed_chars]',
				'type'        => 'select',
				'label'       => __( 'Allowed Characters', 'personailit' ),
				'description' => __( 'Restrict what the user can type.', 'personailit' ),
				'desc_tip'    => true,
				'options'     => array(
					'all'     => 'Any',
					'letters' => 'Letters only',
					'numbers' => 'Numbers only',
				),
			),
			array(
				'id'      => '_personailit_elements_' . $index . '_text_transform',
				'name'    => '_personailit_elements[' . $index . '][text_transform]',
				'type'    => 'select',
				'label'   => __( 'Text Transform', 'personailit' ),
				'options' => array(
					'none'       => 'None',
					'uppercase'  => 'UPPERCASE',
					'lowercase'  => 'lowercase',
					'capitalize' => 'Capitalize',
				),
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
	 * @param array $raw_settings Raw data from $_POST (already passed through wp_unslash).
	 * @return array
	 */
	public function sanitize( $raw_settings ) {

		$type     = $this->get_type();
		$defaults = $this->get_default_settings();

		return array(
			'required'       => isset( $raw_settings['required'] ) ? 'yes' : 'no',
			'extra_price'    => self::sanitize_extra_price(
				isset( $raw_settings['text_extra_price'] ) ? $raw_settings['text_extra_price'] : ''
			),
			'max_characters' => isset( $raw_settings['max_characters'] ) && '' !== $raw_settings['max_characters']
				? absint( $raw_settings['max_characters'] )
				: $defaults['max_characters'],
			'placeholder'    => isset( $raw_settings['placeholder'] )
				? sanitize_text_field( $raw_settings['placeholder'] )
				: PersoNailit_Settings::resolve_element_default( $type, 'placeholder', $defaults['placeholder'] ),
			'label'          => isset( $raw_settings['label'] ) && '' !== trim( $raw_settings['label'] )
				? sanitize_text_field( $raw_settings['label'] )
				: PersoNailit_Settings::resolve_element_default( $type, 'label', $defaults['label'] ),
			'instructions'   => isset( $raw_settings['instructions'] ) && '' !== trim( $raw_settings['instructions'] )
				? sanitize_text_field( $raw_settings['instructions'] )
				: PersoNailit_Settings::resolve_element_default( $type, 'instructions', $defaults['instructions'] ),
			'allowed_chars'  => isset( $raw_settings['allowed_chars'] ) && in_array( $raw_settings['allowed_chars'], self::ALLOWED_CHARS_OPTIONS, true )
				? $raw_settings['allowed_chars']
				: PersoNailit_Settings::resolve_element_default( $type, 'allowed_chars', $defaults['allowed_chars'] ),
			'text_transform' => isset( $raw_settings['text_transform'] ) && in_array( $raw_settings['text_transform'], self::TEXT_TRANSFORM_OPTIONS, true )
				? $raw_settings['text_transform']
				: PersoNailit_Settings::resolve_element_default( $type, 'text_transform', $defaults['text_transform'] ),
		);
	}

	/**
	 * Prints the text field on the product page.
	 *
	 * @param string $element_id Stable ID of the element.
	 * @param array  $settings   Already sanitized settings.
	 * @return void
	 */
	public function render_frontend( $element_id, $settings ) {

		$field_id   = 'personailit_' . $element_id;
		$field_name = 'personailit[' . $element_id . '][value]';

		$required    = ! empty( $settings['required'] ) && 'yes' === $settings['required'];
		$max         = isset( $settings['max_characters'] ) ? $settings['max_characters'] : '';
		$placeholder = isset( $settings['placeholder'] ) ? $settings['placeholder'] : '';
		$allowed     = isset( $settings['allowed_chars'] ) ? $settings['allowed_chars'] : 'all';
		$transform   = isset( $settings['text_transform'] ) ? $settings['text_transform'] : 'none';

		$style = '';

		switch ( $transform ) {
			case 'uppercase':
				$style = 'text-transform:uppercase;';
				break;
			case 'lowercase':
				$style = 'text-transform:lowercase;';
				break;
			case 'capitalize':
				$style = 'text-transform:capitalize;';
				break;
		}

		$extra_price = ! empty( $settings['extra_price'] ) ? (float) $settings['extra_price'] : 0;

		// data-element-id + data-extra-price are what frontend.js
		// (initExtraPricing) reads to add the extra to the displayed
		// price while the field has text.
		echo '<div class="personailit-field personailit-field-text" data-element-id="' . esc_attr( $element_id ) . '" data-extra-price="' . esc_attr( $extra_price ) . '">';

		$defaults     = $this->get_default_settings();
		$label        = isset( $settings['label'] ) && '' !== trim( $settings['label'] )
			? $settings['label']
			: PersoNailit_Settings::resolve_element_default( $this->get_type(), 'label', $defaults['label'] );
		$instructions = isset( $settings['instructions'] ) && '' !== trim( $settings['instructions'] )
			? $settings['instructions']
			: PersoNailit_Settings::resolve_element_default( $this->get_type(), 'instructions', $defaults['instructions'] );

		echo '<label class="personailit-label" for="' . esc_attr( $field_id ) . '">';
		echo esc_html( $label );
		if ( $required ) {
			echo ' <span class="personailit-required-mark" aria-hidden="true">*</span>';
		}
		if ( $extra_price > 0 ) {
			echo ' <span class="personailit-extra-price-note">(+ ';
			echo wp_kses_post( wc_price( $extra_price ) );
			echo ')</span>';
		}
		echo '</label>';

		echo '<div class="personailit-text-wrap">';

		echo '<input';
		echo ' type="text"';
		echo ' class="personailit-input personailit-text-input"';
		echo ' id="' . esc_attr( $field_id ) . '"';
		echo ' name="' . esc_attr( $field_name ) . '"';
		echo ' placeholder="' . esc_attr( $placeholder ) . '"';

		if ( '' !== $max ) {
			echo ' maxlength="' . esc_attr( $max ) . '"';
		}

		echo ' data-allowed-chars="' . esc_attr( $allowed ) . '"';
		echo $required ? ' required' : '';
		echo ' style="' . esc_attr( $style ) . '"';
		echo ' />';

		if ( '' !== $max ) {
			echo '<span class="personailit-char-counter" data-max="' . esc_attr( $max ) . '" aria-live="polite">';
			echo '<span class="personailit-char-counter-current">0</span>/' . esc_html( $max );
			echo '</span>';
		}

		echo '</div>'; // .personailit-text-wrap

		if ( '' !== trim( $instructions ) ) {
			echo '<p class="personailit-instructions">' . esc_html( $instructions ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Validates and sanitizes the text submitted by the customer.
	 *
	 * @param string $element_id Stable ID of the element.
	 * @param array  $settings   Already sanitized settings.
	 * @return array
	 */
	public function validate_submission( $element_id, $settings ) {

		$raw = isset( $_POST['personailit'][ $element_id ]['value'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? wp_unslash( $_POST['personailit'][ $element_id ]['value'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: '';

		$value    = sanitize_text_field( $raw );
		$required = ! empty( $settings['required'] ) && 'yes' === $settings['required'];

		if ( $required && '' === trim( $value ) ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => __( 'This field is required.', 'personailit' ),
			);
		}

		if ( '' === trim( $value ) ) {
			return array(
				'valid' => true,
				'value' => '',
				'error' => '',
			);
		}

		$allowed  = isset( $settings['allowed_chars'] ) ? $settings['allowed_chars'] : 'all';
		$patterns = array(
			'letters' => '/^[\p{L}\s]+$/u',
			'numbers' => '/^[0-9]+$/',
		);

		if ( isset( $patterns[ $allowed ] ) && ! preg_match( $patterns[ $allowed ], $value ) ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => __( 'This field contains characters that are not allowed.', 'personailit' ),
			);
		}

		$length = mb_strlen( $value );

		if ( ! empty( $settings['max_characters'] ) && $length > (int) $settings['max_characters'] ) {
			return array(
				'valid' => false,
				'value' => '',
				'error' => sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'Maximum %d characters allowed.', 'personailit' ),
					(int) $settings['max_characters']
				),
			);
		}

		$value = $this->apply_text_transform( $value, isset( $settings['text_transform'] ) ? $settings['text_transform'] : 'none' );

		// Only reached when the customer actually typed something (the
		// empty case returned above), so the extra is charged only then
		// — same rule as the Image Upload element and frontend.js.
		return array(
			'valid'       => true,
			'value'       => $value,
			'price_extra' => ! empty( $settings['extra_price'] ) ? (float) $settings['extra_price'] : 0,
			'error'       => '',
		);
	}

	/**
	 * Sanitizes the "Extra price" value: '' when empty, zero or negative,
	 * otherwise a WooCommerce-formatted decimal string (same format the
	 * Image Upload element stores).
	 *
	 * @param mixed $raw_value Submitted value.
	 * @return string
	 */
	private static function sanitize_extra_price( $raw_value ) {

		$raw_value = trim( (string) $raw_value );

		if ( '' === $raw_value ) {
			return '';
		}

		$value = wc_format_decimal( $raw_value );

		return ( '' === $value || (float) $value <= 0 ) ? '' : $value;
	}

	/**
	 * Applies the text transform configured in the admin.
	 *
	 * @param string $value     Original value.
	 * @param string $transform Transform type.
	 * @return string
	 */
	private function apply_text_transform( $value, $transform ) {

		switch ( $transform ) {
			case 'uppercase':
				return mb_strtoupper( $value );
			case 'lowercase':
				return mb_strtolower( $value );
			case 'capitalize':
				return mb_convert_case( $value, MB_CASE_TITLE );
			default:
				return $value;
		}
	}
}