<?php
/**
 * Checkbox Control Type
 *
 * Generates JavaScript code for CheckboxControl component with multiple selection logic.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio\Control_Types;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkbox_Control class
 *
 * Renders a group of checkboxes allowing multiple selections.
 * Values are stored as an array in block attributes.
 */
class Checkbox_Control extends Base_Control {
	/**
	 * Render the checkbox control JavaScript code.
	 *
	 * @return string JavaScript code for the checkbox control.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = isset( $attr['label'] ) ? esc_js( $attr['label'] ) : $key;
		$is_required = ! empty( $attr['required'] );
		$options     = $attr['options'] ?? array();

		// Validate options array.
		if ( empty( $options ) ) {
			return "\t\t\t\t// Warning: Checkbox control '{$key}' has no options defined\n";
		}

		$control_code  = "\t\t\t\tel('div', { className: 'checkbox-group', style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\tel('label', { style: { fontWeight: '600', marginBottom: '8px', display: 'block' } }, __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "),\n";

		// Generate checkbox for each option.
		foreach ( $options as $index => $option ) {
			$option_label = isset( $option['label'] ) ? esc_js( $option['label'] ) : '';
			$option_value = isset( $option['value'] ) ? esc_js( $option['value'] ) : '';

			if ( empty( $option_value ) ) {
				continue;
			}

			// Only set __nextHasNoMarginBottom for checkboxes that are NOT the last one
			$is_last_option = ( $index === count( $options ) - 1 );

			$control_code .= "\t\t\t\t\tel(CheckboxControl, {\n";
			$control_code .= "\t\t\t\t\t\tlabel: __('{$option_label}', '{$namespace}'),\n";
			$control_code .= "\t\t\t\t\t\tchecked: (attributes.{$key} || []).includes('{$option_value}'),\n";

			// Only add __nextHasNoMarginBottom if NOT the last checkbox
			if ( ! $is_last_option ) {
				$control_code .= "\t\t\t\t\t\t__nextHasNoMarginBottom: true,\n";
			}

			$control_code .= "\t\t\t\t\t\tonChange: (checked) => {\n";
			$control_code .= "\t\t\t\t\t\t\tconst currentValue = attributes.{$key} || [];\n";
			$control_code .= "\t\t\t\t\t\t\tconst newValue = checked\n";
			$control_code .= "\t\t\t\t\t\t\t\t? [...currentValue, '{$option_value}']\n";
			$control_code .= "\t\t\t\t\t\t\t\t: currentValue.filter(v => v !== '{$option_value}');\n";
			$control_code .= "\t\t\t\t\t\t\tsetAttributes({ {$key}: newValue });\n";
			$control_code .= "\t\t\t\t\t\t}\n";
			$control_code .= "\t\t\t\t\t})";

			// Add comma if not the last option.
			if ( $index < count( $options ) - 1 ) {
				$control_code .= ',';
			}
			$control_code .= "\n";
		}

		// Add required field validation if needed.
		if ( $is_required ) {
			$control_code .= "\n";
			$control_code .= "\t\t\t\t\t(!attributes.{$key} || attributes.{$key}.length === 0) ? el('span', { style: { color: '#cc1818', fontSize: '12px', marginTop: '4px', display: 'block' } }, __('This field is required', '{$namespace}')) : null\n";
		}

		$control_code .= "\t\t\t\t)";

		return $control_code;
	}
}
