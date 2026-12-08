<?php
/**
 * Color Control Type
 *
 * Handles color picker control for block attributes.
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
 * Color Control Type Class
 *
 * Handles color picker control for block attributes.
 */
class Color_Control extends Base_Control {
	/**
	 * Render the color control.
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

		$control_code  = "el('div', { className: 'wpbs-color-control' },\n";
		$control_code .= "\t\t\t\t\tel('label', { className: 'components-base-control__label' }, __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "),\n";
		$control_code .= "\t\t\t\t\tel(ColorPalette, {\n";
		$control_code .= "\t\t\t\t\t\tvalue: attributes.{$key},\n";
		$control_code .= "\t\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: value })\n";
		$control_code .= "\t\t\t\t\t})";

		if ( $is_required ) {
			$control_code .= "\n\t\t\t\t\t({$error_check}) ? el('span', { style: { color: '#cc1818', fontSize: '12px', marginTop: '8px', display: 'block' } }, __('This field is required', '{$namespace}')) : null";
		}
		$control_code .= "\n\t\t\t\t)";

		return $control_code;
	}
}
