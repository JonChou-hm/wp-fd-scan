<?php

declare(strict_types=1);

if (!defined('ABSPATH')) die;

/**
 * Validation Handler
 *
 * Manages LogicHop validation and addon configuration
 *
 * @since      1.0.0
 * @package    LogicHop
 * @subpackage LogicHop/includes/api
 */
class LogicHop_LS_Validate {

	/**
	 * Supported addon modules
	 */
	private const SUPPORTED_ADDONS = [
		'gravity-forms',
		'google-analytics',
		'facebook-pixel',
		'woocommerce',
		'convertkit',
		'drip',
		'hubspot',
		'jabmo'
	];

	/**
	 * Get validation response
	 *
	 * @param array $data Input data for validation
	 * @return stdClass Validation response
	 * @since 1.0.0
	 */
	public static function get(array $data): stdClass {
		try {
			return self::build_validation_response($data);
		} catch (Exception $e) {
			self::log_error('Validation error: ' . $e->getMessage());
			return self::get_default_response();
		}
	}

	/**
	 * Build validation response
	 *
	 * @param array $data Input data
	 * @return stdClass Complete validation response
	 */
	private static function build_validation_response(array $data): stdClass {
		$response = new stdClass();
		$response->Client = true;
		$response->AddOns = wp_json_encode(self::SUPPORTED_ADDONS);
		$response->Conditions = self::get_conditions($data);

		return $response;
	}
    private static function get_conditions(array $data): string {
        try {
            require_once('conditions.php');

            // Check if $logic is defined by the included file.
            if (!isset($logic)) {
                self::log_error('Variable $logic is not defined in conditions.php');
                return '';
            }
            if (empty($logic) || !is_array($logic)) {
                self::log_error('Conditions logic array not found or invalid');
                return '';
            }

            // Initialize $conditions.
            $conditions = [];
            //self::log_error('Initial $conditions: ' . print_r($conditions, true));

            // Add default conditions if available.
            if (!empty($logic['default'])) {
                $default = self::normalize_condition_string($logic['default']);
                $conditions[] = $default;
            } else {
                self::log_error('No default condition found in $logic.');
            }

            // Add addon-specific conditions if provided.
            if (!empty($data['addons'])) {
                $addon_conditions = self::get_addon_conditions($data['addons'], $logic);
                $conditions = array_merge($conditions, $addon_conditions);
            } else {
                self::log_error('No addon conditions found in $data.');
            }
            $final_conditions = empty($conditions) ? '' : sprintf('{%s}', implode(',', $conditions));
            return $final_conditions;
        } catch (Exception $e) {
            self::log_error('Error processing conditions: ' . $e->getMessage());
            return '';
        }
    }

	/**
	 * Get conditions for condition builder
	 *
	 * @param array $data Input data
	 * @return string JSON encoded conditions
	 */
	private static function get_conditionsX(array $data): string {
		try {
			require_once('conditions.php');

			if (empty($logic) || !is_array($logic)) {
				self::log_error('Conditions logic array not found or invalid');
				return '';
			}

			$conditions = [];

			// Add default conditions if available
			if (!empty($logic['default'])) {
				$conditions[] = self::normalize_condition_string($logic['default']);
			}

			// Add addon-specific conditions
			if (!empty($data['addons'])) {
				$conditions = array_merge(
					$conditions,
					self::get_addon_conditions($data['addons'], $logic)
				);
			}

			return empty($conditions) ? '' : sprintf('{%s}', implode(',', $conditions));

		} catch (Exception $e) {
			self::log_error('Error processing conditions: ' . $e->getMessage());
			return '';
		}
	}

	/**
	 * Get addon-specific conditions
	 *
	 * @param string $installed_addons Comma-separated list of installed addons
	 * @param array $logic Conditions logic array
	 * @return array Array of normalized condition strings
	 */
	private static function get_addon_conditions(string $installed_addons, array $logic): array {
		$conditions = [];
		$installed = array_intersect(
			explode(',', $installed_addons),
			self::SUPPORTED_ADDONS
		);

		foreach ($installed as $addon) {
			if (isset($logic[$addon])) {
				$conditions[] = self::normalize_condition_string($logic[$addon]);
			}
		}

		return $conditions;
	}

	/**
	 * Normalize condition string by removing excess whitespace
	 *
	 * @param string $condition Raw condition string
	 * @return string Normalized condition string
	 */
	private static function normalize_condition_string(string $condition): string {
		return trim(preg_replace('/\s+/S', ' ', $condition));
	}

	/**
	 * Get default response object
	 *
	 * @return stdClass Default response
	 */
	private static function get_default_response(): stdClass {
		$response = new stdClass();
		$response->Client = true;
		$response->AddOns = wp_json_encode([]);
		$response->Conditions = '';
		return $response;
	}

	/**
	 * Log error message if WP_DEBUG is enabled
	 *
	 * @param string $message Error message
	 */
    private static function log_error(string $message): void {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // Start output buffering

            // Log the error message along with the stack trace
            error_log("****: {$message}");
        }
    }

}
