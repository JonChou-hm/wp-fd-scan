<?php
/**
 * Array Comparator
 *
 * Compares array fields between WooCommerce and Neuroon (categories, tags).
 * Order is not significant - arrays are compared as sets.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'interface-neuroon-field-comparator.php';

/**
 * Comparator for array fields (categories, tags).
 *
 * Compares arrays as sets - order doesn't matter.
 * Empty arrays and null values are considered equivalent.
 */
class Neuroon_Array_Comparator implements Neuroon_Field_Comparator {

	/**
	 * Field name handled by this comparator.
	 *
	 * @var string
	 */
	private $field_name;

	/**
	 * Constructor.
	 *
	 * @param string $field_name Field name (e.g., 'categories', 'tags')
	 */
	public function __construct($field_name) {
		$this->field_name = $field_name;
	}

	/**
	 * Compare arrays as sets (order doesn't matter).
	 *
	 * @param mixed $wc_value      WooCommerce array value
	 * @param mixed $neuroon_value Neuroon array value
	 * @return bool True if arrays contain same elements
	 */
	public function compare($wc_value, $neuroon_value) {
		$wc_array = $this->normalize_to_array($wc_value);
		$neuroon_array = $this->normalize_to_array($neuroon_value);

		// Sort both arrays for comparison (order doesn't matter)
		sort($wc_array, SORT_STRING);
		sort($neuroon_array, SORT_STRING);

		// Compare sorted arrays
		return $wc_array === $neuroon_array;
	}

	/**
	 * Normalize value to array for comparison.
	 * Trims whitespace and converts to lowercase for consistent comparison.
	 *
	 * @param mixed $value Value to normalize
	 * @return array Normalized array
	 */
	private function normalize_to_array($value) {
		if (is_array($value)) {
			// Filter out empty values, trim, and lowercase for comparison
			$normalized = array();
			foreach ($value as $item) {
				$trimmed = trim(strval($item));
				if (!empty($trimmed)) {
					// Use lowercase for comparison to ignore case differences
					$normalized[] = mb_strtolower($trimmed, 'UTF-8');
				}
			}
			return array_values(array_unique($normalized));
		}

		if (!empty($value) && is_string($value)) {
			$trimmed = trim($value);
			return !empty($trimmed) ? array(mb_strtolower($trimmed, 'UTF-8')) : array();
		}

		return array();
	}

	/**
	 * Format diff for UI (comma-separated list).
	 *
	 * @param mixed $wc_value      WooCommerce array
	 * @param mixed $neuroon_value Neuroon array
	 * @return array Formatted diff
	 */
	public function format_diff($wc_value, $neuroon_value) {
		$wc_array = $this->normalize_to_array($wc_value);
		$neuroon_array = $this->normalize_to_array($neuroon_value);

		return array(
			'wcFormatted'      => empty($wc_array) ? __('(none)', 'neuroon-search') : esc_html(implode(', ', $wc_array)),
			'neuroonFormatted' => empty($neuroon_array) ? __('(none)', 'neuroon-search') : esc_html(implode(', ', $neuroon_array)),
		);
	}

	/**
	 * Get field name.
	 *
	 * @return string Field name
	 */
	public function get_field_name() {
		return $this->field_name;
	}
}
