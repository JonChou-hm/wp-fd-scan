<?php
/**
 * PHPUnit bootstrap file for RateMyAgent WordPress Plugin
 */

// Composer autoloader
require_once dirname(__DIR__) . '/vendor/autoload.php';

// Load PHPUnit Polyfills
require_once dirname(__DIR__) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

// Define constants for testing
if (!defined('ABSPATH')) {
	define('ABSPATH', dirname(__DIR__) . '/');
}

if (!defined('RMA_PLUGIN_VERSION')) {
	define('RMA_PLUGIN_VERSION', '1.8.0');
}

if (!defined('RMA_NONCE_KEY')) {
	define('RMA_NONCE_KEY', 'rma_official_nonce');
}

if (!defined('RMA_TEXT_DOMAIN')) {
	define('RMA_TEXT_DOMAIN', 'ratemyagent-official');
}

if (!defined('FS_CHMOD_FILE')) {
	define('FS_CHMOD_FILE', 0644);
}

// Mock WordPress functions for unit tests
if (!function_exists('__')) {
	function __($text, $domain = 'default') {
		return $text;
	}
}

if (!function_exists('_e')) {
	function _e($text, $domain = 'default') {
		echo esc_html($text);
	}
}

if (!function_exists('esc_html__')) {
	function esc_html__($text, $domain = 'default') {
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}
}

if (!function_exists('esc_html_e')) {
	function esc_html_e($text, $domain = 'default') {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.NonSingularStringLiteralDomain -- Test mock function
		echo esc_html__($text, $domain);
	}
}

if (!function_exists('esc_attr')) {
	function esc_attr($text) {
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}
}

if (!function_exists('esc_url')) {
	function esc_url($url) {
		return filter_var($url, FILTER_SANITIZE_URL);
	}
}

if (!function_exists('esc_html')) {
	function esc_html($text) {
		return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
	}
}

if (!function_exists('wp_strip_all_tags')) {
	function wp_strip_all_tags($string, $remove_breaks = false) {
		$string = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $string);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test mock implementation
		$string = strip_tags($string);
		if ($remove_breaks) {
			$string = preg_replace('/[\r\n\t ]+/', ' ', $string);
		}
		return trim($string);
	}
}

if (!function_exists('sanitize_text_field')) {
	function sanitize_text_field($str) {
		return wp_strip_all_tags($str);
	}
}

if (!function_exists('sanitize_hex_color')) {
	function sanitize_hex_color($color) {
		if (preg_match('/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color)) {
			return $color;
		}
		return '';
	}
}

if (!function_exists('wp_json_encode')) {
	function wp_json_encode($data, $options = 0, $depth = 512) {
		return json_encode($data, $options, $depth);
	}
}

if (!function_exists('current_time')) {
	function current_time($type, $gmt = 0) {
		return gmdate($type);
	}
}

if (!function_exists('error_log')) {
	// Prevent actual error_log during tests unless WP_DEBUG
	function error_log($message, $message_type = 0, $destination = null, $extra_headers = null) {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			\error_log($message, $message_type, $destination, $extra_headers);
		}
	}
}

if (!function_exists('get_option')) {
	function get_option($option, $default = false) {
		global $_test_options;
		return $_test_options[$option] ?? $default;
	}
}

if (!function_exists('update_option')) {
	function update_option($option, $value, $autoload = null) {
		global $_test_options;
		$_test_options[$option] = $value;
		return true;
	}
}

if (!function_exists('add_option')) {
	function add_option($option, $value, $deprecated = '', $autoload = 'yes') {
		global $_test_options;
		if (!isset($_test_options[$option])) {
			$_test_options[$option] = $value;
			return true;
		}
		return false;
	}
}

if (!function_exists('is_user_logged_in')) {
	function is_user_logged_in() {
		return false; // Default to not logged in for tests
	}
}

if (!function_exists('current_user_can')) {
	function current_user_can($capability) {
		return false; // Default to no capabilities for tests
	}
}

if (!function_exists('wp_rand')) {
	function wp_rand($min = 0, $max = 0) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rand_mt_rand -- Test mock implementation of wp_rand
		return mt_rand($min, $max);
	}
}

if (!function_exists('set_transient')) {
	function set_transient($transient, $value, $expiration = 0) {
		global $_test_transients;
		$_test_transients[$transient] = ['value' => $value, 'expiration' => $expiration];
		return true;
	}
}

if (!function_exists('get_transient')) {
	function get_transient($transient) {
		global $_test_transients;
		return $_test_transients[$transient]['value'] ?? false;
	}
}

if (!function_exists('delete_transient')) {
	function delete_transient($transient) {
		global $_test_transients;
		if (isset($_test_transients[$transient])) {
			unset($_test_transients[$transient]);
			return true;
		}
		return false;
	}
}

if (!function_exists('WP_Filesystem')) {
	/**
	 * Mock WP_Filesystem for testing
	 */
	function WP_Filesystem($args = false, $context = false, $allow_relaxed_file_ownership = false) {
		global $wp_filesystem;
		if (!isset($wp_filesystem)) {
			$wp_filesystem = new MockWPFilesystem();
		}
		return true;
	}
}

if (!class_exists('MockWPFilesystem')) {
	/**
	 * Mock WordPress filesystem class for testing
	 */
	class MockWPFilesystem {
		private $files = [];

		public function exists($file) {
			return isset($this->files[$file]);
		}

		public function get_contents($file) {
			return $this->files[$file] ?? false;
		}

		public function put_contents($file, $contents, $mode = false) {
			$this->files[$file] = $contents;
			return strlen($contents);
		}

		public function delete($file, $recursive = false, $type = false) {
			if (isset($this->files[$file])) {
				unset($this->files[$file]);
				return true;
			}
			return false;
		}

		public function mkdir($path, $chmod = false, $chown = false, $chgrp = false) {
			return true;
		}

		public function is_writable($path) {
			return true;
		}

		public function is_dir($path) {
			return false; // For cache directory checks
		}

		public function is_readable($path) {
			return true;
		}

		public function chmod($path, $mode = false, $recursive = false) {
			return true;
		}
	}
}

// Initialize global options array for tests
global $_test_options;
$_test_options = [];

// Initialize global transients array for tests
global $_test_transients;
$_test_transients = [];

// Initialize global for HTTP mocking
global $_mock_http_responses;
$_mock_http_responses = [];

// Mock WordPress HTTP functions for API testing
if (!function_exists('wp_remote_post')) {
	/**
	 * Mock wp_remote_post for testing
	 *
	 * @param string $url Request URL
	 * @param array  $args Request arguments
	 * @return array|\WP_Error Response array or WP_Error on failure
	 */
	function wp_remote_post($url, $args = []) {
		global $_mock_http_responses;
		if (isset($_mock_http_responses['post'])) {
			return $_mock_http_responses['post'];
		}
		return new WP_Error('http_request_failed', 'Request failed');
	}
}

if (!function_exists('wp_remote_request')) {
	/**
	 * Mock wp_remote_request for testing
	 *
	 * @param string $url Request URL
	 * @param array  $args Request arguments
	 * @return array|\WP_Error Response array or WP_Error on failure
	 */
	function wp_remote_request($url, $args = []) {
		global $_mock_http_responses;
		if (isset($_mock_http_responses['request'])) {
			return $_mock_http_responses['request'];
		}
		return new WP_Error('http_request_failed', 'Request failed');
	}
}

if (!function_exists('wp_remote_retrieve_response_code')) {
	/**
	 * Retrieve HTTP response code from response array
	 *
	 * @param array|\WP_Error $response HTTP response
	 * @return int HTTP status code, 0 on error
	 */
	function wp_remote_retrieve_response_code($response) {
		if (is_wp_error($response)) {
			return 0;
		}
		return $response['response']['code'] ?? 0;
	}
}

if (!function_exists('wp_remote_retrieve_body')) {
	/**
	 * Retrieve HTTP response body from response array
	 *
	 * @param array|\WP_Error $response HTTP response
	 * @return string Response body, empty string on error
	 */
	function wp_remote_retrieve_body($response) {
		if (is_wp_error($response)) {
			return '';
		}
		return $response['body'] ?? '';
	}
}

if (!function_exists('is_wp_error')) {
	/**
	 * Check if variable is a WP_Error object
	 *
	 * @param mixed $thing Variable to check
	 * @return bool True if WP_Error, false otherwise
	 */
	function is_wp_error($thing) {
		return $thing instanceof WP_Error;
	}
}

if (!class_exists('WP_Error')) {
	/**
	 * Mock WordPress error class
	 */
	class WP_Error {
		private $code;
		private $message;
		private $data;

		public function __construct($code = '', $message = '', $data = '') {
			$this->code = $code;
			$this->message = $message;
			$this->data = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message($code = '') {
			if (empty($code)) {
				return $this->message;
			}
			return '';
		}

		public function get_error_data($code = '') {
			if (empty($code)) {
				return $this->data;
			}
			return null;
		}
	}
}
