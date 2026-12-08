<?php
/**
 * Unit Control Type
 *
 * Generates JavaScript code for UnitControl component.
 * Allows users to input numeric values with unit selection (px, em, rem, %, etc.).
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
 * Unit_Control class
 *
 * Generates UnitControl component code for the block editor.
 * Note: UnitControl is an experimental WordPress component and may change in future versions.
 */
class Unit_Control extends Base_Control {
	/**
	 * Render the unit control JavaScript code
	 *
	 * @return string JavaScript code for the unit control
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = $attr['label'] ?? $key;
		$is_required = ! empty( $attr['required'] );
		$error_check = "!attributes.{$key} || attributes.{$key} === ''";

		// Get units configuration with default fallback.
		$units = $attr['units'] ?? array( 'px', 'em', 'rem', '%' );

		// Validate that at least one unit is specified.
		if ( empty( $units ) || ! is_array( $units ) ) {
			$units = array( 'px', 'em', 'rem', '%' );
		}

		// Format units for JavaScript - each unit needs to be an object with value and label.
		$units_array = array();
		foreach ( $units as $unit ) {
			$units_array[] = array(
				'value' => $unit,
				'label' => $unit,
			);
		}
		$units_json = wp_json_encode( $units_array );

		// Generate the control code.
		// Note: Using UnitControl as it's still experimental in WordPress.
		$control_code  = "// Note: UnitControl is an experimental WordPress component\n";
		$control_code .= "\t\t\t\tel(UnitControl, {\n";
		$control_code .= "\t\t\t\t\tlabel: __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . ",\n";
		$control_code .= "\t\t\t\t\tvalue: attributes.{$key},\n";
		$control_code .= "\t\t\t\t\tunits: {$units_json},\n";
		$control_code .= "\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: value }),";
		$control_code .= "\n\t\t\t\t\t__next40pxDefaultSize: true";

		if ( $is_required ) {
			$control_code .= ",\n\t\t\t\t\thelp: ({$error_check}) ? el('span', { style: { color: '#cc1818' } }, __('This field is required', '{$namespace}')) : ''";
		}

		$control_code .= "\n\t\t\t\t})";

		return $control_code;
	}
}
