<?php

namespace Rma\Cache;

use Exception;
use Rma\Interfaces\CacheInterface;
use Rma\Options\RmaOptions;


/**
 * File-based caching system for RateMyAgent API responses
 *
 * IMPORTANT: Cache is automatically cleared on every plugin update.
 * This ensures compatibility and prevents stale/corrupted data issues.
 * The cache version is tied to RMA_PLUGIN_VERSION.
 *
 * TODO: Consider breaking into three services: Cache, CacheLocal, CacheMemory
 *
 * @package Rma\Cache
 */
class Cache implements CacheInterface
{
	private static $instance;

	private string $cachepath = 'data/';
	private string $_cachename = 'rma-tools';
	private string $_extension = '.json';

	/**
	 * In-memory version of the cache to prevent multiple file opens
	 *
	 * @var array
	 */
	private $cache;
	private $wp_filesystem;

	public ?bool $hasPermission = null;

	private array $debug = [
		'instantiations' => 0,
		'requests'       => 0,
		'misses'         => 0,
	];

	public static function get_instance(): Cache
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}

		self::$instance->increment_instantiations();

		return self::$instance;
	}

	public function __construct()
	{
		if (! function_exists('WP_Filesystem')) {
			require_once \ABSPATH . 'wp-admin/includes/file.php';
		}
		\WP_Filesystem();

		global $wp_filesystem;
		$this->wp_filesystem = $wp_filesystem;

		// Clear cache on plugin version change (ensures compatibility after updates)
		$cached_plugin_version = get_option('rma_cache_plugin_version', '0.0.0');
		if (version_compare($cached_plugin_version, RMA_PLUGIN_VERSION, '<')) {
			if (defined('WP_DEBUG') && WP_DEBUG) {
				error_log('[RMA Plugin] Clearing cache due to plugin upgrade: ' . $cached_plugin_version . ' -> ' . RMA_PLUGIN_VERSION);
			}
			$this->clear();
			update_option('rma_cache_plugin_version', RMA_PLUGIN_VERSION);

			// Set a transient to show admin notice (optional)
			set_transient('rma_cache_cleared_notice', true, 30);
		}
	}

	public function store($key, $data, $expiration = null): void
	{
		$options = RmaOptions::get_options();
		$expire  = $expiration === null ? $options->cache_duration : $expiration;

		if ($expiration === 0) {
			return;
		}

		$storeData = array(
			'time'   => time(),
			'expire' => $expire,
			'data'   => json_encode($data)
		);

		$dataArray = $this->load_cache();

		if (is_array($dataArray)) {
			$dataArray[$key] = $storeData;
		} else {
			$dataArray = [$key => $storeData];
		}

		$this->save_cache($dataArray);
	}

	public function retrieve($key)
	{
		$cachedData = $this->load_cache();
		$type       = 'data';

		$this->increment_requests();

		// ensure that it is an array
		if ($cachedData instanceof \stdClass) {
			$cachedData = (array) $cachedData;
		}

		if (! isset($cachedData[$key])) {
			return null;
		}

		$hit = (array) $cachedData[$key];

		if (! $this->check_expiry($hit['time'], $hit['expire']) || ! isset($hit[$type])) {
			$this->increment_misses();

			return null;
		}

		// Decode cached data
		$decoded = json_decode($hit[$type]);

		// If json_decode failed, try to handle old serialized data
		if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
			// Log the error for debugging
			if (defined('WP_DEBUG') && WP_DEBUG) {
				error_log('[RMA Cache] JSON decode error for key: ' . $key . ' - ' . json_last_error_msg());
			}

			// Try to detect old serialized data and clear this key
			if (strpos($hit[$type], 'a:') === 0 || strpos($hit[$type], 'O:') === 0 || strpos($hit[$type], 's:') === 0) {
				// This looks like serialized data - delete it
				$this->delete($key);
				return null;
			}

			// Unknown format - return null
			return null;
		}

		// Ensure arrays are converted to objects for backward compatibility
		return $this->ensure_objects($decoded);
	}

	/**
	 * Recursively convert arrays to objects for backward compatibility
	 *
	 * Handles data from both serialize() and json_encode() formats.
	 * Converts associative arrays to objects, keeps indexed arrays as arrays.
	 * Includes recursion depth limiting to prevent stack overflow.
	 *
	 * @param mixed $data  Data to convert
	 * @param int   $depth Current recursion depth (internal use)
	 * @return mixed Data with arrays converted to objects where appropriate
	 * @throws \Exception If maximum recursion depth is exceeded.
	 * @since 1.0.0
	 */
	private function ensure_objects($data, int $depth = 0)
	{
		// Maximum recursion depth to prevent stack overflow
		// 100 levels should be more than sufficient for any legitimate data structure
		$max_depth = 100;

		if ($depth > $max_depth) {
			$error_msg = sprintf(
				'Cache recursion depth limit exceeded (max: %d). Data structure is too deeply nested.',
				$max_depth
			);

			// Log the error for debugging
			if (defined('WP_DEBUG') && WP_DEBUG) {
				error_log('[RMA Cache] ' . $error_msg);
			}

			// Return the data as-is rather than throwing exception to avoid breaking the site
			// This is a defensive approach - we log the error but continue
			return $data;
		}

		// Already an object - return as is
		if (is_object($data)) {
			return $data;
		}

		// Not an array - return as is (string, number, bool, null)
		if (!is_array($data)) {
			return $data;
		}

		// Empty array - return as is
		if (empty($data)) {
			return $data;
		}

		// Check if this is an indexed array (numeric keys starting at 0)
		$keys = array_keys($data);
		$is_indexed = ($keys === range(0, count($data) - 1));

		if ($is_indexed) {
			// This is a list/array - keep as array but recursively process elements
			return array_map(
				function ($item) use ($depth) {
					return $this->ensure_objects($item, $depth + 1);
				},
				$data
			);
		} else {
			// This is an associative array - convert to object
			$obj = new \stdClass();
			foreach ($data as $key => $value) {
				$obj->$key = $this->ensure_objects($value, $depth + 1);
			}
			return $obj;
		}
	}

	public function retrieve_or_fail($key)
	{
		$hit = $this->retrieve($key);

		if ($hit) {
			return $hit;
		}

		throw new Exception(esc_html($key));
	}

	public function retrieve_all($meta = false)
	{
		$cachedData = $this->load_cache();
		if ($meta === true) {
			return $cachedData;
		}
		$results = [];
		if ($cachedData) {
			foreach ($cachedData as $k => $v) {
				$decoded = json_decode($v['data']);
				$results[$k] = $this->ensure_objects($decoded);
			}
		}

		return $results;
	}

	public function delete($key)
	{
		$cacheData = $this->load_cache();
		if (is_array($cacheData)) {
			if (isset($cacheData[$key])) {
				unset($cacheData[$key]);
				$this->save_cache($cacheData);
			} else {
				throw new Exception(esc_attr("Error: erase() - Key '{$key}' not found."));
			}
		}

		return $this;
	}

	public function delete_expired()
	{
		$cacheData = $this->load_cache();
		if (is_array($cacheData)) {
			$counter = 0;
			foreach ($cacheData as $key => $entry) {
				if ($this->check_expiry($entry['time'], $entry['expire'])) {
					unset($cacheData[$key]);
					$counter++;
				}
			}
			if ($counter > 0) {
				$this->save_cache($cacheData);
			}

			return $counter;
		}
	}


	public function clear(): void
	{
		$cacheDir = $this->get_cache_folder();
		if ($this->wp_filesystem->exists($cacheDir)) {
			$this->wp_filesystem->delete($cacheDir);
			$this->cache = null;
		}
	}

	public function get_debug_information()
	{
		return $this->debug;
	}


	public function get_cache_path()
	{
		return dirname(__FILE__) . '/' . $this->cachepath;
	}

	public function increment_instantiations()
	{
		$this->increment_debug('instantiations');
	}

	public function generate_key(array $fragments): string
	{

		return implode(':', $fragments);
	}

	private function load_cache()
	{
		if ($this->cache) {
			return $this->cache;
		}

		$cacheDir = $this->get_cache_folder();

		if ($this->wp_filesystem->exists($cacheDir)) {
			$this->cache = json_decode($this->wp_filesystem->get_contents($cacheDir));
			return $this->cache;
		}

		return false;
	}

	private function save_cache($dataArray)
	{
		if ($this->check_folder_permissions()) {
			$this->cache = $dataArray;
			$cacheData   = json_encode($dataArray);
			$this->wp_filesystem->put_contents($this->get_cache_folder(), $cacheData, FS_CHMOD_FILE);
		}
	}

	private function get_cache_folder()
	{
		if ($this->check_folder_permissions()) {
			$filename = $this->_cachename;
			$filename = preg_replace('/[^0-9a-z\.\_\-]/i', '', strtolower($filename));

			return $this->get_cache_path() . sha1($filename) . $this->_extension;
		}
	}

	private function check_expiry($timestamp, $expiration)
	{
		if ($expiration === 0) {
			return false;
		}

		$timeDiff = time() - $timestamp;

		return ! ($timeDiff > $expiration);
	}

	public function check_folder_permissions()
	{
		if ($this->hasPermission !== null) {
			return $this->hasPermission;
		}
		$cacheDir = $this->get_cache_path();
		try {

			if (! $this->wp_filesystem->is_writable(dirname(__FILE__))) {
				throw new Exception('Parent directory is not writable: ' . $cacheDir);
			}

			if (! $this->wp_filesystem->is_dir($cacheDir)) {
				$this->wp_filesystem->mkdir($cacheDir, 0775, true);
			}

			if (! $this->wp_filesystem->is_writable($cacheDir)) {
				throw new Exception('Cache directory is not writable: ' . $cacheDir);
			}

			if (! $this->wp_filesystem->is_readable($cacheDir)) {
				if (! $this->wp_filesystem->chmod($cacheDir, 0775)) {
					throw new Exception('Cache directory is not readable: ' . $cacheDir);
				}
			}
			$this->hasPermission = true;
		} catch (Exception $e) {
			$this->hasPermission = false;
		}


		return $this->hasPermission;
	}

	private function increment_requests()
	{
		$this->increment_debug('requests');
	}

	private function increment_misses()
	{
		$this->increment_debug('misses');
	}

	private function increment_debug($key)
	{
		$debug         = $this->debug;
		$debug[$key]   = $debug[$key] + 1;
		$this->debug   = $debug;
	}
}
