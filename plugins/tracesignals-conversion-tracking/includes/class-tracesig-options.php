<?php
/**
 * Options helper class.
 *
 * @package           TraceSignals
 * @subpackage        Includes
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper class for managing plugin options.
 */
class Tracesig_Options {

	/**
	 * Get a specific setting value.
	 *
	 * @since 1.0.0
	 * @access public
	 * @param string $key     The setting key.
	 * @param mixed  $default The default value.
	 * @return mixed The setting value or default.
	 */
	public static function tracesig_get_option( $key, $default = false ) {
		$options = get_option( 'tracesig_pixel_data', array() );
		return isset( $options[ $key ] ) ? $options[ $key ] : $default;
	}

	/**
	 * Get GA4 Measurement ID.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return string The Measurement ID.
	 */
	public static function tracesig_get_ga4_id() {
		return (string) self::tracesig_get_option( 'ga4_measurement_id', '' );
	}

	/**
	 * Get Google Ads ID.
	 *
	 * @since 1.1.0
	 * @access public
	 * @return string The GAds ID.
	 */
	public static function tracesig_get_gads_remarketing_id() {
		return (string) self::tracesig_get_option( 'gads_remarketing_id', '' );
	}

	/**
	 * Get Google Ads Conversion Label.
	 *
	 * @since 1.1.0
	 * @access public
	 * @return string The GAds Conversion Label.
	 */
	public static function tracesig_get_gads_conversion_label() {
		return (string) self::tracesig_get_option( 'gads_conversion_label', '' );
	}

	/**
	 * Get Facebook Pixel ID.
	 *
	 * @since 1.1.0
	 * @access public
	 * @return string The FB Pixel ID.
	 */
	public static function tracesig_get_fb_pixel_id() {
		return (string) self::tracesig_get_option( 'fb_pixel_id', '' );
	}

	/**
	 * Check if the eCommerce platform is active.
	 *
	 * @since 1.0.0
	 * @access public
	 * @return bool True if active, false otherwise.
	 */
	public static function tracesig_is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Check if AI Tracking is enabled.
	 *
	 * @since 1.2.0
	 * @access public
	 * @return bool True if enabled, false otherwise.
	 */
	public static function tracesig_is_ai_enabled() {
		return (bool) self::tracesig_get_option( 'ai_enabled', false );
	}

	/**
	 * Check if Consent Mode is enabled.
	 *
	 * @since 1.3.0
	 * @access public
	 * @return bool True if enabled, false otherwise.
	 */
	public static function tracesig_is_consent_mode_enabled() {
		return (bool) self::tracesig_get_option( 'consent_mode', false );
	}

}

