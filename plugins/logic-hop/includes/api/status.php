<?php

declare(strict_types=1);

if (!defined('ABSPATH')) die;

/**
 * Status Handler
 *
 * Manages LogicHop service status checks and reporting
 *
 * @since      1.0.0
 * @package    LogicHop
 * @subpackage LogicHop/includes/api
 */
class LogicHop_LS_Status {

	/**
	 * Default status values
	 */
	private const DEFAULT_STATUS = [
		'active' => true,
		'version' => LOGICHOP_VERSION,
		'php_version' => PHP_VERSION,
		'wp_version' => '',  // Will be populated dynamically
		'debug_mode' => false
	];

	/**
	 * Get service status information
	 *
	 * @return stdClass Status information
	 * @since 1.0.0
	 */
	public static function get(): stdClass {
		try {
			return self::build_status_response();
		} catch (Exception $e) {
			self::log_error('Error getting status: ' . $e->getMessage());
			return self::get_default_response();
		}
	}

	/**
	 * Build complete status response
	 *
	 * @return stdClass Status response object
	 */
	private static function build_status_response(): stdClass {
		global $wp_version;

		$response = new stdClass();
		$response->Client = new stdClass();
		
		// Set basic status
		$response->Client->Active = true;
		
		// Add extended status information
		$response->Client->Status = (object) array_merge(
			self::DEFAULT_STATUS,
			[
				'wp_version' => $wp_version,
				'debug_mode' => (defined('WP_DEBUG') && WP_DEBUG),
				'timestamp' => current_time('mysql'),
				'timezone' => wp_timezone_string(),
				'site_url' => get_site_url(),
				'is_multisite' => is_multisite()
			]
		);

		// Add system information
		$response->Client->System = self::get_system_info();

		return $response;
	}

	/**
	 * Get system information
	 *
	 * @return stdClass System information
	 */
	private static function get_system_info(): stdClass {
		return (object) [
			'php_extensions' => get_loaded_extensions(),
			'max_execution_time' => ini_get('max_execution_time'),
			'memory_limit' => ini_get('memory_limit'),
			'post_max_size' => ini_get('post_max_size'),
			'upload_max_filesize' => ini_get('upload_max_filesize'),
			'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? '',
			'mysql_version' => self::get_mysql_version()
		];
	}

	/**
	 * Get MySQL version safely
	 *
	 * @return string MySQL version or 'unknown'
	 */
	private static function get_mysql_version(): string {
		global $wpdb;
		
		try {
			return $wpdb->get_var("SELECT VERSION()") ?? 'unknown';
		} catch (Exception $e) {
			self::log_error('Error getting MySQL version: ' . $e->getMessage());
			return 'unknown';
		}
	}

	/**
	 * Get default response object
	 *
	 * @return stdClass Default response
	 */
	private static function get_default_response(): stdClass {
		$response = new stdClass();
		$response->Client = new stdClass();
		$response->Client->Active = true;
		return $response;
	}

	/**
	 * Log error message if WP_DEBUG is enabled
	 *
	 * @param string $message Error message
	 */
	private static function log_error(string $message): void {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			error_log("LogicHop Status Error: {$message}");
		}
	}
}
