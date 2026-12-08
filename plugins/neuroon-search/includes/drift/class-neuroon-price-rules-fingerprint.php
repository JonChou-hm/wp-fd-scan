<?php
if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Price_Rules_Fingerprint {

	const OPTION_NAME = 'neuroon_price_rules_fingerprint';

	const PRICE_OPTIONS = array(
		'woocommerce_tax_display_shop',
		'woocommerce_calc_taxes',
		'woocommerce_prices_include_tax',
		'woocommerce_tax_based_on',
		'woocommerce_default_country',
		'woocommerce_default_customer_address',
		'woocommerce_allowed_countries',
		'woocommerce_all_except_countries',
		'woocommerce_specific_allowed_countries',
		'woocommerce_price_num_decimals',
		'woocommerce_tax_round_at_subtotal',
		'woocommerce_currency',
		'woocommerce_store_postcode',
		'woocommerce_store_city',
	);

	public static function compute() {
		$snapshot = array('options' => array());
		foreach (self::PRICE_OPTIONS as $option_name) {
			$snapshot['options'][$option_name] = get_option($option_name, null);
		}
		$snapshot['taxes'] = self::tax_snapshot();

		return hash('sha256', wp_json_encode($snapshot));
	}

	private static function tax_snapshot() {
		if (!class_exists('WC_Tax')) {
			return array();
		}
		if (!class_exists('Neuroon_Product_Sync_Manager')) {
			require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
		}

		$location = Neuroon_Product_Sync_Manager::visitor_default_tax_location();
		$classes  = array_merge(array(''), WC_Tax::get_tax_class_slugs());
		$rates    = array();
		$base     = array();
		foreach ($classes as $tax_class) {
			$rates[$tax_class] = WC_Tax::get_rates_from_location($tax_class, $location);
			$base[$tax_class]  = WC_Tax::get_base_tax_rates($tax_class);
		}

		return array(
			'location'   => $location,
			'classes'    => $classes,
			'rates'      => $rates,
			'base_rates' => $base,
		);
	}
}
