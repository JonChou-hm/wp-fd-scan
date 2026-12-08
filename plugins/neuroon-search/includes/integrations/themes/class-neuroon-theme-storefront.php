<?php
/**
 * Storefront Theme Integration
 *
 * Storefront is the official WooCommerce theme and uses standard
 * get_product_search_form() and .woocommerce-product-search classes.
 * Both are already handled by the base seamless class filters and
 * default selectors. This module exists for completeness.
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Storefront {

	public static function init() {
		// Storefront is fully covered by:
		// - get_search_form filter (base seamless)
		// - get_product_search_form filter (base seamless)
		// - .woocommerce-product-search selector (default selectors)
		// No additional configuration needed.
	}
}
