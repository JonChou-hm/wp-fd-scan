<?php
/**
 * Shortcodes: [photoproof] and [photoproof_login].
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode handlers.
 */
final class Photoproof_Shortcodes {

	/**
	 * Register the shortcodes.
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( 'photoproof', array( __CLASS__, 'gallery' ) );
		add_shortcode( 'photoproof_login', array( __CLASS__, 'login' ) );
	}

	/**
	 * [photoproof gallery="slug" layout="grid|button|link" label="" height="720" align="left" newtab="yes"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function gallery( $atts ) {
		return Photoproof_Render::gallery( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * [photoproof_login title="" button="" placeholder=""]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function login( $atts ) {
		return Photoproof_Render::login( is_array( $atts ) ? $atts : array() );
	}
}
