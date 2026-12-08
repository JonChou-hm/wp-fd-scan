<?php
/**
 * Field Comparator Interface
 *
 * Defines the contract for all field comparators used in drift detection.
 * Each comparator implements the comparison logic for a specific product field.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

/**
 * Interface for field comparators using Strategy Pattern.
 *
 * Allows extensible field comparison logic - easy to add new comparators
 * or modify existing ones without affecting the drift detection engine.
 */
interface Neuroon_Field_Comparator {

	/**
	 * Compare field values between WooCommerce and Neuroon.
	 *
	 * @param mixed $wc_value      WooCommerce value
	 * @param mixed $neuroon_value Neuroon API value
	 * @return bool True if values match (no drift), false if different (drift detected)
	 */
	public function compare($wc_value, $neuroon_value);

	/**
	 * Get human-readable diff for UI display.
	 *
	 * Formats the values for display in the drift modal, showing
	 * what changed between WooCommerce and Neuroon.
	 *
	 * @param mixed $wc_value      WooCommerce value
	 * @param mixed $neuroon_value Neuroon API value
	 * @return array {
	 *     Formatted diff for display
	 *
	 *     @type string $wcFormatted      WooCommerce value formatted for display
	 *     @type string $neuroonFormatted Neuroon value formatted for display
	 * }
	 */
	public function format_diff($wc_value, $neuroon_value);

	/**
	 * Get the field name this comparator handles.
	 *
	 * @return string Field name (e.g., 'name', 'price', 'stock')
	 */
	public function get_field_name();
}