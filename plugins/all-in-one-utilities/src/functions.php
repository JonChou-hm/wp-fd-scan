<?php
/**
 * Small procedural helpers, in the WordPress-conventional style, for code
 * that would otherwise have to reach for `Plugin::instance()` repeatedly.
 *
 * @package WordTenance\AllInOneUtilities
 */

use WordTenance\AllInOneUtilities\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'aiou' ) ) {
	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	function aiou(): Plugin {
		return Plugin::instance();
	}
}

if ( ! function_exists( 'aiou_get_setting' ) ) {
	/**
	 * Shortcut to read a single setting value.
	 *
	 * @param string $tab      Settings tab id.
	 * @param string $section  Section id.
	 * @param string $field_id Field id.
	 * @param mixed  $default  Fallback value.
	 * @return mixed
	 */
	function aiou_get_setting( string $tab, string $section, string $field_id, $default = null ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- consistent with SettingsRegistry::get_value(), which this wraps.
		return aiou()->settings()->get_value( $tab, $section, $field_id, $default );
	}
}
