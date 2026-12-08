<?php
/**
 * Sale Price Comparator
 *
 * Compares sale prices between WooCommerce and Neuroon with epsilon tolerance.
 * Handles null values (no sale) vs 0 vs actual sale price.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'interface-neuroon-field-comparator.php';

/**
 * Comparator for sale prices.
 *
 * Uses epsilon tolerance (0.01) to handle floating-point precision issues.
 * Treats null, empty, 0 as "no sale price".
 */
class Neuroon_Sale_Price_Comparator implements Neuroon_Field_Comparator {

	/**
	 * Epsilon tolerance for float comparison (1 cent).
	 *
	 * @var float
	 */
	const EPSILON = 0.01;

	/**
	 * Compare sale prices with epsilon tolerance.
	 *
	 * Null/empty/0 all mean "no sale price".
	 *
	 * @param mixed $wc_value      WooCommerce sale price
	 * @param mixed $neuroon_value Neuroon sale price
	 * @return bool True if prices match within tolerance
	 */
	public function compare($wc_value, $neuroon_value) {
		$wc_price = $this->normalize_price($wc_value);
		$neuroon_price = $this->normalize_price($neuroon_value);

		// Both null/empty/0 = no sale, consider equal
		if ($wc_price === null && $neuroon_price === null) {
			return true;
		}

		// One is null, other is not = different
		if ($wc_price === null || $neuroon_price === null) {
			return false;
		}

		// Both have values, compare with epsilon tolerance
		$diff = abs($wc_price - $neuroon_price);
		return round($diff, 4) < self::EPSILON;
	}

	/**
	 * Normalize price value.
	 *
	 * @param mixed $value Price value
	 * @return float|null Normalized price or null if no sale
	 */
	private function normalize_price($value) {
		if ($value === null || $value === '' || $value === false) {
			return null;
		}

		$price = (float) $value;

		// 0 or negative = no sale price
		if ($price <= 0) {
			return null;
		}

		return $price;
	}

	/**
	 * Format diff for UI (with currency).
	 *
	 * @param mixed $wc_value      WooCommerce sale price
	 * @param mixed $neuroon_value Neuroon sale price
	 * @return array Formatted diff with currency symbol
	 */
	public function format_diff($wc_value, $neuroon_value) {
		$wc_price = $this->normalize_price($wc_value);
		$neuroon_price = $this->normalize_price($neuroon_value);
		$currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'EUR';

		$wc_formatted = $wc_price !== null
			? wc_price($wc_price, array('currency' => $currency))
			: __('No sale', 'neuroon-search');

		$neuroon_formatted = $neuroon_price !== null
			? wc_price($neuroon_price, array('currency' => $currency))
			: __('No sale', 'neuroon-search');

		return array(
			'wcFormatted'      => $wc_formatted,
			'neuroonFormatted' => $neuroon_formatted,
		);
	}

	/**
	 * Get field name.
	 *
	 * @return string Field name
	 */
	public function get_field_name() {
		return 'salePrice';
	}
}
