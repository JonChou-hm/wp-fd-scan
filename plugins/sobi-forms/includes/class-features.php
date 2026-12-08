<?php
/**
 * Legacy feature helpers (SMTP limits, etc.).
 *
 * Capability gating uses Sobiforms_Feature_Flags / sobiforms_has_feature().
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight feature store for optional capabilities.
 */
class Sobiforms_Features {

	/**
	 * Whether a feature slug is enabled.
	 *
	 * @param string $slug Legacy feature key (maps to capability registry).
	 * @return bool
	 */
	public static function is_enabled( $slug ) {
		$slug = sanitize_key( $slug );

		if ( 'smtp_multi' === $slug && function_exists( 'sobiforms_has_feature' ) ) {
			return sobiforms_has_feature( 'multi_smtp' );
		}

		return false;
	}

	/**
	 * Maximum SMTP accounts allowed for the current plan.
	 *
	 * @return int
	 */
	public static function max_smtp_accounts() {
		if ( self::is_enabled( 'smtp_multi' ) ) {
			return PHP_INT_MAX;
		}

		return 1;
	}
}
