<?php
/**
 * Price Comparator
 *
 * Compares product prices between WooCommerce and Neuroon with epsilon tolerance.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'interface-neuroon-field-comparator.php';

/**
 * Comparator for product prices.
 *
 * Uses epsilon tolerance (0.01) to handle floating-point precision issues.
 */
class Neuroon_Price_Comparator implements Neuroon_Field_Comparator {

	/**
	 * Epsilon tolerance for float comparison (1 cent).
	 *
	 * @var float
	 */
	const EPSILON = 0.01;

	/**
	 * Compare prices with epsilon tolerance.
	 *
	 * Prevents false positives from floating-point precision issues
	 * (e.g., 10.99999999 vs 11.00000001 are considered equal).
	 *
	 * @param mixed $wc_value      WooCommerce price
	 * @param mixed $neuroon_value Neuroon price
	 * @return bool True if prices match within tolerance
	 */
	public function compare($wc_value, $neuroon_value) {
		$wc_price      = (float) $wc_value;
		$neuroon_price = (float) $neuroon_value;

		// Handle NaN and Infinity (treat as mismatch)
		if (!is_finite($wc_price) || !is_finite($neuroon_price)) {
			return false;
		}

		// (rounding to fewer decimals would make values like 0.0099 round to 0.01, which is not < 0.01)
		$diff = abs($wc_price - $neuroon_price);

		// Compare with epsilon tolerance
		return round($diff, 4) < self::EPSILON;
	}

	/**
	 * Format diff for UI (with currency).
	 *
	 * @param mixed $wc_value      WooCommerce price
	 * @param mixed $neuroon_value Neuroon price
	 * @return array Formatted diff with currency symbol
	 */
	public function format_diff($wc_value, $neuroon_value) {
		$currency = get_woocommerce_currency();

		return array(
			'wcFormatted'      => wc_price((float) $wc_value, array('currency' => $currency)),
			'neuroonFormatted' => wc_price((float) $neuroon_value, array('currency' => $currency)),
		);
	}

	/**
	 * Get field name.
	 *
	 * @return string Field name
	 */
	public function get_field_name() {
		return 'price';
	}
}
