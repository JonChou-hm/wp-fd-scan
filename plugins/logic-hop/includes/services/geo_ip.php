<?php

declare(strict_types=1);

if (!defined('ABSPATH')) die;

/**
 * Geolocation from IP Address.
 *
 * @since      1.1.0
 * @package    LogicHop
 * @subpackage LogicHop/includes/services
 */
final class LogicHop_Geo_IP {

	/**
	 * EU country codes
	 */
	private const EU_COUNTRIES = [
		'AT', 'BE', 'HR', 'BG', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 
		'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 
		'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB'
	];

	/**
	 * GDPR country codes (includes EU plus overseas territories)
	 */
	private const GDPR_COUNTRIES = [
		'AT', 'BE', 'HR', 'BG', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
		'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL',
		'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB', 'GP', 'GF',
		'MQ', 'YT', 'RE', 'MF'
	];

	/**
	 * API field mappings
	 */
	private const FIELD_MAPPINGS = [
		'IP' => 'IP',
		'CountryCode' => 'CountryCode',
		'CountryName' => 'CountryName',
		'RegionCode' => 'RegionCode',
		'RegionName' => 'RegionName',
		'City' => 'City',
		'ZIPCode' => 'ZIPCode',
		'TimeZone' => 'TimeZone',
		'Latitude' => 'Latitude',
		'Longitude' => 'Longitude',
		'MetroCode' => 'MetroCode'
	];

	/**
	 * Core functionality & logic class
	 */
	private LogicHop_Core $logic;

	/**
	 * Initialize the class.
	 */
	public function __construct(LogicHop_Core $logic) {
		$this->logic = $logic;
	}

	/**
	 * Retrieve Geolocation Data
	 *
	 * @param string $ip IP Address
	 * @return object Geolocation object
	 */
	public function geolocate(string $ip = '0.0.0.0'): object {
		try {
			$response = $this->logic->api_post('geolocate', ['ip' => $ip]);
			
			if (empty($response['geolocation'])) {
				throw new RuntimeException('Invalid geolocation response');
			}

			return $this->populate_geo_data(
				$this->create_geo_object(),
				$response['geolocation']
			);
		} catch (Throwable $e) {
			// Log error if WP_DEBUG is enabled
			if (defined('WP_DEBUG') && WP_DEBUG) {
				error_log(sprintf('LogicHop Geolocation Error: %s', $e->getMessage()));
			}
			return $this->create_geo_object();
		}
	}

	/**
	 * Create base geolocation object with default values
	 */
	public function create_geo_object(): stdClass {
		return (object) [
			'Active' => false,
			'IP' => '0.0.0.0',
			'CountryCode' => '',
			'CountryName' => '',
			'RegionCode' => '',
			'RegionName' => '',
			'City' => '',
			'ZIPCode' => '',
			'TimeZone' => '',
			'Latitude' => 0.0,
			'Longitude' => 0.0,
			'MetroCode' => 0,
			'EU' => false,
			'GDPR' => false
		];
	}

	/**
	 * Populate geolocation object with API response data
	 *
	 * @throws InvalidArgumentException If required fields are missing
	 */
	private function populate_geo_data(stdClass $geo, array $data): stdClass {
		// Validate required fields
		if (!isset($data['CountryCode'])) {
			throw new InvalidArgumentException('Missing required field: CountryCode');
		}

		$geo->Active = true;

		// Map API fields to object properties
		foreach (self::FIELD_MAPPINGS as $apiKey => $objectKey) {
			$geo->$objectKey = $data[$apiKey] ?? $geo->$objectKey;
		}

		// Set EU and GDPR status based on country code
		$countryCode = $data['CountryCode'];
		$geo->EU = $this->is_EU($countryCode);
		$geo->GDPR = $this->is_GDPR($countryCode);

		return $geo;
	}

	/**
	 * Check if country is part of the EU
	 */
	public function is_EU(string $country_code): bool {
		return in_array(strtoupper($country_code), self::EU_COUNTRIES, true);
	}

	/**
	 * Check if country is subject to GDPR
	 */
	public function is_GDPR(string $country_code): bool {
		return in_array(strtoupper($country_code), self::GDPR_COUNTRIES, true);
	}

	/**
	 * Get list of EU countries
	 *
	 * @return array<string>
	 */
	public function get_EU_countries(): array {
		return self::EU_COUNTRIES;
	}

	/**
	 * Get list of GDPR countries
	 *
	 * @return array<string>
	 */
	public function get_GDPR_countries(): array {
		return self::GDPR_COUNTRIES;
	}
}
