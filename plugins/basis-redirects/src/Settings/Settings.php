<?php
namespace BasisRedirects\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Settings {

	const OPTION_KEY = 'basis_redirects_options';

	public function register(): void {
		\add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function register_settings(): void {
		\register_setting(
			self::OPTION_KEY,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(
					'logging_enabled'              => true,
					'default_status'               => 301,
					'auto_redirect_on_slug_change' => true,
					'auto_toggle_by_schedule'      => true,
				),
			)
		);

		\add_settings_section(
			'basis_redirects_general',
			\__( 'General', 'basis-redirects' ),
			function () {
				echo '<p>' . \esc_html__( 'General settings for Basis Redirects.', 'basis-redirects' ) . '</p>';
			},
			'basis-redirects-settings'
		);

		\add_settings_field(
			'logging_enabled',
			\__( 'Enable Logging', 'basis-redirects' ),
			function () {
				$opts       = \get_option( self::OPTION_KEY );
				$is_checked = ! empty( $opts['logging_enabled'] );
				echo '<input type="checkbox" name="' . \esc_attr( self::OPTION_KEY ) . '[logging_enabled]" value="1" ' . \checked( $is_checked, true, false ) . ' />';
			},
			'basis-redirects-settings',
			'basis_redirects_general'
		);

		\add_settings_field(
			'default_status',
			\__( 'Default Status Code', 'basis-redirects' ),
			function () {
				$opts = \get_option( self::OPTION_KEY );
				$val  = isset( $opts['default_status'] ) ? (int) $opts['default_status'] : 301;
				echo '<input type="number" min="200" max="399" name="' . \esc_attr( self::OPTION_KEY ) . '[default_status]" value="' . \esc_attr( (string) $val ) . '" />';
			},
			'basis-redirects-settings',
			'basis_redirects_general'
		);

		\add_settings_field(
			'auto_redirect_on_slug_change',
			\__( 'Auto-redirect on slug change', 'basis-redirects' ),
			function () {
				$opts       = \get_option( self::OPTION_KEY );
				$is_checked = ! empty( $opts['auto_redirect_on_slug_change'] );
				echo '<label><input type="checkbox" name="' . \esc_attr( self::OPTION_KEY ) . '[auto_redirect_on_slug_change]" value="1" ' . \checked( $is_checked, true, false ) . ' /> ' . \esc_html__( 'Automatically create redirects when post URLs change.', 'basis-redirects' ) . '</label>';
			},
			'basis-redirects-settings',
			'basis_redirects_general'
		);

		\add_settings_section(
			'basis_redirects_analytics',
			\__( 'Enhanced Analytics', 'basis-redirects' ),
			function () {
				echo '<p>' . \esc_html__( 'Optional analytics enrichment (UA/Device breakdown, basic conversions, optional geo).', 'basis-redirects' ) . '</p>';
			},
			'basis-redirects-settings'
		);

		\add_settings_field(
			'analytics_geo_enabled',
			\__( 'Enable Geo Enrichment', 'basis-redirects' ),
			function () {
				$opts       = \get_option( self::OPTION_KEY );
				$is_checked = ! empty( $opts['analytics_geo_enabled'] );
				echo '<label><input type="checkbox" name="' . \esc_attr( self::OPTION_KEY ) . '[analytics_geo_enabled]" value="1" ' . \checked( $is_checked, true, false ) . ' /> ' . \esc_html__( 'Attempt to enrich logs with country/region/city (provider integration required).', 'basis-redirects' ) . '</label>';
			},
			'basis-redirects-settings',
			'basis_redirects_analytics'
		);

		\add_settings_field(
			'analytics_conversion_param',
			\__( 'Conversion Query Param', 'basis-redirects' ),
			function () {
				$opts = \get_option( self::OPTION_KEY );
				$val  = isset( $opts['analytics_conversion_param'] ) ? (string) $opts['analytics_conversion_param'] : '';
				echo '<input type="text" name="' . \esc_attr( self::OPTION_KEY ) . '[analytics_conversion_param]" value="' . \esc_attr( $val ) . '" placeholder="utm_conv, goal, ..." />';
			},
			'basis-redirects-settings',
			'basis_redirects_analytics'
		);
	}

	public function sanitize( $value ) {
		$value                                 = is_array( $value ) ? $value : array();
		$value['logging_enabled']              = ! empty( $value['logging_enabled'] );
		$value['default_status']               = isset( $value['default_status'] ) ? max( 200, min( 399, (int) $value['default_status'] ) ) : 301;
		$value['auto_redirect_on_slug_change'] = ! empty( $value['auto_redirect_on_slug_change'] );
		$value['analytics_geo_enabled']        = ! empty( $value['analytics_geo_enabled'] );
		$value['analytics_conversion_param']   = isset( $value['analytics_conversion_param'] ) ? \sanitize_text_field( $value['analytics_conversion_param'] ) : '';
		return $value;
	}
}
