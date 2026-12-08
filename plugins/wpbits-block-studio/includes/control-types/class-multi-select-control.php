<?php
/**
 * Multi-Select Control Type
 *
 * Generates JavaScript code for FormTokenField component with multiple selection logic.
 * Uses a tag-based interface with autocomplete suggestions.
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
 * Multi_Select_Control class
 *
 * Renders a FormTokenField allowing multiple selections with autocomplete.
 * Values are stored as an array in block attributes.
 */
class Multi_Select_Control extends Base_Control {
	/**
	 * Render the multi-select control JavaScript code.
	 *
	 * @return string JavaScript code for the multi-select control.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = isset( $attr['label'] ) ? esc_js( $attr['label'] ) : $key;
		$help        = isset( $attr['help'] ) ? esc_js( $attr['help'] ) : '';
		$is_required = ! empty( $attr['required'] );
		$options     = $attr['options'] ?? array();

		// Validate options array.
		if ( empty( $options ) ) {
			return "\t\t\t\t// Warning: Multi-select control '{$key}' has no options defined\n";
		}

		// Build options mapping for token-to-value conversion.
		$options_json = wp_json_encode( $options );

		// Extract suggestions (labels only) for autocomplete.
		$suggestions      = array_map(
			function ( $option ) {
				return $option['label'] ?? '';
			},
			$options
		);
		$suggestions      = array_filter( $suggestions ); // Remove empty labels.
		$suggestions_json = wp_json_encode( array_values( $suggestions ) );

		$control_code  = "\t\t\t\tel('div', { style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\tel(FormTokenField, {\n";
		$control_code .= "\t\t\t\t\t\tlabel: __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . ",\n";

		// Add help text if provided.
		if ( ! empty( $help ) ) {
			$control_code .= "\t\t\t\t\t\thelp: __('{$help}', '{$namespace}'),\n";
		}

		// Convert stored values to display tokens (labels).
		$control_code .= "\t\t\t\t\t\tvalue: (() => {\n";
		$control_code .= "\t\t\t\t\t\t\tconst options = {$options_json};\n";
		$control_code .= "\t\t\t\t\t\t\tconst values = attributes.{$key} || [];\n";
		$control_code .= "\t\t\t\t\t\t\treturn values.map(val => {\n";
		$control_code .= "\t\t\t\t\t\t\t\tconst option = options.find(opt => opt.value === val);\n";
		$control_code .= "\t\t\t\t\t\t\t\treturn option ? option.label : val;\n";
		$control_code .= "\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t})(),\n";

		// Provide all suggestions - FormTokenField will filter based on input.
		$control_code .= "\t\t\t\t\t\tsuggestions: {$suggestions_json},\n";

		// Show suggestions immediately when field is focused.
		$control_code .= "\t\t\t\t\t\t__experimentalShowHowTo: false,\n";
		$control_code .= "\t\t\t\t\t\t__experimentalExpandOnFocus: true,\n";
		$control_code .= "\t\t\t\t\t\t__next40pxDefaultSize: true,\n";
		$control_code .= "\t\t\t\t\t\t__nextHasNoMarginBottom: true,\n";

		// Convert tokens (labels) back to values on change.
		$control_code .= "\t\t\t\t\t\tonChange: (tokens) => {\n";
		$control_code .= "\t\t\t\t\t\t\tconst options = {$options_json};\n";
		$control_code .= "\t\t\t\t\t\t\tconst values = tokens.map(token => {\n";
		$control_code .= "\t\t\t\t\t\t\t\tconst option = options.find(opt => opt.label === token);\n";
		$control_code .= "\t\t\t\t\t\t\t\treturn option ? option.value : token;\n";
		$control_code .= "\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\tsetAttributes({ {$key}: values });\n";
		$control_code .= "\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t})";

		// Add required field validation if needed.
		if ( $is_required ) {
			$control_code .= ",\n";
			$control_code .= "\t\t\t\t\t(!attributes.{$key} || attributes.{$key}.length === 0) ? el('span', { style: { color: '#cc1818', fontSize: '12px', marginTop: '4px', display: 'block' } }, __('This field is required', '{$namespace}')) : null\n";
		} else {
			$control_code .= "\n";
		}

		$control_code .= "\t\t\t\t),\n";

		return $control_code;
	}
}
