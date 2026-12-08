<?php
/**
 * [tlads_ad id="N"] shortcode for manual placement.
 *
 * @package TruceLabelAds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TLAds_Shortcode {

	/**
	 * Register the shortcode.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'tlads_ad', array( __CLASS__, 'render' ) );
	}

	/**
	 * Render callback.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tlads_ad' );
		$unit = TLAds_Settings::unit( (int) $atts['id'] );
		if ( ! $unit ) {
			return '';
		}
		return TLAds_Render::render( $unit );
	}
}
