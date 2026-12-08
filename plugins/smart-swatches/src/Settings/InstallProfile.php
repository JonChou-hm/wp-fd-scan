<?php
/**
 * Fresh install or upgraded store? Decides which defaults apply (docs/redevelopment/PLAN.md §7.2).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Install profile detection.
 */
final class InstallProfile {

	const FRESH    = 'fresh';
	const UPGRADED = 'upgraded';

	/**
	 * The stored profile, or a live detection when the migrator has not run yet.
	 *
	 * @return string
	 */
	public static function current() {
		$meta = get_option( Schema::META_OPTION );
		if ( is_array( $meta ) && isset( $meta['profile'] ) && in_array( $meta['profile'], array( self::FRESH, self::UPGRADED ), true ) ) {
			return $meta['profile'];
		}
		return self::detect();
	}

	/**
	 * Upgraded when any Smart Swatches data (Pro 1.x or Free, any version) is already stored.
	 *
	 * Must run before 1.x's DBUpdates, which writes a version option on every install.
	 *
	 * @return string
	 */
	public static function detect() {
		global $wpdb;

		foreach ( array( Schema::LEGACY_OPTION, 'ssp_settings' ) as $option ) {
			$value = get_option( $option );
			if ( ! empty( $value ) ) {
				return self::UPGRADED;
			}
		}
		// Pro 2.0+ stamps its own version on a new install too (1.x's DBUpdates): only a 1.x one counts.
		$pro_version = get_option( 'smart_swatches_pro_version' );
		if ( false !== $pro_version && version_compare( (string) $pro_version, '2.0.0', '<' ) ) {
			return self::UPGRADED;
		}
		if ( false !== get_option( 'smart_swatches_version' ) ) {
			return self::UPGRADED;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		// Empty values do not count: 1.x saved an empty array for attributes created through REST/CLI.
		$attribute_option = $wpdb->get_var(
			"SELECT option_id FROM {$wpdb->options}
			WHERE ( option_name LIKE 'smart\\_swatches\\_smart\\_swatches\\_attr\\_%' OR option_name LIKE 'smart\\_swatches\\_attr\\_%' )
			AND option_value NOT IN ( '', 'a:0:{}' )
			LIMIT 1"
		);
		$term_meta        = $wpdb->get_var( "SELECT meta_id FROM {$wpdb->termmeta} WHERE meta_key LIKE 'ssp\\_attribute\\_options\\_%' LIMIT 1" );
		// phpcs:enable

		return ( $attribute_option || $term_meta ) ? self::UPGRADED : self::FRESH;
	}
}
