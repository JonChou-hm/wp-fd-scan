<?php
/**
 * License slug helpers (admin/support only). Product code gates on capabilities
 * via Sobiforms_Feature_Flags / sobiforms_has_feature().
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * License helper for Sobi Forms.
 */
final class Sobiforms_License {

	const PLAN_FREE = 'free';
	const PLAN_PRO  = 'pro';
	const PLAN_BULK = 'pro_bulk';

	/**
	 * Get the current license plan.
	 *
	 * NOTE: For now this always returns 'free', optionally overridden
	 * in non-production environments via SOBIFORMS_FORCE_PLAN.
	 *
	 * @return string One of 'free', 'pro', 'pro_bulk'.
	 */
	public static function get_plan() {
		$plan = self::PLAN_FREE;

		// Local override for development / staging environments only.
		if ( defined( 'SOBIFORMS_FORCE_PLAN' ) ) {
			$env = function_exists( 'wp_get_environment_type' )
				? wp_get_environment_type()
				: ( defined( 'WP_ENV' ) ? WP_ENV : 'production' );

			if ( 'production' !== $env ) {
				$forced = sanitize_key( (string) SOBIFORMS_FORCE_PLAN );
				if ( in_array( $forced, array( self::PLAN_FREE, self::PLAN_PRO, self::PLAN_BULK ), true ) ) {
					$plan = $forced;
				}
			}
		}

		/**
		 * Filter the resolved license plan.
		 *
		 * This exists mainly to make it easier to stub / override the plan
		 * in tests or local tooling. Freemius integration will hook here later.
		 *
		 * @param string $plan Current plan slug.
		 */
		return apply_filters( 'sobiforms_license_plan', $plan );
	}

	/**
	 * Whether the current plan is at least the given plan.
	 *
	 * Ordering is: free < pro ≤ pro_bulk.
	 *
	 * @param string $minimum_plan Minimum required plan.
	 * @return bool True when current plan is >= $minimum_plan.
	 */
	public static function is_at_least( $minimum_plan ) {
		$order = array(
			self::PLAN_FREE => 0,
			self::PLAN_PRO  => 1,
			self::PLAN_BULK => 2,
		);

		$current = self::get_plan();
		$minimum = sanitize_key( (string) $minimum_plan );

		if ( ! isset( $order[ $current ], $order[ $minimum ] ) ) {
			return false;
		}

		return $order[ $current ] >= $order[ $minimum ];
	}

	/**
	 * Whether a named feature flag is enabled for the current plan.
	 *
	 * This is a thin wrapper around the central feature flags registry.
	 * The registry will be introduced in a later PR.
	 *
	 * @param string $feature Feature flag key.
	 * @return bool
	 */
	public static function has_feature( $feature ) {
		if ( ! class_exists( 'Sobiforms_Feature_Flags' ) ) {
			return false;
		}

		return (bool) Sobiforms_Feature_Flags::enabled( $feature );
	}
}

/**
 * Helper: get the current license identifier (admin / support / Freemius only).
 *
 * Do not use in product code for gating — use sobiforms_has_feature() instead.
 *
 * @return string License slug (e.g. free, pro, pro_bulk).
 */
function sobiforms_current_license() {
	return Sobiforms_License::get_plan();
}

/**
 * Helper: get the current license plan.
 *
 * @deprecated Prefer sobiforms_current_license() for admin UI; sobiforms_has_feature() for gates.
 * @return string
 */
function sobiforms_license_plan() {
	return sobiforms_current_license();
}

/**
 * Helper: check if current plan is at least the given plan.
 *
 * @deprecated Do not use in product code — gate with sobiforms_has_feature( $capability ).
 * @param string $plan Minimum required plan.
 * @return bool
 */
function sobiforms_is_at_least( $plan ) {
	return Sobiforms_License::is_at_least( $plan );
}

/**
 * Helper: backward-compatible alias for \"is paid\".
 *
 * @deprecated Do not use in product code — gate with sobiforms_has_feature( $capability ).
 * @return bool
 */
function sobiforms_is_pro() {
	return Sobiforms_License::is_at_least( Sobiforms_License::PLAN_PRO );
}

/**
 * Helper: check if a capability is enabled.
 *
 * Primary gating API for PHP and the pattern mirrored in JS (features.multi_step).
 *
 * @param string $feature Capability key (e.g. multi_step, advanced_webhooks).
 * @return bool
 */
function sobiforms_has_feature( $feature ) {
	return Sobiforms_License::has_feature( $feature );
}
