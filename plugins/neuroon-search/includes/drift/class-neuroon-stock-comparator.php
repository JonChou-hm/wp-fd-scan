<?php
/**
 * Stock Comparator
 *
 * Compares product stock between WooCommerce and Neuroon.
 * Handles both stock quantity (if managing stock) and stock status.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'interface-neuroon-field-comparator.php';

/**
 * Comparator for product stock.
 *
 * Complex comparison logic:
 * - If product manages stock: compare stockQuantity (integer)
 * - If product does NOT manage stock: compare inStock (boolean)
 */
class Neuroon_Stock_Comparator implements Neuroon_Field_Comparator {

	/**
	 * WooCommerce product instance.
	 *
	 * @var WC_Product
	 */
	private $wc_product;

	/**
	 * Constructor.
	 *
	 * @param WC_Product $wc_product WooCommerce product
	 */
	public function __construct($wc_product) {
		$this->wc_product = $wc_product;
	}

	/**
	 * Compare stock (quantity or status depending on product settings).
	 *
	 * @param mixed $wc_value      WooCommerce stock value (ignored, we use $this->wc_product)
	 * @param mixed $neuroon_value Neuroon stock value (array with 'stockQuantity' and 'inStock')
	 * @return bool True if stock matches
	 */
	public function compare($wc_value, $neuroon_value) {
		// If product manages stock, compare quantity
		if ($this->wc_product->managing_stock()) {
			$wc_qty      = (int) $this->wc_product->get_stock_quantity();
			$neuroon_qty = isset($neuroon_value['stockQuantity']) ? (int) $neuroon_value['stockQuantity'] : 0;

			return $wc_qty === $neuroon_qty;
		}

		$wc_in_stock      = $this->wc_product->is_in_stock();
		$neuroon_in_stock = isset($neuroon_value['inStock']) ? (bool) $neuroon_value['inStock'] : false;

		return $wc_in_stock === $neuroon_in_stock;
	}

	/**
	 * Format diff for UI.
	 *
	 * Shows either quantity or status depending on product settings.
	 *
	 * @param mixed $wc_value      WooCommerce stock value (ignored)
	 * @param mixed $neuroon_value Neuroon stock value
	 * @return array Formatted diff
	 */
	public function format_diff($wc_value, $neuroon_value) {
		// If product manages stock, show quantity
		if ($this->wc_product->managing_stock()) {
			$wc_qty      = $this->wc_product->get_stock_quantity();
			$neuroon_qty = isset($neuroon_value['stockQuantity']) ? $neuroon_value['stockQuantity'] : 0;

			return array(
				/* translators: %d: stock quantity in units */
				'wcFormatted'      => sprintf( esc_html__('%d units', 'neuroon-search'), $wc_qty),
				/* translators: %d: stock quantity in units */
				'neuroonFormatted' => sprintf( esc_html__('%d units', 'neuroon-search'), $neuroon_qty),
			);
		}

		$wc_in_stock      = $this->wc_product->is_in_stock();
		$neuroon_in_stock = isset($neuroon_value['inStock']) ? $neuroon_value['inStock'] : false;

		return array(
			'wcFormatted'      => $wc_in_stock ? __('In Stock', 'neuroon-search') : __('Out of Stock', 'neuroon-search'),
			'neuroonFormatted' => $neuroon_in_stock ? __('In Stock', 'neuroon-search') : __('Out of Stock', 'neuroon-search'),
		);
	}

	/**
	 * Get field name.
	 *
	 * @return string Field name
	 */
	public function get_field_name() {
		return 'stock';
	}
}
