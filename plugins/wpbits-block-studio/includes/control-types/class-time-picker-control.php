<?php
/**
 * Time Picker Control Type
 *
 * Generates JavaScript code for TimePicker component with popover.
 * Uses native WordPress TimePicker.TimeInput inside a popover with OK/Cancel buttons.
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
 * Time_Picker_Control class
 *
 * Renders a time picker interface with popover containing native TimePicker.TimeInput.
 * Values are stored in HH:MM format (24-hour).
 * Supports 12-hour and 24-hour time formats for display.
 */
class Time_Picker_Control extends Base_Control {
	/**
	 * Render the time picker control JavaScript code.
	 *
	 * @return string JavaScript code for the time picker control.
	 */
	public function render() {
		$key          = $this->key;
		$attr         = $this->attr;
		$namespace    = $this->namespace;
		$label        = isset( $attr['label'] ) ? \esc_js( $attr['label'] ) : $key;
		$is_required  = ! empty( $attr['required'] );
		$default_time = isset( $attr['defaultTime'] ) ? \esc_js( $attr['defaultTime'] ) : '';

		// Get time format settings.
		$time_format = isset( $attr['timeFormat'] ) ? $attr['timeFormat'] : 'HH:mm';

		// Load format helper.
		require_once WPBS_PLUGIN_DIR . 'includes/helpers/helper-date-formats.php';
		$format_config = \WPBitsBlockStudio\Helpers\get_format_config( $time_format, 'time-picker' );

		if ( ! $format_config ) {
			$time_format   = 'HH:mm';
			$format_config = \WPBitsBlockStudio\Helpers\get_format_config( $time_format, 'time-picker' );
		}

		$is_12_hour     = $format_config['is_12_hour'];
		$js_format      = \esc_js( $format_config['js_format'] );
		$format_example = \esc_js( $format_config['example'] );

		// Use popover with native WordPress TimePicker.TimeInput component inside.
		$control_code  = "\t\t\t\tel(function TimePickerWithPopover() {\n";
		$control_code .= "\t\t\t\t\t// Helper function to get current time value (no auto-fill)\n";
		$control_code .= "\t\t\t\t\tconst getCurrentTimeValue = () => {\n";
		$control_code .= "\t\t\t\t\t\tconst currentValue = attributes.{$key};\n";
		$control_code .= "\t\t\t\t\t\tif (currentValue && currentValue !== '') return currentValue;\n";
		if ( ! empty( $default_time ) ) {
			$control_code .= "\t\t\t\t\t\treturn '{$default_time}';\n";
		} else {
			$control_code .= "\t\t\t\t\t\treturn ''; // No auto-fill, return empty\n";
		}
		$control_code .= "\t\t\t\t\t};\n\n";

		// Helper to get current time for popover initialization.
		$control_code .= "\t\t\t\t\tconst getCurrentTime = () => {\n";
		$control_code .= "\t\t\t\t\t\tconst now = new Date();\n";
		$control_code .= "\t\t\t\t\t\tconst hours = String(now.getHours()).padStart(2, '0');\n";
		$control_code .= "\t\t\t\t\t\tconst minutes = String(now.getMinutes()).padStart(2, '0');\n";
		$control_code .= "\t\t\t\t\t\treturn `\${hours}:\${minutes}`;\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Popover state management.
		$control_code .= "\t\t\t\t\tconst [isOpen, setIsOpen] = wp.element.useState(false);\n";
		$control_code .= "\t\t\t\t\tconst [tempValue, setTempValue] = wp.element.useState(null);\n";
		$control_code .= "\t\t\t\t\tconst buttonRef = wp.element.useRef();\n\n";

		// Handle popover open - fill with current time or existing value.
		$control_code .= "\t\t\t\t\tconst handleOpen = () => {\n";
		$control_code .= "\t\t\t\t\t\tconst currentValue = getCurrentTimeValue();\n";
		$control_code .= "\t\t\t\t\t\t// If no value exists, use current time when opening popover\n";
		$control_code .= "\t\t\t\t\t\tsetTempValue(currentValue || getCurrentTime());\n";
		$control_code .= "\t\t\t\t\t\tsetIsOpen(true);\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Handle OK button.
		$control_code .= "\t\t\t\t\tconst handleOk = () => {\n";
		$control_code .= "\t\t\t\t\t\tif (tempValue) {\n";
		$control_code .= "\t\t\t\t\t\t\tsetAttributes({ {$key}: tempValue });\n";
		$control_code .= "\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\tsetIsOpen(false);\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Handle Cancel button.
		$control_code .= "\t\t\t\t\tconst handleCancel = () => {\n";
		$control_code .= "\t\t\t\t\t\tsetTempValue(null);\n";
		$control_code .= "\t\t\t\t\t\tsetIsOpen(false);\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Add format configuration.
		$control_code .= "\t\t\t\t\tconst timeFormat = '{$js_format}';\n";
		$control_code .= "\t\t\t\t\tconst formatExample = '{$format_example}';\n\n";

		// Add format validation function.
		$control_code .= "\t\t\t\t\tconst validateTimeFormat = (value) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!value) return true;\n";
		$control_code .= "\t\t\t\t\t\t" . \WPBitsBlockStudio\Helpers\generate_js_format_validator( $js_format ) . "\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Format display value for button.
		$control_code .= "\t\t\t\t\tconst formatDisplayValue = (value) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!value || value === '') return __('Select time', '{$namespace}');\n";
		$control_code .= "\t\t\t\t\t\ttry {\n";
		$control_code .= "\t\t\t\t\t\t\t// Parse time value (HH:MM or HH:MM:SS format)\n";
		$control_code .= "\t\t\t\t\t\t\tconst parts = value.split(':');\n";
		$control_code .= "\t\t\t\t\t\t\tif (parts.length < 2) return value;\n";
		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\tconst hours = parseInt(parts[0], 10);\n";
		$control_code .= "\t\t\t\t\t\t\tconst minutes = parseInt(parts[1], 10);\n";
		$control_code .= "\t\t\t\t\t\t\tconst seconds = parts.length > 2 ? parseInt(parts[2], 10) : 0;\n";
		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\tif (isNaN(hours) || isNaN(minutes)) return value;\n";
		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\tconst formatMap = {\n";
		$control_code .= "\t\t\t\t\t\t\t\t'HH': String(hours).padStart(2, '0'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t'mm': String(minutes).padStart(2, '0'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t'ss': String(seconds).padStart(2, '0'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t'h': String(hours % 12 || 12),\n";
		$control_code .= "\t\t\t\t\t\t\t\t'A': hours >= 12 ? 'PM' : 'AM'\n";
		$control_code .= "\t\t\t\t\t\t\t};\n";
		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\tlet formatted = timeFormat;\n";
		$control_code .= "\t\t\t\t\t\t\tObject.keys(formatMap).forEach(token => {\n";
		$control_code .= "\t\t\t\t\t\t\t\tformatted = formatted.replace(new RegExp(token, 'g'), formatMap[token]);\n";
		$control_code .= "\t\t\t\t\t\t\t});\n";
		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\treturn formatted;\n";
		$control_code .= "\t\t\t\t\t\t} catch (e) {\n";
		$control_code .= "\t\t\t\t\t\t\treturn value;\n";
		$control_code .= "\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Handle TimePicker.TimeInput change.
		$control_code .= "\t\t\t\t\tconst handleTimeChange = (timeObj) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!timeObj || typeof timeObj.hours === 'undefined' || typeof timeObj.minutes === 'undefined') {\n";
		$control_code .= "\t\t\t\t\t\t\tsetTempValue('');\n";
		$control_code .= "\t\t\t\t\t\t\treturn;\n";
		$control_code .= "\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t\tconst hours = String(timeObj.hours).padStart(2, '0');\n";
		$control_code .= "\t\t\t\t\t\tconst minutes = String(timeObj.minutes).padStart(2, '0');\n";
		$control_code .= "\t\t\t\t\t\tsetTempValue(`\${hours}:\${minutes}`);\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Convert time string to TimePicker format.
		$control_code .= "\t\t\t\t\tconst getTimePickerValue = (timeStr) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!timeStr || timeStr === '') return undefined;\n";
		$control_code .= "\t\t\t\t\t\tconst parts = timeStr.split(':');\n";
		$control_code .= "\t\t\t\t\t\tif (parts.length !== 2) return undefined;\n";
		$control_code .= "\t\t\t\t\t\tconst hours = parseInt(parts[0], 10);\n";
		$control_code .= "\t\t\t\t\t\tconst minutes = parseInt(parts[1], 10);\n";
		$control_code .= "\t\t\t\t\t\tif (isNaN(hours) || isNaN(minutes)) return undefined;\n";
		$control_code .= "\t\t\t\t\t\treturn { hours, minutes };\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Render the component.
		$control_code .= "\t\t\t\t\treturn el('div', { className: 'time-picker-wrapper', style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\t\tel('label', { style: { fontWeight: '600', marginBottom: '8px', display: 'block' } }, __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "),\n";
		$control_code .= "\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\tref: buttonRef,\n";
		$control_code .= "\t\t\t\t\t\t\tvariant: 'secondary',\n";
		$control_code .= "\t\t\t\t\t\t\tonClick: handleOpen,\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-expanded': isOpen,\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-haspopup': 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-label': __('Open time picker', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\tstyle: { width: '100%', justifyContent: 'flex-start', display: 'flex', alignItems: 'center', gap: '8px' }\n";
		$control_code .= "\t\t\t\t\t\t}, \n";
		$control_code .= "\t\t\t\t\t\t\tel(Icon, { icon: 'clock' }),\n";
		$control_code .= "\t\t\t\t\t\t\tformatDisplayValue(attributes.{$key})\n";
		$control_code .= "\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\tisOpen && el(Popover, {\n";
		$control_code .= "\t\t\t\t\t\t\tanchor: buttonRef.current,\n";
		$control_code .= "\t\t\t\t\t\t\tposition: 'bottom left',\n";
		$control_code .= "\t\t\t\t\t\t\tonClose: handleCancel,\n";
		$control_code .= "\t\t\t\t\t\t\tfocusOnMount: 'container',\n";
		$control_code .= "\t\t\t\t\t\t\tclassName: 'time-picker-popover',\n";
		$control_code .= "\t\t\t\t\t\t\trole: 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-label': __('Time picker', '{$namespace}')\n";
		$control_code .= "\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\tel('div', { style: { padding: '16px'" . ( ! $is_12_hour ? ", display: 'flex', flexDirection: 'column', alignItems: 'center'" : '' ) . " } },\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Native WordPress TimePicker.TimeInput component\n";
		$control_code .= "\t\t\t\t\t\t\t\tel(TimePicker.TimeInput, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tlabel: __('Select Time', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tis12Hour: " . ( $is_12_hour ? 'true' : 'false' ) . ",\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tvalue: getTimePickerValue(tempValue),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tonChange: handleTimeChange\n";
		$control_code .= "\t\t\t\t\t\t\t\t}),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// OK/Cancel buttons\n";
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
