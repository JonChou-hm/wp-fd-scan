<?php
/**
 * Date Picker Control Type
 *
 * Generates JavaScript code for DatePicker component.
 * Provides a compact date picker interface.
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
 * Date_Picker_Control class
 *
 * Renders a compact date picker interface.
 * Values are stored in ISO 8601 format.
 */
class Date_Picker_Control extends Base_Control {
	/**
	 * Render the date picker control JavaScript code.
	 *
	 * @return string JavaScript code for the date picker control.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = isset( $attr['label'] ) ? \esc_js( $attr['label'] ) : $key;
		$is_required = ! empty( $attr['required'] );

		// Get date format settings.
		$date_format = isset( $attr['dateFormat'] ) ? $attr['dateFormat'] : 'MM/DD/YYYY';

		// Load format helper.
		require_once WPBS_PLUGIN_DIR . 'includes/helpers/helper-date-formats.php';
		$format_config = \WPBitsBlockStudio\Helpers\get_format_config( $date_format, 'date-picker' );

		if ( ! $format_config ) {
			$date_format   = 'MM/DD/YYYY';
			$format_config = \WPBitsBlockStudio\Helpers\get_format_config( $date_format, 'date-picker' );
		}

		$js_format      = \esc_js( $format_config['js_format'] );
		$format_example = \esc_js( $format_config['example'] );

		// Create a functional component for the date picker with popover.
		$control_code  = "\t\t\t\tel(function DatePickerWithPopover() {\n";
		$control_code .= "\t\t\t\t\tconst [isOpen, setIsOpen] = wp.element.useState(false);\n";
		$control_code .= "\t\t\t\t\tconst [tempValue, setTempValue] = wp.element.useState(attributes.{$key} || '');\n";
		$control_code .= "\t\t\t\t\tconst buttonRef = wp.element.useRef();\n\n";

		$control_code .= "\t\t\t\t\tconst handleOk = () => {\n";
		$control_code .= "\t\t\t\t\t\tsetAttributes({ {$key}: tempValue });\n";
		$control_code .= "\t\t\t\t\t\tsetIsOpen(false);\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		$control_code .= "\t\t\t\t\tconst handleCancel = () => {\n";
		$control_code .= "\t\t\t\t\t\tsetTempValue(attributes.{$key} || '');\n";
		$control_code .= "\t\t\t\t\t\tsetIsOpen(false);\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Add format configuration.
		$control_code .= "\t\t\t\t\tconst dateFormat = '{$js_format}';\n";
		$control_code .= "\t\t\t\t\tconst formatExample = '{$format_example}';\n\n";

		// Add format validation function.
		$control_code .= "\t\t\t\t\tconst validateDateFormat = (value) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!value) return true;\n";
		$control_code .= "\t\t\t\t\t\t" . \WPBitsBlockStudio\Helpers\generate_js_format_validator( $js_format ) . "\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Add format display function.
		$control_code .= "\t\t\t\t\tconst formatDisplayValue = (value) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!value) return __('Select date', '{$namespace}');\n";
		$control_code .= "\t\t\t\t\t\ttry {\n";
		$control_code .= "\t\t\t\t\t\t\tconst date = new Date(value);\n";
		$control_code .= "\t\t\t\t\t\t\tif (isNaN(date.getTime())) return value;\n";
		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\t// Use an array ordered longest-first so that MMMM is replaced before MMM/MM,\n";
		$control_code .= "\t\t\t\t\t\t\t// preventing partial token collisions (e.g., MM matching inside MMMM).\n";
		$control_code .= "\t\t\t\t\t\t\tvar map = [\n";
		$control_code .= "\t\t\t\t\t\t\t\t['MMMM', date.toLocaleDateString('en-US', { month: 'long' })],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['MMM',  date.toLocaleDateString('en-US', { month: 'short' })],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['YYYY', String(date.getFullYear())],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['YY',   String(date.getFullYear()).slice(-2)],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['MM',   String(date.getMonth() + 1).padStart(2, '0')],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['DD',   String(date.getDate()).padStart(2, '0')]\n";
		$control_code .= "\t\t\t\t\t\t\t];\n";
		$control_code .= "\t\t\t\t\t\t\tlet formatted = dateFormat;\n";
		$control_code .= "\t\t\t\t\t\t\tmap.forEach(function(pair) {\n";
		$control_code .= "\t\t\t\t\t\t\t\tformatted = formatted.split(pair[0]).join(pair[1]);\n";
		$control_code .= "\t\t\t\t\t\t\t});\n";

		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\treturn formatted;\n";
		$control_code .= "\t\t\t\t\t\t} catch (e) {\n";
		$control_code .= "\t\t\t\t\t\t\treturn value;\n";
		$control_code .= "\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		$control_code .= "\t\t\t\t\treturn el('div', { className: 'date-picker-wrapper', style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\t\tel('label', { style: { fontWeight: '600', marginBottom: '8px', display: 'block' } }, __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "),\n";
		$control_code .= "\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\tref: buttonRef,\n";
		$control_code .= "\t\t\t\t\t\t\tvariant: 'secondary',\n";
		$control_code .= "\t\t\t\t\t\t\tonClick: () => setIsOpen(true),\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-expanded': isOpen,\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-haspopup': 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-label': __('Open date picker', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\tstyle: { width: '100%', justifyContent: 'flex-start', display: 'flex', alignItems: 'center', gap: '8px' }\n";
		$control_code .= "\t\t\t\t\t\t}, \n";
		$control_code .= "\t\t\t\t\t\t\tel(Icon, { icon: 'calendar-alt' }),\n";
		$control_code .= "\t\t\t\t\t\t\tformatDisplayValue(attributes.{$key})\n";
		$control_code .= "\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\tisOpen && el(Popover, {\n";
		$control_code .= "\t\t\t\t\t\t\tanchor: buttonRef.current,\n";
		$control_code .= "\t\t\t\t\t\t\tposition: 'bottom left',\n";
		$control_code .= "\t\t\t\t\t\t\tonClose: handleCancel,\n";
		$control_code .= "\t\t\t\t\t\t\tfocusOnMount: 'container',\n";
		$control_code .= "\t\t\t\t\t\t\tclassName: 'date-picker-popover',\n";
		$control_code .= "\t\t\t\t\t\t\trole: 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-label': __('Date picker', '{$namespace}')\n";
		$control_code .= "\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\tel('div', { style: { padding: '16px', minWidth: '280px' } },\n";
		$control_code .= "\t\t\t\t\t\t\t\tel(DatePicker, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tcurrentDate: tempValue || '',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tonChange: (date) => setTempValue(date)\n";
		$control_code .= "\t\t\t\t\t\t\t\t}),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('div', { style: { display: 'flex', gap: '8px', marginTop: '16px', justifyContent: 'flex-end' } },\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tvariant: 'tertiary',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tonClick: handleCancel\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t}, __('Cancel', '{$namespace}')),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tvariant: 'primary',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t\tonClick: handleOk\n";
		$control_code .= "\t\t\t\t\t\t\t\t\t}, __('OK', '{$namespace}'))\n";
		$control_code .= "\t\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t\t)\n";
		$control_code .= "\t\t\t\t\t\t)";

		// Add required field validation if needed.
		if ( $is_required ) {
			$control_code .= "\n";
			$control_code .= "\t\t\t\t\t\t(!attributes.{$key} || attributes.{$key} === '') ? el('span', { style: { color: '#cc1818', fontSize: '12px', marginTop: '4px', display: 'block' } }, __('This field is required', '{$namespace}')) : null\n";
		} else {
			$control_code .= "\n";
		}

		$control_code .= "\t\t\t\t\t);\n";
		$control_code .= "\t\t\t\t})";

		return $control_code;
	}
}
