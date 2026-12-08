<?php
/**
 * Range Control Type
 *
 * Handles range slider control for block attributes.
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
 * Range Control Type Class
 *
 * Handles range slider control for block attributes.
 */
class Range_Control extends Base_Control {
	/**
	 * Render the range control.
	 *
	 * @return string The rendered control code.
	 */
	public function render() {
		$key       = $this->key;
		$attr      = $this->attr;
		$namespace = $this->namespace;
		$label     = $attr['label'] ?? $key;

		$control_code  = "el(RangeControl, {\n";
		$control_code .= "\t\t\t\t\tlabel: __('{$label}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\tvalue: attributes.{$key},\n";
		$control_code .= "\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: value }),\n";
		$control_code .= "\t\t\t\t\tmin: " . ( $attr['min'] ?? 0 ) . ",\n";
		$control_code .= "\t\t\t\t\tmax: " . ( $attr['max'] ?? 100 );

		// Add optional step parameter.
		if ( isset( $attr['step'] ) ) {
			$control_code .= ",\n\t\t\t\t\tstep: " . $attr['step'];
		}

		// Add optional withInputField parameter.
		if ( isset( $attr['withInputField'] ) && $attr['withInputField'] ) {
			$control_code .= ",\n\t\t\t\t\twithInputField: true";
		}

		// Add optional allowReset parameter.
		if ( isset( $attr['allowReset'] ) && $attr['allowReset'] ) {
			$control_code .= ",\n\t\t\t\t\tallowReset: true";
		}

		// Add optional resetFallbackValue parameter.
		if ( isset( $attr['resetFallbackValue'] ) ) {
			$control_code .= ",\n\t\t\t\t\tresetFallbackValue: " . $attr['resetFallbackValue'];
		}

		// Add optional marks parameter.
		if ( isset( $attr['marks'] ) && is_array( $attr['marks'] ) ) {
			$marks_json    = wp_json_encode( $attr['marks'] );
			$control_code .= ",\n\t\t\t\t\tmarks: " . $marks_json;
		}

		// Add optional help text.
		if ( isset( $attr['help'] ) && ! empty( $attr['help'] ) ) {
			$help          = esc_js( $attr['help'] );
			$control_code .= ",\n\t\t\t\t\thelp: __('{$help}', '{$namespace}')";
		}

		// Add deprecation-fixing props.
		$control_code .= ",\n\t\t\t\t\t__next40pxDefaultSize: true";
		$control_code .= ",\n\t\t\t\t\t__nextHasNoMarginBottom: true";

		$control_code .= "\n\t\t\t\t\t})";

		return $control_code;
	}
}
