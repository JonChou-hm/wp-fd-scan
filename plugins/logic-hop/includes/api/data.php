<?php

declare(strict_types=1);

if (!defined('ABSPATH')) die;

/**
 * Local Storage Data Handler
 *
 * Manages data storage and retrieval for LogicHop local storage
 *
 * @since      1.0.0
 * @package    LogicHop
 * @subpackage LogicHop/includes/api
 */
class LogicHop_LS_Data {

	/**
	 * Database table name
	 */
	private const TABLE_NAME = 'logichop_local_storage';

	/**
	 * Default data retention period
	 */
	private const DEFAULT_RETENTION = '7 DAY';

	/**
	 * Get user data by UID
	 *
	 * @param string $uid User identifier
	 * @param array|object $location Location data to merge
	 * @return object|false User data or false if not found
	 * @since 1.0.0
	 */
	public static function get(string $uid, $location) {
		global $wpdb;

		try {
			$table = self::get_table_name();
			$query = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE UID = %s",
				$uid
			);

			$response = $wpdb->get_row($query);

			if (!$response) {
				return false;
			}

			$data = json_decode($response->Data);
			if (json_last_error() !== JSON_ERROR_NONE) {
				self::log_error('JSON decode error: ' . json_last_error_msg());
				return false;
			}

			$data->Location = $location;
			return $data;

		} catch (Exception $e) {
			self::log_error('Error retrieving data: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Save user data
	 *
	 * @param object $logichop_data Data to save
	 * @return bool Success status
	 * @since 1.0.0
	 */
	public static function save($logichop_data): bool {
		global $wpdb;

		if (!isset($logichop_data->UID)) {
			return false;
		}

		try {
			$table = self::get_table_name();
			$data = self::prepare($logichop_data);

			$result = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (UID, Data, Updated, Created)
					 VALUES (%s, %s, NOW(), NOW())
					 ON DUPLICATE KEY UPDATE Data = %s, Updated = NOW()",
					$logichop_data->UID,
					$data,
					$data
				)
			);

			return $result !== false;

		} catch (Exception $e) {
			self::log_error('Error saving data: ' . $e->getMessage());
			return false;
		}
	}

	/**
	 * Prepare data for storage
	 *
	 * @param object $logichop_data Raw data
	 * @return string JSON encoded data
	 * @since 1.0.0
	 */
	private static function prepare($logichop_data): string {
		$data = new stdClass();

		// Core data
		$data->Source = $logichop_data->Source;
		$data->TotalVisits = $logichop_data->TotalVisits;
		$data->LandingPage = $logichop_data->LandingPage;
		$data->LeadScore = $logichop_data->LeadScore;
		$data->Pages = $logichop_data->Pages;
		$data->Goals = $logichop_data->Goals;
		$data->category = $logichop_data->Categories;
		$data->tag = $logichop_data->Tags;

		// Timestamp data
		if (isset($logichop_data->Timestamp)) {
			$data->FirstDate = $logichop_data->Timestamp->FirstDate ?? null;
			$data->LastDate = $logichop_data->Timestamp->LastDate ?? null;
		}

		// Integration data
		self::add_integration_data($data, $logichop_data);

		// WooCommerce data
		self::add_woocommerce_data($data, $logichop_data);

		// Gravity Forms data
		self::add_gravity_forms_data($data, $logichop_data);

		return wp_json_encode($data) ?: '{}';
	}

	/**
	 * Add integration-specific data
	 *
	 * @param object $data Target data object
	 * @param object $source Source data object
	 */
	private static function add_integration_data(object $data, object $source): void {
		$integrations = [
			'DripID' => 'drip',
			'ConvertKitID' => 'convertkit'
		];

		foreach ($integrations as $sourceKey => $targetKey) {
			if (isset($source->$sourceKey)) {
				$data->$targetKey = $source->$sourceKey;
			}
		}
	}

	/**
	 * Add WooCommerce data
	 *
	 * @param object $data Target data object
	 * @param object $source Source data object
	 */
	private static function add_woocommerce_data(object $data, object $source): void {
		if (isset($source->WooCommerce)) {
			$wc = $source->WooCommerce;
			$data->wc_product = $wc->Products ?? null;
			$data->wc_category = $wc->Categories ?? null;
			$data->wc_tag = $wc->Tags ?? null;
		}
	}

	/**
	 * Add Gravity Forms data
	 *
	 * @param object $data Target data object
	 * @param object $source Source data object
	 */
	private static function add_gravity_forms_data(object $data, object $source): void {
		if (isset($source->GravityForms)) {
			$data->gf_form = array_reduce(
				array_keys($source->GravityForms),
				function($carry, $key) use ($source) {
					$carry["{$key}:{$source->GravityForms->$key}"] = 1;
					return $carry;
				},
				[]
			);
		}
	}

	/**
	 * Delete expired data
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function delete(): void {
		global $wpdb;

		try {
			$table = self::get_table_name();
			$interval = self::get_retention_period();

			$wpdb->query($wpdb->prepare(
				"DELETE FROM {$table} WHERE Updated < DATE_SUB(NOW(), INTERVAL %s)",
				$interval
			));

		} catch (Exception $e) {
			self::log_error('Error deleting expired data: ' . $e->getMessage());
		}
	}

	/**
	 * Get the full table name with prefix
	 *
	 * @return string Table name
	 */
	private static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	/**
	 * Get data retention period from settings
	 *
	 * @return string Retention period
	 */
	private static function get_retention_period(): string {
		$options = get_option('logichop-settings', []);
		return $options['logichop_local_storage_delete'] ?? self::DEFAULT_RETENTION;
	}

	/**
	 * Log error message if WP_DEBUG is enabled
	 *
	 * @param string $message Error message
	 */
	private static function log_error(string $message): void {
		if (defined('WP_DEBUG') && WP_DEBUG) {
			error_log("LogicHop Data Error: {$message}");
		}
	}
}
