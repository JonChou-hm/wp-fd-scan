<?php
/**
 * Product Fetcher
 *
 * Fetches product data from Neuroon API with circuit breaker pattern.
 * Handles API failures gracefully and implements resilience patterns.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly
}

require_once plugin_dir_path(dirname(__FILE__)) . 'rate-limit-handler.php';

/**
 * Fetches products from Neuroon API with resilience.
 *
 * Implements Circuit Breaker Pattern:
 * - CLOSED: Normal operation, requests pass through
 * - OPEN: Too many failures, requests fail fast without API call
 * - HALF_OPEN: Testing if service recovered, limited requests
 */
class Neuroon_Product_Fetcher {

	/**
	 * Maximum batch size (matches backend limit).
	 *
	 * @var int
	 */
	const MAX_BATCH_SIZE = 50;

	/**
	 * Circuit breaker states.
	 */
	const CB_CLOSED = 'closed';
	const CB_OPEN = 'open';
	const CB_HALF_OPEN = 'half_open';

	/**
	 * Circuit breaker failure threshold (open circuit after N failures).
	 *
	 * @var int
	 */
	const CB_FAILURE_THRESHOLD = 5;

	/**
	 * Circuit breaker timeout (seconds to wait before trying half-open).
	 *
	 * @var int
	 */
	const CB_TIMEOUT = 60;

	/**
	 * Rate limit handler (for dependency injection in tests).
	 *
	 * @var string|null
	 */
	private static $rate_limit_handler = null;

	/**
	 * Set rate limit handler (for dependency injection in tests).
	 *
	 * @param string|object $handler Handler class name or instance
	 */
	public static function set_rate_limit_handler($handler) {
		self::$rate_limit_handler = $handler;
	}

	/**
	 * Get rate limit handler.
	 *
	 * @return string Handler class name
	 */
	private static function get_rate_limit_handler() {
		if (self::$rate_limit_handler === null) {
			return 'Neuroon_Rate_Limit_Handler';
		}
		return self::$rate_limit_handler;
	}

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
	 * Circuit breaker state key in transients.
	 *
	 * @var string
	 */
	private $cb_state_key;

	/**
	 * Constructor.
	 *
	 * @param string $shop_id Shop ID
	 * @param string $api_key API key
	 */
	public function __construct($shop_id, $api_key) {
		$this->shop_id       = $shop_id;
		$this->api_key       = $api_key;
		$this->cb_state_key  = 'neuroon_cb_state_' . md5($shop_id);
	}

	/**
	 * Fetch products by external IDs (batch operation).
	 *
	 * Uses new backend endpoint: GET /plugin/shops/{shopId}/products?externalIds=id1,id2,...
	 * Maximum 50 IDs per request.
	 *
	 * @param array $external_ids Array of product external IDs (max 50)
	 * @return array|WP_Error Array of products or WP_Error on failure
	 */
	public function fetch_batch($external_ids) {
		// Validate batch size
		if (count($external_ids) > self::MAX_BATCH_SIZE) {
			return new WP_Error(
				'batch_too_large',
				/* translators: %d: maximum batch size (number of products) */
				sprintf( esc_html__('Batch size cannot exceed %d products', 'neuroon-search'), self::MAX_BATCH_SIZE)
			);
		}

		// Check circuit breaker state
		$cb_check = $this->check_circuit_breaker();
		if (is_wp_error($cb_check)) {
			return $cb_check;
		}

		// Build API URL
		$api_url = $this->get_api_url() . '/plugin/shops/' . rawurlencode($this->shop_id) . '/products';
		$api_url = add_query_arg('externalIds', implode(',', $external_ids), $api_url);

		// Make API request with rate limiting and exponential backoff retry
		$handler = self::get_rate_limit_handler();
		$response = $handler::request_with_retry(
			$api_url,
			array(
				'method'  => 'GET',
				'headers' => array(
					'X-Shop-API-Key' => $this->api_key,
					'Origin'         => get_site_url(),
					'Accept'         => 'application/json',
				),
				'timeout' => 30,
			),
			'products-batch-fetch',
			3 // Max 3 retries with exponential backoff
		);

		// Handle errors
		if (is_wp_error($response)) {
			$this->record_failure();
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code($response);
		if ($status_code !== 200) {
			$this->record_failure();
			return new WP_Error(
				'api_http_error',
				/* translators: %d: HTTP status code returned by the API */
				sprintf(__('API returned HTTP %d while fetching products.', 'neuroon-search'), $status_code)
			);
		}

		// Parse response
		$body = wp_remote_retrieve_body($response);
		$data = json_decode($body, true);

		if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
			$this->record_failure();
			return new WP_Error('json_parse_error', __('Failed to parse API response', 'neuroon-search'));
		}

		// Success - record and return
		$this->record_success();
		return $data;
	}

	/**
	 * Fetch products in chunks (for large batches).
	 *
	 * Automatically splits into multiple requests if > MAX_BATCH_SIZE.
	 *
	 * @param array $external_ids Array of product external IDs
	 * @return array|WP_Error Merged array of products or WP_Error on failure
	 */
	public function fetch_chunked($external_ids) {
		$chunks = array_chunk($external_ids, self::MAX_BATCH_SIZE);
		$result = array();

		foreach ($chunks as $chunk) {
			$batch_result = $this->fetch_batch($chunk);

			if (is_wp_error($batch_result)) {
				// If any chunk fails, return error immediately
				return $batch_result;
			}

			$result = array_merge($result, $batch_result);
		}

		return $result;
	}

	/**
	 * Check circuit breaker state.
	 *
	 * @return true|WP_Error True if OK to proceed, WP_Error if circuit open
	 */
	private function check_circuit_breaker() {
		$state = get_transient($this->cb_state_key);

		if (false === $state) {
			// No state = circuit closed (normal)
			return true;
		}

		$current_state = $state['state'];

		// Circuit OPEN - fail fast
		if (self::CB_OPEN === $current_state) {
			$opened_at = $state['opened_at'];
			$elapsed   = time() - $opened_at;

			if ($elapsed >= self::CB_TIMEOUT) {
				$this->set_circuit_state(self::CB_HALF_OPEN);
				return true; // Allow limited requests
			}

			// Still in timeout period
			return new WP_Error(
				'circuit_breaker_open',
				/* translators: %d: number of seconds until the circuit breaker retry window opens */
				sprintf( esc_html__('Neuroon API temporarily unavailable. Retry in %d seconds.', 'neuroon-search'),
					self::CB_TIMEOUT - $elapsed
				)
			);
		}

		// Circuit HALF_OPEN or CLOSED - allow request
		return true;
	}

	/**
	 * Record successful API call.
	 */
	private function record_success() {
		$state = get_transient($this->cb_state_key);

		if (false !== $state && self::CB_HALF_OPEN === $state['state']) {
			// Success in HALF_OPEN state - close circuit
			delete_transient($this->cb_state_key);
		}
	}

	/**
	 * Record failed API call.
	 */
	private function record_failure() {
		$state = get_transient($this->cb_state_key);

		if (false === $state) {
			// First failure - initialize counter
			$state = array(
				'state'    => self::CB_CLOSED,
				'failures' => 1,
			);
		} else {
			if (self::CB_HALF_OPEN === $state['state']) {
				$this->set_circuit_state(self::CB_OPEN);
				return;
			}
			$state['failures'] = isset($state['failures']) ? $state['failures'] + 1 : 1;
		}

		if ($state['failures'] >= self::CB_FAILURE_THRESHOLD) {
			$this->set_circuit_state(self::CB_OPEN);
		} else {
			set_transient($this->cb_state_key, $state, self::CB_TIMEOUT);
		}
	}

	/**
	 * Set circuit breaker state.
	 *
	 * @param string $new_state New circuit state
	 */
	private function set_circuit_state($new_state) {
		$state = array(
			'state'     => $new_state,
			'opened_at' => time(),
			'failures'  => 0,
		);

		set_transient($this->cb_state_key, $state, 2 * self::CB_TIMEOUT);
	}

	/**
	 * Get API base URL.
	 *
	 * @return string API URL
	 */
	private function get_api_url() {
		return neuroon_get_api_url();
	}

	/**
	 * Get circuit breaker status (for admin dashboard).
	 *
	 * @return array Circuit breaker status
	 */
	public function get_circuit_status() {
		$state = get_transient($this->cb_state_key);

		if (false === $state) {
			return array(
				'state'    => self::CB_CLOSED,
				'failures' => 0,
				'healthy'  => true,
			);
		}

		return array(
			'state'      => $state['state'],
			'failures'   => isset($state['failures']) ? $state['failures'] : 0,
			'opened_at'  => isset($state['opened_at']) ? $state['opened_at'] : null,
			'healthy'    => self::CB_CLOSED === $state['state'],
		);
	}

	/**
	 * Reset circuit breaker (for admin manual reset).
	 */
	public function reset_circuit() {
		delete_transient($this->cb_state_key);
	}
}
