<?php
/**
 * DateTime Picker Control Type
 *
 * Generates JavaScript code for DateTimePicker component.
 * Provides both date and time selection in a single control.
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
 * Datetime_Picker_Control class
 *
 * Renders a combined date and time picker.
 * Values are stored in ISO 8601 format.
 * Supports 12-hour and 24-hour time formats.
 */
class Datetime_Picker_Control extends Base_Control {
	/**
	 * Render the datetime picker control JavaScript code.
	 *
	 * @return string JavaScript code for the datetime picker control.
	 */
	public function render() {
		$key         = $this->key;
		$attr        = $this->attr;
		$namespace   = $this->namespace;
		$label       = isset( $attr['label'] ) ? \esc_js( $attr['label'] ) : $key;
		$is_required = ! empty( $attr['required'] );

		// Get datetime format settings.
		$datetime_format = isset( $attr['datetimeFormat'] ) ? $attr['datetimeFormat'] : 'MM/DD/YYYY HH:mm';

		// Load format helper.
		require_once WPBS_PLUGIN_DIR . 'includes/helpers/helper-date-formats.php';
		$format_config = \WPBitsBlockStudio\Helpers\get_format_config( $datetime_format, 'datetime-picker' );

		if ( ! $format_config ) {
			$datetime_format = 'MM/DD/YYYY HH:mm';
			$format_config   = \WPBitsBlockStudio\Helpers\get_format_config( $datetime_format, 'datetime-picker' );
		}

		$is_12_hour     = $format_config['is_12_hour'];
		$js_format      = \esc_js( $format_config['js_format'] );
		$format_example = \esc_js( $format_config['example'] );

		// Create a functional component for the datetime picker with popover.
		$control_code  = "\t\t\t\tel(function DateTimePickerWithPopover() {\n";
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
		$control_code .= "\t\t\t\t\tconst datetimeFormat = '{$js_format}';\n";
		$control_code .= "\t\t\t\t\tconst formatExample = '{$format_example}';\n\n";

		// Add format validation function.
		$control_code .= "\t\t\t\t\tconst validateDatetimeFormat = (value) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!value) return true;\n";
		$control_code .= "\t\t\t\t\t\t" . \WPBitsBlockStudio\Helpers\generate_js_format_validator( $js_format ) . "\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		// Add format display function.
		$control_code .= "\t\t\t\t\tconst formatDisplayValue = (value) => {\n";
		$control_code .= "\t\t\t\t\t\tif (!value) return __('Select date and time', '{$namespace}');\n";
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
		$control_code .= "\t\t\t\t\t\t\t\t['DD',   String(date.getDate()).padStart(2, '0')],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['HH',   String(date.getHours()).padStart(2, '0')],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['hh',   String(date.getHours() % 12 || 12).padStart(2, '0')],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['h',    String(date.getHours() % 12 || 12)],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['mm',   String(date.getMinutes()).padStart(2, '0')],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['ss',   String(date.getSeconds()).padStart(2, '0')],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['A',    date.getHours() >= 12 ? 'PM' : 'AM'],\n";
		$control_code .= "\t\t\t\t\t\t\t\t['a',    date.getHours() >= 12 ? 'pm' : 'am']\n";
		$control_code .= "\t\t\t\t\t\t\t];\n";
		$control_code .= "\t\t\t\t\t\t\tlet formatted = datetimeFormat;\n";
		$control_code .= "\t\t\t\t\t\t\tmap.forEach(function(pair) {\n";
		$control_code .= "\t\t\t\t\t\t\t\tformatted = formatted.split(pair[0]).join(pair[1]);\n";
		$control_code .= "\t\t\t\t\t\t\t});\n";

		$control_code .= "\t\t\t\t\t\t\t\n";
		$control_code .= "\t\t\t\t\t\t\treturn formatted;\n";
		$control_code .= "\t\t\t\t\t\t} catch (e) {\n";
		$control_code .= "\t\t\t\t\t\t\treturn value;\n";
		$control_code .= "\t\t\t\t\t\t}\n";
		$control_code .= "\t\t\t\t\t};\n\n";

		$control_code .= "\t\t\t\t\treturn el('div', { className: 'datetime-picker-wrapper', style: { marginBottom: '16px' } },\n";
		$control_code .= "\t\t\t\t\t\tel('label', { style: { fontWeight: '600', marginBottom: '8px', display: 'block' } }, __('{$label}', '{$namespace}')" . ( $is_required ? " + ' *'" : '' ) . "),\n";
		$control_code .= "\t\t\t\t\t\tel(Button, {\n";
		$control_code .= "\t\t\t\t\t\t\tref: buttonRef,\n";
		$control_code .= "\t\t\t\t\t\t\tvariant: 'secondary',\n";
		$control_code .= "\t\t\t\t\t\t\tonClick: () => setIsOpen(true),\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-expanded': isOpen,\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-haspopup': 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-label': __('Open date and time picker', '{$namespace}'),\n";
		$control_code .= "\t\t\t\t\t\t\tstyle: { width: '100%', justifyContent: 'flex-start', display: 'flex', alignItems: 'center', gap: '8px' }\n";
		$control_code .= "\t\t\t\t\t\t}, \n";
		$control_code .= "\t\t\t\t\t\t\tel('svg', { width: '20', height: '20', viewBox: '0 0 20 20', fill: 'none', style: { flexShrink: 0 } },\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Calendar base\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('rect', { x: '2', y: '3', width: '12', height: '11', rx: '1', stroke: 'currentColor', strokeWidth: '1.5', fill: 'none' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Calendar header\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('line', { x1: '2', y1: '6', x2: '14', y2: '6', stroke: 'currentColor', strokeWidth: '1.5' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Calendar binding rings\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('line', { x1: '5', y1: '1', x2: '5', y2: '5', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('line', { x1: '11', y1: '1', x2: '11', y2: '5', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Calendar dots (dates)\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '5', cy: '8.5', r: '0.5', fill: 'currentColor' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '8', cy: '8.5', r: '0.5', fill: 'currentColor' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '11', cy: '8.5', r: '0.5', fill: 'currentColor' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '5', cy: '11', r: '0.5', fill: 'currentColor' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '8', cy: '11', r: '0.5', fill: 'currentColor' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Clock circle\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '14.5', cy: '14.5', r: '4', stroke: 'currentColor', strokeWidth: '1.5', fill: 'white' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Clock hands\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('line', { x1: '14.5', y1: '14.5', x2: '14.5', y2: '12', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('line', { x1: '14.5', y1: '14.5', x2: '16', y2: '14.5', stroke: 'currentColor', strokeWidth: '1.5', strokeLinecap: 'round' }),\n";
		$control_code .= "\t\t\t\t\t\t\t\t// Clock center dot\n";
		$control_code .= "\t\t\t\t\t\t\t\tel('circle', { cx: '14.5', cy: '14.5', r: '0.5', fill: 'currentColor' })\n";
		$control_code .= "\t\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\t\tformatDisplayValue(attributes.{$key})\n";
		$control_code .= "\t\t\t\t\t\t),\n";
		$control_code .= "\t\t\t\t\t\tisOpen && el(Popover, {\n";
		$control_code .= "\t\t\t\t\t\t\tanchor: buttonRef.current,\n";
		$control_code .= "\t\t\t\t\t\t\tposition: 'bottom left',\n";
		$control_code .= "\t\t\t\t\t\t\tonClose: handleCancel,\n";
		$control_code .= "\t\t\t\t\t\t\tfocusOnMount: 'container',\n";
		$control_code .= "\t\t\t\t\t\t\tclassName: 'datetime-picker-popover',\n";
		$control_code .= "\t\t\t\t\t\t\trole: 'dialog',\n";
		$control_code .= "\t\t\t\t\t\t\t'aria-label': __('Date and time picker', '{$namespace}')\n";
		$control_code .= "\t\t\t\t\t\t},\n";
		$control_code .= "\t\t\t\t\t\t\tel('div', { style: { padding: '16px', minWidth: '280px' } },\n";
		$control_code .= "\t\t\t\t\t\t\t\tel(DateTimePicker, {\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tcurrentDate: tempValue || '',\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tonChange: (date) => setTempValue(date),\n";
		$control_code .= "\t\t\t\t\t\t\t\t\tis12Hour: " . ( $is_12_hour ? 'true' : 'false' ) . "\n";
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
