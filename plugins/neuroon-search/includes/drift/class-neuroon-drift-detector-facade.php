<?php
/**
 * Drift Detector Facade
 *
 * High-level API for drift detection.
 * Orchestrates cache, fetcher, engine, and presenter components.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(__FILE__) . 'class-neuroon-drift-cache.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-product-fetcher.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-drift-detection-engine.php';
require_once plugin_dir_path(__FILE__) . 'class-neuroon-field-comparator-registry.php';

/**
 * Facade for drift detection system.
 *
 * Provides simple API for:
 * - Single product drift detection
 * - Batch drift detection
 * - Cache management
 * - Admin utilities
 *
 * Implements Cache-Aside Pattern: Check cache → Fetch if miss → Store result
 */
class Neuroon_Drift_Detector_Facade {

	/**
	 * Shop ID.
	 *
	 * @var string
	 */
	private $shop_id;

	/**
	 * API key.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Drift cache.
	 *
	 * @var Neuroon_Drift_Cache
	 */
	private $cache;

	/**
	 * Product fetcher.
	 *
	 * @var Neuroon_Product_Fetcher
	 */
	private $fetcher;

	/**
	 * Constructor.
	 *
	 * @param string $shop_id Shop ID
	 * @param string $api_key API key
	 * @param int    $cache_ttl Cache TTL in seconds (default: 900 = 15 minutes)
	 */
	public function __construct($shop_id, $api_key, $cache_ttl = 900) {
		$this->shop_id   = $shop_id;
		$this->api_key   = $api_key;
		$this->cache     = new Neuroon_Drift_Cache($cache_ttl);
		$this->fetcher   = new Neuroon_Product_Fetcher($shop_id, $api_key);
	}

	/**
	 * Detect drift for a single product.
	 *
	 * Uses cache if available, otherwise fetches from API and caches result.
	 *
	 * @param string $external_id Product external ID
	 * @param bool   $force_refresh Force bypass cache (default: false)
	 * @return array|WP_Error Drift result or WP_Error on failure
	 */
	public function detect_drift($external_id, $force_refresh = false) {
		if (!$force_refresh) {
			$cached = $this->cache->get($external_id);
			if (null !== $cached) {
				return $cached;
			}
		}

		$wc_product = $this->get_wc_product_by_external_id($external_id);
		if (is_wp_error($wc_product)) {
			return $wc_product;
		}

		// Fetch from Neuroon API
		$neuroon_products = $this->fetcher->fetch_batch(array($external_id));
		if (is_wp_error($neuroon_products)) {
			return $neuroon_products;
		}

		if (empty($neuroon_products) || !isset($neuroon_products[0])) {
			return new WP_Error(
				'product_not_synced',
				/* translators: %s: WooCommerce product name */
				sprintf( esc_html__('Product "%s" not found in Neuroon. Please send this product first by clicking "Send to Neuroon".', 'neuroon-search'),
					$wc_product->get_name()
				)
			);
		}

		$engine = $this->create_engine($wc_product);
		$result = $engine->detect($wc_product, $neuroon_products[0]);

		// Cache result
		$this->cache->set($external_id, $result);

		return $result;
	}

	/**
	 * Detect drift using pre-fetched Neuroon API data.
	 * Used by delta sync to avoid re-fetching data we already have.
	 *
	 * @param string|int $external_id Product external ID
	 * @param array      $neuroon_product Product data from Neuroon API
	 * @return array|WP_Error Drift result or WP_Error on failure
	 */
	public function detect_drift_from_api_data($external_id, $neuroon_product) {
		$wc_product = $this->get_wc_product_by_external_id($external_id);
		if (is_wp_error($wc_product)) {
			return $wc_product;
		}

		$engine = $this->create_engine($wc_product);
		return $engine->detect($wc_product, $neuroon_product);
	}

	/**
	 * Get WooCommerce product by external ID.
	 *
	 * In the Neuroon integration, the external_id is the WooCommerce product ID itself.
	 * Products are synced with their native WooCommerce IDs as identifiers.
	 *
	 * @param string|int $external_id Product external ID (WooCommerce product ID)
	 * @return WC_Product|WP_Error Product instance or WP_Error
	 */
	private function get_wc_product_by_external_id($external_id) {
		// External ID is the WooCommerce product ID
		$product_id = intval($external_id);

		// Validate product ID
		if ($product_id <= 0) {
			return new WP_Error(
				'invalid_product_id',
				/* translators: %s: invalid external product ID */
				sprintf( esc_html__('Invalid product ID: %s', 'neuroon-search'), $external_id)
			);
		}

		if (!function_exists('wc_get_product')) {
			return new WP_Error(
				'woocommerce_not_active',
				__('WooCommerce is not active', 'neuroon-search')
			);
		}

		$product = wc_get_product($product_id);

		if (!$product) {
			return new WP_Error(
				'wc_product_not_found',
				/* translators: %d: WooCommerce product ID */
				sprintf( esc_html__('WooCommerce product with ID %d not found', 'neuroon-search'), $product_id)
			);
		}

		return $product;
	}

	/**
	 * Create drift detection engine for a product.
	 *
	 * @param WC_Product $wc_product WooCommerce product
	 * @return Neuroon_Drift_Detection_Engine Engine instance
	 */
	private function create_engine($wc_product) {
		$registry = new Neuroon_Field_Comparator_Registry($wc_product);
		return new Neuroon_Drift_Detection_Engine($registry);
	}

	public function invalidate_cache($external_ids) {
		if (is_string($external_ids)) {
			return $this->cache->invalidate($external_ids) ? 1 : 0;
		}

		return $this->cache->invalidate_batch($external_ids);
	}
}
