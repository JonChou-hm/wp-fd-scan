<?php
/**
 * Number Control Type
 *
 * Handles number input control for block attributes.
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
 * Number Control Type Class
 *
 * Handles number input control for block attributes.
 */
class Number_Control extends Base_Control {
	/**
	 * Render the number control.
	 *
	 * @return string The rendered control code.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = $attr['label'] ?? $key;
		$is_required = ! empty( $attr['required'] );
		$error_check = "!attributes.{$key} || attributes.{$key} === ''";

		$control_code  = "el(TextControl, {\n";
		$control_code .= "\t\t\t\t\tlabel: __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . ",\n";
		$control_code .= "\t\t\t\t\ttype: 'number',\n";
		$control_code .= "\t\t\t\t\tvalue: attributes.{$key},\n";
		$control_code .= "\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: Number(value) })";
		if ( $is_required ) {
			$control_code .= ",\n\t\t\t\t\thelp: ({$error_check}) ? el('span', { style: { color: '#cc1818' } }, __('This field is required', '{$namespace}')) : ''";
		}
		$control_code .= "\n\t\t\t\t})";

		return $control_code;
	}
}
