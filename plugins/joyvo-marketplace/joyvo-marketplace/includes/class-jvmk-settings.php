<?php
/**
 * Marketplace settings (wp-admin > Marketplace > Settings).
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings access.
 */
class JVMK_Settings {

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return (array) apply_filters( 'jvmk_settings_defaults', array(   // Pro adds its own settings
			'commission'       => 10,        // Percent the marketplace keeps on each sale.
			'require_approval' => 1,         // New sellers wait for an admin before they can sell.
			'review_products'  => 0,         // New seller products wait for review before they go live.
			'clearing_days'    => 7,         // Days after an order completes before the money can be withdrawn.
			'min_withdraw'     => 10,        // Smallest withdrawal a seller can request.
			'methods'          => array( 'paypal', 'bank' ),
			'store_base'       => 'store',   // Store pages live at /store/{slug}/.
		) );
	}

	/**
	 * All settings, merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( JVMK_OPT, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize a posted settings array.
	 *
	 * @param array $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$d   = self::defaults();
		$out = array();
		$out['commission']       = min( 100, max( 0, (float) ( $in['commission'] ?? $d['commission'] ) ) );
		$out['require_approval'] = empty( $in['require_approval'] ) ? 0 : 1;
		$out['review_products']  = empty( $in['review_products'] ) ? 0 : 1;
		$out['clearing_days']    = min( 90, max( 0, (int) ( $in['clearing_days'] ?? $d['clearing_days'] ) ) );
		$out['min_withdraw']     = max( 0, (float) ( $in['min_withdraw'] ?? $d['min_withdraw'] ) );
		$methods                 = isset( $in['methods'] ) && is_array( $in['methods'] ) ? array_map( 'sanitize_key', $in['methods'] ) : array();
		$out['methods']          = array_values( array_intersect( $methods, array( 'paypal', 'bank' ) ) );
		if ( ! $out['methods'] ) {
			$out['methods'] = array( 'bank' );
		}
		$base              = sanitize_title( $in['store_base'] ?? $d['store_base'] );
		$out['store_base'] = $base ? $base : 'store';
		return (array) apply_filters( 'jvmk_settings_sanitize', $out, $in );
	}
}
