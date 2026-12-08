<?php
/**
 * Agency white-labeling — when the configured API key belongs to an active Agency
 * plan, the dashboard widget and settings page show the agency's own name and logo
 * instead of "Qalyze", matching the white-label PDF reports already sold with that plan.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Branding {

	/**
	 * Persists (or clears) agency branding based on a verify_key() response.
	 *
	 * @param array|WP_Error $verify Response from Qalyze_Api::verify_key().
	 * @return void
	 */
	public static function save_from_verify( $verify ) {
		$is_agency = is_array( $verify ) && ! empty( $verify['valid'] ) && 'agency' === ( $verify['type'] ?? '' );

		if ( ! $is_agency || empty( $verify['agencyName'] ) ) {
			delete_option( 'qalyze_agency_branding' );
			return;
		}

		update_option(
			'qalyze_agency_branding',
			array(
				'name'  => sanitize_text_field( $verify['agencyName'] ),
				'logo'  => ! empty( $verify['agencyLogoUrl'] ) ? esc_url_raw( $verify['agencyLogoUrl'] ) : '',
				'color' => ! empty( $verify['agencyBrandColor'] ) ? sanitize_hex_color( $verify['agencyBrandColor'] ) : '',
			)
		);
	}

	/**
	 * Returns the stored agency branding, or null if none is active (free tier, a
	 * Monitoring-only key, or an agency key without a name on file).
	 *
	 * @return array{name:string,logo:string,color:string}|null
	 */
	public static function get() {
		$branding = get_option( 'qalyze_agency_branding', null );
		return ( is_array( $branding ) && ! empty( $branding['name'] ) ) ? $branding : null;
	}

	/**
	 * The name to display in place of "Qalyze" — the agency's name if white-labeled,
	 * otherwise "Qalyze" itself.
	 *
	 * @return string
	 */
	public static function display_name() {
		$branding = self::get();
		return $branding ? $branding['name'] : 'Qalyze';
	}

	/**
	 * The logo URL to display — the agency's own logo if white-labeled and one is on
	 * file, otherwise the plugin's bundled Qalyze logo.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$branding = self::get();
		if ( $branding && ! empty( $branding['logo'] ) ) {
			return $branding['logo'];
		}
		return QALYZE_SCANNER_PLUGIN_URL . 'assets/logo.png';
	}
}
