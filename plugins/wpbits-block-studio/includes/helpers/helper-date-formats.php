<?php
/**
 * Date Format Helper Functions
 *
 * Provides utilities for handling date format settings across
 * date picker, datetime picker, and time picker controls.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio\Helpers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get available date formats
 *
 * @return array Array of date format options.
 */
function get_date_formats() {
	return array(
		'MM/DD/YYYY'    => array(
			'label'      => __( 'MM/DD/YYYY (US Format)', 'wpbits-block-studio' ),
			'example'    => '12/25/2024',
			'js_format'  => 'MM/DD/YYYY',
			'php_format' => 'm/d/Y',
		),
		'DD/MM/YYYY'    => array(
			'label'      => __( 'DD/MM/YYYY (European Format)', 'wpbits-block-studio' ),
			'example'    => '25/12/2024',
			'js_format'  => 'DD/MM/YYYY',
			'php_format' => 'd/m/Y',
		),
		'YYYY-MM-DD'    => array(
			'label'      => __( 'YYYY-MM-DD (ISO Format)', 'wpbits-block-studio' ),
			'example'    => '2024-12-25',
			'js_format'  => 'YYYY-MM-DD',
			'php_format' => 'Y-m-d',
		),
		'DD-MM-YYYY'    => array(
			'label'      => __( 'DD-MM-YYYY (Dash Format)', 'wpbits-block-studio' ),
			'example'    => '25-12-2024',
			'js_format'  => 'DD-MM-YYYY',
			'php_format' => 'd-m-Y',
		),
		'MM-DD-YYYY'    => array(
			'label'      => __( 'MM-DD-YYYY (US Dash Format)', 'wpbits-block-studio' ),
			'example'    => '12-25-2024',
			'js_format'  => 'MM-DD-YYYY',
			'php_format' => 'm-d-Y',
		),
		'DD.MM.YYYY'    => array(
			'label'      => __( 'DD.MM.YYYY (Dot Format)', 'wpbits-block-studio' ),
			'example'    => '25.12.2024',
			'js_format'  => 'DD.MM.YYYY',
			'php_format' => 'd.m.Y',
		),
		'MMMM DD, YYYY' => array(
			'label'      => __( 'MMMM DD, YYYY (Long Format)', 'wpbits-block-studio' ),
			'example'    => 'December 25, 2024',
			'js_format'  => 'MMMM DD, YYYY',
			'php_format' => 'F j, Y',
		),
		'DD MMMM YYYY'  => array(
			'label'      => __( 'DD MMMM YYYY (European Long)', 'wpbits-block-studio' ),
			'example'    => '25 December 2024',
			'js_format'  => 'DD MMMM YYYY',
			'php_format' => 'j F Y',
		),
	);
}

/**
 * Get available time formats
 *
 * @return array Array of time format options.
 */
function get_time_formats() {
	return array(
		'HH:mm'  => array(
			'label'      => __( 'HH:mm (24-hour)', 'wpbits-block-studio' ),
			'example'    => '14:30',
			'js_format'  => 'HH:mm',
			'php_format' => 'H:i',
			'is_12_hour' => false,
		),
		'h:mm A' => array(
			'label'      => __( 'h:mm A (12-hour)', 'wpbits-block-studio' ),
			'example'    => '2:30 PM',
			'js_format'  => 'h:mm A',
			'php_format' => 'g:i A',
			'is_12_hour' => true,
		),
	);
}

/**
 * Get available datetime formats
 *
 * @return array Array of datetime format options.
 */
function get_datetime_formats() {
	$date_formats     = get_date_formats();
	$time_formats     = get_time_formats();
	$datetime_formats = array();

	// Combine date and time formats.
	foreach ( $date_formats as $date_key => $date_format ) {
		foreach ( $time_formats as $time_key => $time_format ) {
			$key                      = $date_key . ' ' . $time_key;
			$datetime_formats[ $key ] = array(
				'label'      => $date_format['label'] . ' + ' . $time_format['label'],
				'example'    => $date_format['example'] . ' ' . $time_format['example'],
				'js_format'  => $date_format['js_format'] . ' ' . $time_format['js_format'],
				'php_format' => $date_format['php_format'] . ' ' . $time_format['php_format'],
				'is_12_hour' => $time_format['is_12_hour'],
			);
		}
	}

	return $datetime_formats;
}

/**
 * Get default format for a control type
 *
 * @param string $control_type The control type (date-picker, datetime-picker, time-picker).
 * @return string Default format key.
 */
function get_default_format( $control_type ) {
	switch ( $control_type ) {
		case 'date-picker':
			return 'MM/DD/YYYY';
		case 'datetime-picker':
			return 'MM/DD/YYYY HH:mm';
		case 'time-picker':
			return 'HH:mm';
		default:
			return 'MM/DD/YYYY';
	}
}

/**
 * Validate format for a control type
 *
 * @param string $format The format to validate.
 * @param string $control_type The control type.
 * @return bool True if valid, false otherwise.
 */
function validate_format( $format, $control_type ) {
	switch ( $control_type ) {
		case 'date-picker':
			$available_formats = get_date_formats();
			break;
		case 'datetime-picker':
			$available_formats = get_datetime_formats();
			break;
		case 'time-picker':
			$available_formats = get_time_formats();
			break;
		default:
			return false;
	}

	return array_key_exists( $format, $available_formats );
}

/**
 * Get format configuration for a specific format and control type
 *
 * @param string $format The format key.
 * @param string $control_type The control type.
 * @return array|null Format configuration or null if not found.
 */
function get_format_config( $format, $control_type ) {
	switch ( $control_type ) {
		case 'date-picker':
			$available_formats = get_date_formats();
			break;
		case 'datetime-picker':
			$available_formats = get_datetime_formats();
			break;
		case 'time-picker':
			$available_formats = get_time_formats();
			break;
		default:
			return null;
	}

	return isset( $available_formats[ $format ] ) ? $available_formats[ $format ] : null;
}

/**
 * Generate JavaScript format validation function
 *
 * @param string $js_format The JavaScript format string.
 * @return string JavaScript validation function code.
 */
function generate_js_format_validator( $js_format ) {
	// Convert format to regex pattern for validation.
	$pattern = $js_format;

	// Replace format tokens with regex patterns.
	$replacements = array(
		'YYYY' => '\\d{4}',
		'MM'   => '\\d{2}',
		'DD'   => '\\d{2}',
		'HH'   => '\\d{2}',
		'mm'   => '\\d{2}',
		'ss'   => '\\d{2}',
		'h'    => '\\d{1,2}',
		'A'    => '[AP]M',
		'MMMM' => '[A-Za-z]+',
	);

	foreach ( $replacements as $token => $regex ) {
		$pattern = str_replace( $token, $regex, $pattern );
	}

	// Escape special regex characters.
	$pattern = preg_quote( $pattern, '/' );

	// Restore the regex patterns.
	foreach ( $replacements as $token => $regex ) {
		$escaped_token = preg_quote( $token, '/' );
		$pattern       = str_replace( $escaped_token, $regex, $pattern );
	}

	return "const formatRegex = new RegExp('^{$pattern}$'); return formatRegex.test(value);";
}

/**
 * Generate JavaScript format function
 *
 * @param string $js_format The JavaScript format string.
 * @return string JavaScript formatting function code.
 */
function generate_js_formatter( $js_format ) {
	return "
		const formatDate = (dateValue, format) => {
			if (!dateValue) return '';
			
			try {
				const date = new Date(dateValue);
				if (isNaN(date.getTime())) return dateValue;
				
				const formatMap = {
					'YYYY': date.getFullYear(),
					'MM': String(date.getMonth() + 1).padStart(2, '0'),
					'DD': String(date.getDate()).padStart(2, '0'),
					'HH': String(date.getHours()).padStart(2, '0'),
					'mm': String(date.getMinutes()).padStart(2, '0'),
					'ss': String(date.getSeconds()).padStart(2, '0'),
					'h': String(date.getHours() % 12 || 12),
					'A': date.getHours() >= 12 ? 'PM' : 'AM',
					'MMMM': date.toLocaleDateString('en-US', { month: 'long' })
				};
				
				let formatted = format;
				Object.keys(formatMap).forEach(token => {
					formatted = formatted.replace(new RegExp(token, 'g'), formatMap[token]);
				});
				
				return formatted;
			} catch (e) {
				return dateValue;
			}
		};
		
		return formatDate(value, '{$js_format}');
	";
}
