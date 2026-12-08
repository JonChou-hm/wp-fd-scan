<?php
/**
 * Field Comparator Registry
 *
 * Central registry for all field comparators used in drift detection.
 * Implements Registry Pattern for managing comparator instances.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'interface-neuroon-field-comparator.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-name-comparator.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-price-comparator.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-stock-comparator.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-array-comparator.php';       // v3.2.0: categories, tags
require_once plugin_dir_path(__FILE__) . 'class-neuroon-sale-price-comparator.php';  // v3.2.0: salePrice
// Note: description comparator removed - description managed 100% in Neuroon Dashboard

/**
 * Registry for field comparators.
 *
 * Provides centralized access to all registered comparators.
 * Allows iteration through all comparators for comprehensive drift detection.
 */
class Neuroon_Field_Comparator_Registry {

	/**
	 * Registered comparators (field_name => comparator instance).
	 *
	 * @var array<string, Neuroon_Field_Comparator>
	 */
	private $comparators = array();

	/**
	 * Constructor.
	 *
	 * @param WC_Product|null $wc_product WooCommerce product instance (needed for stock comparator)
	 */
	public function __construct($wc_product = null) {
		if ($wc_product !== null) {
			$this->register_default_comparators($wc_product);
		}
	}

	/**
	 * Register default comparators for standard product fields.
	 *
	 * @param WC_Product $wc_product WooCommerce product instance
	 */
	private function register_default_comparators($wc_product) {
		// Note: description comparator removed - description managed 100% in Neuroon Dashboard
		$this->register(new Neuroon_Name_Comparator('name'));
		$this->register(new Neuroon_Price_Comparator());
		$this->register(new Neuroon_Stock_Comparator($wc_product));
		$this->register(new Neuroon_Name_Comparator('url'));
		$this->register(new Neuroon_Name_Comparator('imageUrl'));

		// v3.2.0: New comparators for array fields and sale price
		$this->register(new Neuroon_Array_Comparator('categories'));  // Replaces 'category'
		$this->register(new Neuroon_Array_Comparator('tags'));
		$this->register(new Neuroon_Sale_Price_Comparator());
	}

	/**
	 * Register a comparator.
	 *
	 * @param Neuroon_Field_Comparator $comparator Comparator instance
	 */
	public function register(Neuroon_Field_Comparator $comparator) {
		$this->comparators[$comparator->get_field_name()] = $comparator;
	}

	/**
	 * Get a comparator by field name.
	 *
	 * @param string $field_name Field name
	 * @return Neuroon_Field_Comparator|null Comparator instance or null if not found
	 */
	public function get($field_name) {
		return isset($this->comparators[$field_name]) ? $this->comparators[$field_name] : null;
	}

	/**
	 * Check if a comparator is registered for a field.
	 *
	 * @param string $field_name Field name
	 * @return bool True if comparator exists
	 */
	public function has($field_name) {
		return isset($this->comparators[$field_name]);
	}

	/**
	 * Get all registered comparators.
	 *
	 * @return array<string, Neuroon_Field_Comparator> Array of comparators (field_name => comparator)
	 */
	public function get_all() {
		return $this->comparators;
	}

	/**
	 * Get list of all registered field names.
	 *
	 * @return array<string> Field names
	 */
	public function get_field_names() {
		return array_keys($this->comparators);
	}

	/**
	 * Create a default registry without product context.
	 *
	 * Used by static helper methods that don't have access to a WC_Product instance.
	 * Creates comparators that don't require product context.
	 *
	 * @return self Registry instance
	 */
	public static function create_default() {
		// Create empty registry
		$registry = new self(null);

		$registry->register(new Neuroon_Name_Comparator('name'));
		$registry->register(new Neuroon_Price_Comparator());
		$registry->register(new Neuroon_Name_Comparator('url'));
		$registry->register(new Neuroon_Name_Comparator('imageUrl'));
		$registry->register(new Neuroon_Array_Comparator('categories'));
		$registry->register(new Neuroon_Array_Comparator('tags'));
		$registry->register(new Neuroon_Sale_Price_Comparator());
		// Note: Stock comparator requires product context, not included in default

		return $registry;
	}
}
