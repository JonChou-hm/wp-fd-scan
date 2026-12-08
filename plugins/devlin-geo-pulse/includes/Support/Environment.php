<?php
/**
 * Runtime environment helpers.
 *
 * @package DevlinGeoPulse\Support
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Support;

defined( 'ABSPATH' ) || exit;

final class Environment {

	/**
	 * Determine whether preview traffic controls should be available.
	 */
	public static function is_simulation_enabled(): bool {
		$is_enabled = true;

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters whether preview traffic tools are enabled.
			 *
			 * @param bool $is_enabled Whether preview traffic tools are enabled.
			 */
			return (bool) apply_filters( 'devlin_geo_pulse_enable_simulation', $is_enabled );
		}

		return $is_enabled;
	}
}
