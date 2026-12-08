<?php
/**
 * Toggle Control Type
 *
 * Handles toggle switch control for block attributes.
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
 * Toggle Control Type Class
 *
 * Handles toggle switch control for block attributes.
 */
class Toggle_Control extends Base_Control {
	/**
	 * Render the toggle control.
	 *
	 * @return string The rendered control code.
	 */
	public function render() {
		$key       = $this->key;
		$attr      = $this->attr;
		$namespace = $this->namespace;
		$label     = $attr['label'] ?? $key;

		$control_code  = "el(ToggleControl, {\n";
		$control_code .= "\t\t\t\t\tlabel: __('{$label}', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\tchecked: attributes.{$key},\n";
		$control_code .= "\t\t\t\t\tonChange: (value) => setAttributes({ {$key}: value })\n";
		$control_code .= "\t\t\t\t})";

		return $control_code;
	}
}
