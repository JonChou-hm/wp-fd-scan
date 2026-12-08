<?php
/**
 * Drift Detection Engine
 *
 * Core logic for comparing WooCommerce products with Neuroon API data.
 * Detects field-level differences and generates structured drift reports.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'class-neuroon-field-comparator-registry.php';

/**
 * Engine for detecting drift between WooCommerce and Neuroon products.
 *
 * Uses registered field comparators to perform comprehensive field-by-field comparison.
 * Returns structured results showing exactly which fields differ.
 */
class Neuroon_Drift_Detection_Engine {

	/**
	 * Field comparator registry.
	 *
	 * @var Neuroon_Field_Comparator_Registry
	 */
	private $registry;

	/**
	 * Mapping from sync config keys to API field names.
	 *
	 * @var array
	 */
	private static $sync_config_to_api_field = array(
		'name'       => 'name',
		'price'      => 'price',
		'stock'      => 'stock',
		'image'      => 'imageUrl',
		'url'        => 'url',
		'category'   => 'categories',  // v3.2.0: Changed from 'category' to 'categories' (array)
		'tags'       => 'tags',        // v3.2.0: New field
		'salePrice'  => 'salePrice',   // v3.2.0: New field
		// description: EXCLUIDO - gestionada 100% en Neuroon Dashboard (no en WC)
		// rating and review_count not compared in drift detection (no comparators)
		// isActive: EXCLUIDO - detectado por hook transition_post_status
	);

	/**
	 * Constructor.
	 *
	 * @param Neuroon_Field_Comparator_Registry $registry Field comparator registry
	 */
	public function __construct(Neuroon_Field_Comparator_Registry $registry) {
		$this->registry = $registry;
	}

	/**
	 * Get list of API field names that should be compared based on sync config.
	 *
	 * @return array List of API field names to compare
	 */
	public static function get_enabled_api_fields() {
		// Get sync fields config from product-sync-manager
		if (class_exists('Neuroon_Product_Sync_Manager')) {
			$sync_config = Neuroon_Product_Sync_Manager::get_sync_fields_config();
		} else {
			// Default config if manager not loaded
			// Note: description excluded - managed 100% in Neuroon Dashboard
			// Note: isActive excluded - detected by transition_post_status hook
			$sync_config = array(
				'name'      => true,
				'price'     => true,
				'stock'     => true,
				'image'     => true,
				'url'       => true,
				'category'  => true,
				'tags'      => true,   // v3.2.0
				'salePrice' => true,   // v3.2.0
			);
		}

		$enabled_fields = array();

		foreach (self::$sync_config_to_api_field as $config_key => $api_field) {
			if (!empty($sync_config[$config_key])) {
				$enabled_fields[] = $api_field;
			}
		}

		return $enabled_fields;
	}

	/**
	 * Detect drift for a single product.
	 *
	 * Compares WooCommerce product with Neuroon API data field-by-field.
	 * Only compares fields that are enabled in sync configuration (v3.0.0).
	 *
	 * @param WC_Product $wc_product    WooCommerce product
	 * @param array      $neuroon_product Neuroon product data from API
	 * @return array Drift detection result {
	 *     @type bool   $hasDrift       True if any field differs
	 *     @type int    $driftCount     Number of fields with differences
	 *     @type array  $differences    Array of field differences
	 *     @type string $externalId     Product external ID
	 *     @type string $detectedAt     Detection timestamp (ISO 8601)
	 * }
	 */
	public function detect($wc_product, $neuroon_product) {
		$differences = array();

		// Extract WooCommerce values
		$wc_values = $this->extract_wc_values($wc_product);

		// Get enabled fields from sync configuration (v3.0.0)
		$enabled_fields = self::get_enabled_api_fields();

		// Compare each registered field (only if enabled)
		foreach ($this->registry->get_all() as $field_name => $comparator) {
			// Skip fields not enabled in sync configuration
			if (!in_array($field_name, $enabled_fields, true)) {
				continue;
			}

			// Get values for this field
			$wc_value      = isset($wc_values[$field_name]) ? $wc_values[$field_name] : null;
			$neuroon_value = isset($neuroon_product[$field_name]) ? $neuroon_product[$field_name] : null;

			// Special handling for stock - API returns flat fields, comparator expects nested object
			if ('stock' === $field_name) {
				// Construct nested object from flat API fields
				$neuroon_value = array(
					'stockQuantity' => isset($neuroon_product['stockQuantity']) ? $neuroon_product['stockQuantity'] : null,
					'inStock'       => isset($neuroon_product['inStock']) ? $neuroon_product['inStock'] : null,
				);
			}

			// Compare values
			$matches = $comparator->compare($wc_value, $neuroon_value);

			// If no match, record difference
			if (!$matches) {
				$formatted_diff = $comparator->format_diff($wc_value, $neuroon_value);

				$differences[] = array(
					'field'            => $field_name,
					'wcValue'          => $wc_value,
					'neuroonValue'     => $neuroon_value,
					'wcFormatted'      => $formatted_diff['wcFormatted'],
					'neuroonFormatted' => $formatted_diff['neuroonFormatted'],
				);
			}
		}

		// Build result
		return array(
			'hasDrift'     => count($differences) > 0,
			'driftCount'   => count($differences),
			'differences'  => $differences,
			'externalId'   => (string) $wc_product->get_id(),
			'detectedAt'   => gmdate('Y-m-d\TH:i:s\Z'), // ISO 8601 UTC
		);
	}

	/**
	 * Detect drift for multiple products (batch operation).
	 *
	 * Optimized for bulk drift detection.
	 *
	 * @param array $wc_products     Array of WC_Product instances (keyed by external ID)
	 * @param array $neuroon_products Array of Neuroon product data (keyed by external ID)
	 * @return array Batch drift results {
	 *     @type int   $totalProducts   Total products analyzed
	 *     @type int   $productsWithDrift Number of products with drift
	 *     @type array $results         Individual drift results (keyed by external ID)
	 *     @type array $missing         External IDs not found in Neuroon API
	 * }
	 */
	public function detect_batch($wc_products, $neuroon_products) {
		$results            = array();
		$products_with_drift = 0;
		$missing            = array();

		foreach ($wc_products as $external_id => $wc_product) {
			if (!isset($neuroon_products[$external_id])) {
				$missing[] = $external_id;
				continue;
			}

			$drift_result = $this->detect($wc_product, $neuroon_products[$external_id]);
			$results[$external_id] = $drift_result;

			if ($drift_result['hasDrift']) {
				$products_with_drift++;
			}
		}

		return array(
			'totalProducts'     => count($wc_products),
			'productsWithDrift' => $products_with_drift,
			'results'           => $results,
			'missing'           => $missing,
			'detectedAt'        => gmdate('Y-m-d\TH:i:s\Z'),
		);
	}

	/**
	 * Extract WooCommerce product values for comparison.
	 *
	 * Maps WooCommerce getters to flat array structure matching Neuroon API format.
	 *
	 * @param WC_Product $wc_product WooCommerce product
	 * @return array Product values
	 */
	private function extract_wc_values($wc_product) {
		// Get primary image URL
		$image_id  = $wc_product->get_image_id();
		$image_url = $image_id ? wp_get_attachment_url($image_id) : '';

		$product_id = $wc_product->get_id();
		$category_source = $wc_product;
		if ($wc_product->is_type('variation')) {
			$parent_id = $wc_product->get_parent_id();
			if ($parent_id) {
				$category_source = wc_get_product($parent_id);
			}
		}

		$categories = Neuroon_Product_Sync_Manager::category_names_for_product($category_source);
		$tags       = Neuroon_Product_Sync_Manager::tag_names_for_product($category_source);

		$sale_price = Neuroon_Product_Sync_Manager::shop_sale_price($wc_product, $product_id);
		$sale_price_float = $sale_price > 0 ? (float) $sale_price : null;

		$price = (float) Neuroon_Product_Sync_Manager::shop_regular_price($wc_product);

		return array(
			'name'        => $wc_product->get_name(),
			'price'       => $price,
			'description' => $wc_product->get_description(),
			'stock'       => array(
				'stockQuantity' => $wc_product->get_stock_quantity(),
				'inStock'       => $wc_product->is_in_stock(),
			),
			'url'         => get_permalink($wc_product->get_id()),
			'imageUrl'    => $image_url,
			'categories'  => $categories,   // v3.2.0: Changed from 'category' to 'categories'
			'tags'        => $tags,         // v3.2.0: New field
			'salePrice'   => $sale_price_float,  // v3.2.0: New field
		);
	}

	/**
	 * Check if a specific field has drift.
	 *
	 * Useful for targeted checks (e.g., "does price differ?").
	 * Only checks fields enabled in sync configuration (v3.0.0).
	 *
	 * @param WC_Product $wc_product    WooCommerce product
	 * @param array      $neuroon_product Neuroon product data
	 * @param string     $field_name     Field to check
	 * @return bool True if field has drift
	 */
	public function has_field_drift($wc_product, $neuroon_product, $field_name) {
		$enabled_fields = self::get_enabled_api_fields();
		if (!in_array($field_name, $enabled_fields, true)) {
			return false; // Field not synced, so no drift
		}

		$comparator = $this->registry->get($field_name);
		if (null === $comparator) {
			return false; // Unknown field
		}

		$wc_values     = $this->extract_wc_values($wc_product);
		$wc_value      = isset($wc_values[$field_name]) ? $wc_values[$field_name] : null;
		$neuroon_value = isset($neuroon_product[$field_name]) ? $neuroon_product[$field_name] : null;

		// Special handling for stock - API returns flat fields, comparator expects nested object
		if ('stock' === $field_name) {
			$neuroon_value = array(
				'stockQuantity' => isset($neuroon_product['stockQuantity']) ? $neuroon_product['stockQuantity'] : null,
				'inStock'       => isset($neuroon_product['inStock']) ? $neuroon_product['inStock'] : null,
			);
		}

		return !$comparator->compare($wc_value, $neuroon_value);
	}

	/**
	 * Get summary statistics for batch results.
	 *
	 * Useful for admin dashboard.
	 *
	 * @param array $batch_result Batch drift result from detect_batch()
	 * @return array Summary statistics {
	 *     @type int   $totalProducts
	 *     @type int   $productsWithDrift
	 *     @type int   $productsInSync
	 *     @type float $driftPercentage
	 *     @type array $mostCommonDrifts Top 5 fields with most drift
	 * }
	 */
	public function get_summary($batch_result) {
		$total = $batch_result['totalProducts'];
		$with_drift = $batch_result['productsWithDrift'];

		// Count drift frequency by field
		$field_drift_counts = array();
		foreach ($batch_result['results'] as $result) {
			if ($result['hasDrift']) {
				foreach ($result['differences'] as $diff) {
					$field = $diff['field'];
					$field_drift_counts[$field] = isset($field_drift_counts[$field])
						? $field_drift_counts[$field] + 1
						: 1;
				}
			}
		}

		// Sort by frequency
		arsort($field_drift_counts);

		// Get top 5
		$most_common = array_slice($field_drift_counts, 0, 5, true);

		return array(
			'totalProducts'     => $total,
			'productsWithDrift' => $with_drift,
			'productsInSync'    => $total - $with_drift,
			'driftPercentage'   => $total > 0 ? round(($with_drift / $total) * 100, 2) : 0,
			'mostCommonDrifts'  => $most_common,
		);
	}

	/**
	 * Compare WooCommerce product with Neuroon data (static helper for reconciliation).
	 *
	 * Used during post-reinstall reconciliation when we already have Neuroon data
	 * from a batch API call and need to check for drift.
	 *
	 * @param int   $product_id     WooCommerce product ID
	 * @param array $neuroon_data   Neuroon product data from API
	 * @return bool True if drift detected, false if in sync
	 */
	public static function compare_with_neuroon_data($product_id, $neuroon_data) {
		// Safety check: WooCommerce must be active
		if (!function_exists('wc_get_product')) {
			return false;
		}

		$wc_product = wc_get_product($product_id);
		if (!$wc_product) {
			return false; // Product not found, can't detect drift
		}

		$registry = new Neuroon_Field_Comparator_Registry($wc_product);
		$engine = new self($registry);

		$result = $engine->detect($wc_product, $neuroon_data);

		return $result['hasDrift'];
	}

	/**
	 * Get drift details for a product with Neuroon data (static helper).
	 *
	 * Returns full drift result including which fields differ.
	 *
	 * @param int   $product_id     WooCommerce product ID
	 * @param array $neuroon_data   Neuroon product data from API
	 * @return array|null Drift result or null if product not found
	 */
	public static function get_drift_details($product_id, $neuroon_data) {
		// Safety check: WooCommerce must be active
		if (!function_exists('wc_get_product')) {
			return null;
		}

		$wc_product = wc_get_product($product_id);
		if (!$wc_product) {
			return null;
		}

		$registry = new Neuroon_Field_Comparator_Registry($wc_product);
		$engine = new self($registry);

		return $engine->detect($wc_product, $neuroon_data);
	}
}
