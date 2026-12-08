<?php
/**
 * Name Comparator
 *
 * Compares product names between WooCommerce and Neuroon.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'interface-neuroon-field-comparator.php';

/**
 * Comparator for product names.
 *
 * Uses case-sensitive comparison after trimming whitespace.
 */
class Neuroon_Name_Comparator implements Neuroon_Field_Comparator {

	/**
	 * Field name handled by this comparator.
	 *
	 * @var string
	 */
	private $field_name;

	/**
	 * Constructor.
	 *
	 * @param string $field_name Field name (default: 'name', but can be reused for url, imageUrl, category, etc.)
	 */
	public function __construct($field_name = 'name') {
		$this->field_name = $field_name;
	}

	/**
	 * Compare names (case-sensitive, trimmed).
	 *
	 * @param mixed $wc_value      WooCommerce name
	 * @param mixed $neuroon_value Neuroon name
	 * @return bool True if names match
	 */
	public function compare($wc_value, $neuroon_value) {
		$wc_normalized      = trim((string) $wc_value);
		$neuroon_normalized = trim((string) $neuroon_value);

		// Case-sensitive comparison
		return $wc_normalized === $neuroon_normalized;
	}

	/**
	 * Format diff for UI.
	 *
	 * @param mixed $wc_value      WooCommerce name
	 * @param mixed $neuroon_value Neuroon name
	 * @return array Formatted diff
	 */
	public function format_diff($wc_value, $neuroon_value) {
		return array(
			'wcFormatted'      => esc_html((string) $wc_value),
			'neuroonFormatted' => esc_html((string) $neuroon_value),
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
