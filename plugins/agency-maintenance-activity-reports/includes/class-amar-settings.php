<?php
/**
 * Plugin settings.
 *
 * @package Agency_Maintenance_Activity_Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes plugin options.
 */
class AMAR_Settings {

	const OPTION_KEY = 'amar_settings';

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'agency_name'          => get_bloginfo( 'name' ),
			'agency_logo_url'      => '',
			'brand_color'          => '#2271b1',
			'report_intro'         => __( 'This report summarizes the maintenance work completed on your website during the selected period.', 'agency-maintenance-activity-reports' ),
			'report_footer'        => __( 'Thank you for trusting us with your website maintenance.', 'agency-maintenance-activity-reports' ),
			'client_email'         => get_option( 'admin_email' ),
			'client_name'          => '',
			'hide_plugin_branding' => 0,
			/* translators: {site_name} is replaced with the website name in report emails. */
			'report_subject'       => __( 'Your Website Maintenance Report — {site_name}', 'agency-maintenance-activity-reports' ),
		);
	}

	/**
	 * Set defaults on first activation.
	 */
	public static function maybe_set_defaults() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			update_option( self::OPTION_KEY, self::get_defaults() );
		}
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::get_defaults() );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( $key, $default = '' ) {
		$settings = self::get_all();

		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Save settings from POST data.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function save( $input ) {
		$defaults  = self::get_defaults();
		$existing  = get_option( self::OPTION_KEY, array() );
		$existing  = is_array( $existing ) ? $existing : array();
		$sanitized = wp_parse_args( $existing, $defaults );

		$sanitized['agency_name'] = isset( $input['agency_name'] )
			? sanitize_text_field( wp_unslash( $input['agency_name'] ) )
			: $defaults['agency_name'];

		$sanitized['client_email'] = isset( $input['client_email'] )
			? sanitize_email( wp_unslash( $input['client_email'] ) )
			: $defaults['client_email'];

		$sanitized['client_name'] = isset( $input['client_name'] )
			? sanitize_text_field( wp_unslash( $input['client_name'] ) )
			: '';

		$sanitized['agency_logo_url'] = isset( $input['agency_logo_url'] )
			? esc_url_raw( wp_unslash( $input['agency_logo_url'] ) )
			: '';

		$sanitized['brand_color'] = isset( $input['brand_color'] )
			? sanitize_hex_color( wp_unslash( $input['brand_color'] ) )
			: $defaults['brand_color'];

		if ( empty( $sanitized['brand_color'] ) ) {
			$sanitized['brand_color'] = $defaults['brand_color'];
		}

		$sanitized['report_intro'] = isset( $input['report_intro'] )
			? sanitize_textarea_field( wp_unslash( $input['report_intro'] ) )
			: $defaults['report_intro'];

		$sanitized['report_footer'] = isset( $input['report_footer'] )
			? sanitize_textarea_field( wp_unslash( $input['report_footer'] ) )
			: $defaults['report_footer'];

		$sanitized['hide_plugin_branding'] = ! empty( $input['hide_plugin_branding'] ) ? 1 : 0;

		$sanitized['report_subject'] = isset( $input['report_subject'] )
			? sanitize_text_field( wp_unslash( $input['report_subject'] ) )
			: $defaults['report_subject'];

		update_option( self::OPTION_KEY, $sanitized );

		return $sanitized;
	}
}
