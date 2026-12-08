<?php

declare(strict_types=1);

if (!defined('ABSPATH')) die;

/**
 * Geolocation Service Handler
 *
 * Manages geolocation lookups and data formatting for LogicHop
 *
 * @since      1.0.0
 * @package    LogicHop
 * @subpackage LogicHop/includes/api
 */
class LogicHop_LS_Geolocate {

	/**
	 * API endpoint for geolocation service
	 */
	private const API_ENDPOINT = 'https://geo.logichop.com';

	/**
	 * Request timeout in seconds
	 */
	private const REQUEST_TIMEOUT = 2;

	/**
	 * Default IP address
	 */
	private const DEFAULT_IP = '0.0.0.0';

	/**
	 * Get geolocation data for an IP address
	 *
	 * @param string $ip IP address to lookup
	 * @param string|null $license License key for API access
	 * @return stdClass Geolocation data
	 * @since 1.0.0
	 */
	public static function get(string $ip = self::DEFAULT_IP, ?string $license = null): stdClass {
		// Return default model if no license provided
		if (empty($license)) {
			return self::model();
		}

		// Validate IP address
		if (!filter_var($ip, FILTER_VALIDATE_IP)) {
			$ip = self::DEFAULT_IP;
		}

		try {
			// Initialize default geo model
			$geo = self::model();

			// Build API request URL
			$url = add_query_arg([
				'license' => urlencode($license),
				'ip' => urlencode($ip),
				'action' => 'get'
			], self::API_ENDPOINT . '/geolocation');

			// Make API request
			$response = wp_remote_get($url, [
				'timeout' => self::REQUEST_TIMEOUT
			]);

			// Process response
			if (is_wp_error($response)) {
				self::log_error('API request failed: ' . $response->get_error_message());
				return $geo;
			}

			if (!is_array($response) || empty($response['body'])) {
				self::log_error('Invalid API response received');
				return $geo;
			}

			// Parse location data
			$location = json_decode($response['body'], true);
			if (empty($location)) {
				self::log_error('Failed to parse location data: ' . json_last_error_msg());
				return $geo;
			}

			// Update geo object with location data
			return self::populate_geo_data($geo, $ip, $location);

		} catch (Exception $e) {
			self::log_error('Geolocation error: ' . $e->getMessage());
			return self::model();
		}
	}

	/**
	 * Create default geolocation model
	 *
	 * @return stdClass Default geolocation object
	 * @since 1.0.0
	 */
	public static function model(): stdClass {
		return (object) [
			'IP' => self::DEFAULT_IP,
			'Active' => false,
			'CountryCode' => '',
			'CountryName' => '',
			'RegionCode' => '',
			'RegionName' => '',
			'City' => '',
			'ZIPCode' => '',
			'TimeZone' => '',
			'Latitude' => 0.0,
			'Longitude' => 0.0,
			'MetroCode' => 0
		];
	}

	/**
	 * Populate geolocation object with API response data
	 *
	 * @param stdClass $geo Geolocation object to populate
	 * @param string $ip IP address
	 * @param array $location Location data from API
	 * @return stdClass Updated geolocation object
	 */
	private static function populate_geo_data(stdClass $geo, string $ip, array $location): stdClass {
		$geo->IP = $ip;
		$geo->Active = $location['active'] ?? false;
		$geo->CountryCode = $location['cc'] ?? '';
		$geo->CountryName = $location['cc_name'] ?? '';
		$geo->RegionCode = $location['rg_code'] ?? '';
		$geo->RegionName = $location['rg_name'] ?? '';
		$geo->City = $location['city'] ?? '';
		$geo->ZIPCode = $location['zip'] ?? '';
		$geo->TimeZone = $location['tz'] ?? '';
		$geo->Latitude = (float)($location['lat'] ?? 0.0);
		$geo->Longitude = (float)($location['lon'] ?? 0.0);
		$geo->MetroCode = (int)($location['dma'] ?? 0);

		return $geo;
	}

	/**
	 * Log error message if WP_DEBUG is enabled
	 *
	 * @param string $message Error message
	 */
	private static function log_error(string $message): void {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			error_log("LogicHop Geolocation Error: {$message}");
		}
	}
}
