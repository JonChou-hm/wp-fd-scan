<?php
/**
 * Central feature capability registry (Free / Pro).
 *
 * Product code must gate on capabilities, not license tiers:
 *   sobiforms_has_feature( 'multi_step' )
 *
 * License SKUs (free, pro, pro_bulk, …) are resolved to capabilities only in the
 * add-on / Freemius layer via the sobiforms_enabled_features filter.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Feature capability registry.
 */
final class Sobiforms_Feature_Flags {

	/**
	 * All known capability keys (stable public API for builder + PHP gates).
	 *
	 * @return string[]
	 */
	public static function known_features() {
		return array(
			'multi_step',
			'conditional_logic',
			'conditional_workflows',
			'brevo',
			'automations',
			'advanced_inbox',
			'multi_smtp',
			'white_label',
			'multisite_ops',
		);
	}

	/**
	 * Capability keys enabled for the current site.
	 *
	 * Add-on hooks `sobiforms_enabled_features` after Freemius license check.
	 * When the filter is not used, a dev-only plan fallback applies (non-production
	 * SOBIFORMS_FORCE_PLAN) — removed once add-on always registers capabilities.
	 *
	 * @return string[]
	 */
	public static function enabled_features() {
		$features = apply_filters( 'sobiforms_enabled_features', null );

		if ( is_array( $features ) ) {
			return self::normalize_feature_list( $features );
		}

		return self::dev_plan_fallback_features();
	}

	/**
	 * Whether a capability is enabled.
	 *
	 * @param string $flag Feature/capability key.
	 * @return bool
	 */
	public static function enabled( $flag ) {
		$flag = sanitize_key( (string) $flag );

		if ( '' === $flag ) {
			return false;
		}

		/**
		 * Override a single capability (rare — prefer sobiforms_enabled_features).
		 *
		 * @param bool|null $enabled Null = use registry list.
		 * @param string    $flag    Capability key.
		 */
		$override = apply_filters( 'sobiforms_feature_enabled', null, $flag );
		if ( null !== $override ) {
			return (bool) $override;
		}

		return in_array( $flag, self::enabled_features(), true );
	}

	/**
	 * Client-safe capability map for wp_localize_script.
	 *
	 * @return array<string, bool>
	 */
	public static function client_flags() {
		$enabled = self::enabled_features();
		$out     = array();

		foreach ( self::known_features() as $flag ) {
			$out[ $flag ] = in_array( $flag, $enabled, true );
		}

		return $out;
	}

	/**
	 * @param array<int, string> $features Raw capability list.
	 * @return string[]
	 */
	private static function normalize_feature_list( $features ) {
		$known = array_flip( self::known_features() );
		$out   = array();

		foreach ( $features as $feature ) {
			$key = sanitize_key( (string) $feature );
			if ( isset( $known[ $key ] ) ) {
				$out[] = $key;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Temporary: map SOBIFORMS_FORCE_PLAN to capabilities in non-production only.
	 * Freemius add-on replaces this in production via sobiforms_enabled_features.
	 *
	 * @return string[]
	 */
	private static function dev_plan_fallback_features() {
		if ( ! class_exists( 'Sobiforms_License' ) ) {
			return array();
		}

		$plan = Sobiforms_License::get_plan();

		if ( in_array( $plan, array( Sobiforms_License::PLAN_PRO, Sobiforms_License::PLAN_BULK ), true ) ) {
			return array(
				'multi_step',
				'conditional_workflows',
				'automations',
				'advanced_inbox',
				'white_label',
				'multisite_ops',
			);
		}

		return array();
	}
}
