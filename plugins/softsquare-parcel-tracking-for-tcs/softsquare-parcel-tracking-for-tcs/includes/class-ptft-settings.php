<?php
/**
 * Stored settings.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PTFT_Settings
 */
final class PTFT_Settings {

	/**
	 * Option holding every setting.
	 */
	const OPTION = 'ptft_settings';

	/**
	 * Defaults for every setting.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'bearer_token'   => '',
			'environment'    => 'production',
			'accent'         => '#0f8a6a',
			'accent_dark'    => '#0b4a3a',
			'cache_minutes'  => 5,
			'show_receiver'  => 'no',
		);
	}

	/**
	 * All settings, merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * TCS API address for the chosen environment.
	 *
	 * @return string
	 */
	public static function base_url() {
		$url = 'sandbox' === self::get( 'environment' )
			? 'https://devconnect.tcscourier.com'
			: 'https://ociconnect.tcscourier.com';

		/**
		 * Filter the TCS API base URL.
		 *
		 * @param string $url Base URL, without a trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'ptft_api_base_url', $url ) );
	}
}
