<?php
/**
 * Field renderer.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PersoNailit_Field_Renderer {

/**
 * Renders a complete field: resolves the value from $values, prints
 * the <p class="form-field"> wrapper, the label, the control
 * (delegated to render_control()) and the description.
 *
 * 'field_group' is the exception: it has no value/control of its
 * own, it's just a grouper of other fields side by side (see
 * field_group() below) — so it returns early, before the value
 * resolution and normal wrapper, which don't apply to it.
 */
public function render( $field, $values = array() ) {

	$type = isset( $field['type'] ) ? $field['type'] : 'text';

	if ( 'field_group' === $type ) {
		$this->field_group( $field, $values );
		return;
	}

	$field = $this->resolve_value( $field, $values );

	echo '<p class="form-field' . ( ! empty( $field['wrapper_class'] ) ? ' ' . esc_attr( $field['wrapper_class'] ) : '' ) . '">';

		if ( ! empty( $field['label'] ) ) {

			echo '<label for="' . esc_attr( $field['id'] ) . '">';
			echo esc_html( $field['label'] );
			echo '</label>';

		}

		$this->render_control( $field );

		if ( ! empty( $field['description'] ) ) {

			echo '<span class="description">';
			echo esc_html( $field['description'] );
			echo '</span>';

		}

		echo '</p>';

	}

	/**
	 * Reads $values[$key] for this field (the same key the regex
	 * already pulls from the end of 'name', e.g. "...[title]" ->
	 * 'title') and returns $field with 'value' filled in. Extracted
	 * from render() so it can be reused by field_group() on each of its
	 * sub-fields, which need exactly the same resolution.
	 *
	 * @param array $field  Field definition.
	 * @param array $values Values already saved, keyed by the field's name.
	 * @return array The same $field, with 'value' set if found.
	 */
	private function resolve_value( $field, $values ) {

		if ( ! isset( $field['name'] ) ) {
			return $field;
		}

		// Multi-value fields (e.g. button_group) end their name in
		// "[]", e.g. "...[allowed_types][]" — we strip that suffix
		// before applying the regex, so it still catches the real key
		// ("allowed_types") instead of failing to match.
		$name_for_key = preg_replace( '/\[\]$/', '', $field['name'] );

		if ( preg_match( '/\[([^\]]+)\]$/', $name_for_key, $matches ) ) {

			$key = $matches[1];

			if ( isset( $values[ $key ] ) ) {
				$field['value'] = $values[ $key ];
			}
		}

		return $field;
	}

	/**
	 * Renders only the CONTROL (input/select/etc.) of a field, without
	 * the <p> wrapper, row label or description — extracted from the
	 * switch that used to be in render(), so it can be reused by
	 * field_group() (each sub-field is just the control, the wrapper is
	 * a single <p> around the whole group).
	 *
	 * @param array $field Field definition, with 'value' already resolved (see resolve_value()).
	 * @return void
	 */
	private function render_control( $field ) {

		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		switch ( $type ) {

			case 'checkbox':
				$this->checkbox( $field );
				break;

			case 'select':
				$this->select( $field );
				break;

			case 'number':
				$this->input( $field, 'number' );
				break;

			// Native color picker — always submits a valid #rrggbb.
			case 'color':
				$this->input( $field, 'color' );
				break;

			case 'button_group':
				$this->button_group( $field );
				break;

			case 'textarea':
				$this->textarea( $field );
				break;

			default:
				$this->input( $field, 'text' );
				break;

		}
	}

	/**
	 * Groups fields side by side, on a single line (e.g. "Show title" +
	 * "Title" + "Font size"). A single <p class="form-field"> for the
	 * whole group, with an optional group label/description; each
	 * entry in $field['fields'] is a normal field (same usual format —
	 * id/name/type/label/...), rendered as just a control (see
	 * render_control()), with its OWN small label next to it (not the
	 * block label normal fields have).
	 *
	 * Meant to be reused on any admin screen that needs this layout —
	 * not specific to any particular field.
	 *
	 * @param array $field  Group definition: optional group 'label'/'description', and 'fields' (required) with the sub-fields.
	 * @param array $values Values already saved, keyed by EACH sub-field's name (same array for all, just like render() receives).
	 * @return void
	 */
	private function field_group( $field, $values ) {

		echo '<p class="form-field personailit-field-group' . ( ! empty( $field['wrapper_class'] ) ? ' ' . esc_attr( $field['wrapper_class'] ) : '' ) . '">';

		if ( ! empty( $field['label'] ) ) {
			echo '<label>' . esc_html( $field['label'] ) . '</label>';
		}

		echo '<span class="personailit-field-group-controls">';

		foreach ( (array) ( isset( $field['fields'] ) ? $field['fields'] : array() ) as $sub_field ) {

			$sub_field = $this->resolve_value( $sub_field, $values );

			echo '<span class="personailit-field-group-item">';

			if ( ! empty( $sub_field['label'] ) ) {
				echo '<label for="' . esc_attr( $sub_field['id'] ) . '" class="personailit-field-group-item-label">';
				echo esc_html( $sub_field['label'] );
				echo '</label>';
			}

			$this->render_control( $sub_field );

			echo '</span>';
		}

		echo '</span>';

		if ( ! empty( $field['description'] ) ) {
			echo '<span class="description">' . esc_html( $field['description'] ) . '</span>';
		}

		echo '</p>';
	}

	private function input( $field, $type ) {

		$value = '';

		if ( isset( $field['value'] ) ) {
			$value = $field['value'];
		}

		echo '<input';

		echo ' type="' . esc_attr( $type ) . '"';

		echo ' id="' . esc_attr( $field['id'] ) . '"';

		echo ' name="' . esc_attr( $field['name'] ) . '"';

		echo ' value="' . esc_attr( $value ) . '"';

		if ( ! empty( $field['placeholder'] ) ) {
			echo ' placeholder="' . esc_attr( $field['placeholder'] ) . '"';
		}

		if ( ! empty( $field['custom_attributes'] ) ) {

			foreach ( $field['custom_attributes'] as $attribute => $attribute_value ) {

				echo ' ' . esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '"';

			}

		}

		echo ' />';

	}

	/**
	 * Multi-line text field (e.g. description/instructions shown on
	 * the frontend). Reads the value and custom_attributes the same
	 * way input() does, just a different tag.
	 *
	 * @param array $field Field definition.
	 * @return void
	 */
	private function textarea( $field ) {

		$value = '';

		if ( isset( $field['value'] ) ) {
			$value = $field['value'];
		}

		echo '<textarea';

		echo ' id="' . esc_attr( $field['id'] ) . '"';

		echo ' name="' . esc_attr( $field['name'] ) . '"';

		if ( ! empty( $field['placeholder'] ) ) {
			echo ' placeholder="' . esc_attr( $field['placeholder'] ) . '"';
		}

		if ( ! empty( $field['rows'] ) ) {
			echo ' rows="' . esc_attr( $field['rows'] ) . '"';
		}

		if ( ! empty( $field['custom_attributes'] ) ) {

			foreach ( $field['custom_attributes'] as $attribute => $attribute_value ) {

				echo ' ' . esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '"';

			}
		}

		echo '>' . esc_textarea( $value ) . '</textarea>';

	}

	private function checkbox( $field ) {

		$checked = ! empty( $field['value'] ) && 'yes' === $field['value'];

		echo '<input';

		echo ' type="checkbox"';

		echo ' id="' . esc_attr( $field['id'] ) . '"';

		echo ' name="' . esc_attr( $field['name'] ) . '"';

		echo ' value="yes"';

		checked( $checked );

		if ( ! empty( $field['disabled'] ) ) {
			echo ' disabled="disabled"';
		}

		echo ' />';

	}

	/**
	 * Toggle button group (multi-select). Each option is a hidden
	 * checkbox inside a <label> styled as a button — clicking anywhere
	 * on the button toggles that option, without depending on JS for
	 * the submit itself (only for the immediate visual feedback, done
	 * via CSS/JS in the plugin's assets).
	 *
	 * @param array $field Field definition (name should end in "[]").
	 * @return void
	 */
	private function button_group( $field ) {

		$selected = array();

		if ( isset( $field['value'] ) ) {
			$selected = is_array( $field['value'] ) ? $field['value'] : array( $field['value'] );
		}

		$options = ! empty( $field['options'] ) ? $field['options'] : array();

		echo '<span class="personailit-button-group" id="' . esc_attr( $field['id'] ) . '">';

		foreach ( $options as $option_value => $label ) {

			$checked  = in_array( $option_value, $selected, true );
			$input_id = $field['id'] . '_' . sanitize_key( $option_value );

			echo '<label for="' . esc_attr( $input_id ) . '" class="personailit-toggle-button' . ( $checked ? ' is-active' : '' ) . '">';

			echo '<input';
			echo ' type="checkbox"';
			echo ' id="' . esc_attr( $input_id ) . '"';
			echo ' name="' . esc_attr( $field['name'] ) . '"';
			echo ' value="' . esc_attr( $option_value ) . '"';
			checked( $checked );
			echo ' class="personailit-toggle-button-input"';
			echo ' />';

			echo esc_html( $label );

			echo '</label>';

		}

		echo '</span>';

	}

	private function select( $field ) {

		$value = '';

		if ( isset( $field['value'] ) ) {
			$value = $field['value'];
		}

		echo '<select';

		echo ' id="' . esc_attr( $field['id'] ) . '"';

		echo ' name="' . esc_attr( $field['name'] ) . '"';

		if ( ! empty( $field['disabled'] ) ) {
			echo ' disabled="disabled"';
		}

		echo '>';

		if ( ! empty( $field['options'] ) ) {

			foreach ( $field['options'] as $option_value => $label ) {

				echo '<option value="' . esc_attr( $option_value ) . '"';

				selected( $value, $option_value );

				echo '>';

				echo esc_html( $label );

				echo '</option>';

			}

		}

		echo '</select>';

	}

}
