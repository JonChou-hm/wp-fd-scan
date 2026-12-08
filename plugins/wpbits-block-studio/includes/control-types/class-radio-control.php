<?php
/**
 * Radio Control Type
 *
 * Generates JavaScript code for RadioControl component with single selection logic.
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
 * Radio_Control class
 *
 * Renders a group of radio buttons allowing single selection.
 * Values are stored as a string in block attributes.
 */
class Radio_Control extends Base_Control {
	/**
	 * Render the radio control JavaScript code.
	 *
	 * @return string JavaScript code for the radio control.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = isset( $attr['label'] ) ? esc_js( $attr['label'] ) : $key;
		$is_required = ! empty( $attr['required'] );
		$error_check = "!attributes.{$key} || attributes.{$key} === ''";
		$options     = $attr['options'] ?? array();

		// Validate options array.
		if ( empty( $options ) ) {
			return "\t\t\t\t// Warning: Radio control '{$key}' has no options defined\n";
		}

		// Encode options as JSON with proper escaping.
		$options_json = wp_json_encode( $options );

		$control_code  = "\t\t\t\tel(RadioControl, {\n";
		$control_code .= "\t\t\t\t\tlabel: __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . ",\n";
		$control_code .= "\t\t\t\t\tselected: attributes.{$key},\n";
		$control_code .= "\t\t\t\t\toptions: {$options_json},\n";
		$control_code .= "\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: value })";

		// Add required field validation if needed.
		if ( $is_required ) {
			$control_code .= ",\n\t\t\t\t\thelp: ({$error_check}) ? el('span', { style: { color: '#cc1818' } }, __('This field is required', '{$namespace}')) : ''";
		}

		$control_code .= "\n\t\t\t\t})";

		return $control_code;
	}
}
