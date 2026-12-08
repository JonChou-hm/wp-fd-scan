<?php
/**
 * TCS tracking API.
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class PTFT_Api
 */
final class PTFT_Api {

	/**
	 * Tidy a consignment number: digits, letters and dashes only.
	 *
	 * @param string $number Number as typed.
	 * @return string
	 */
	public static function clean( $number ) {
		return substr( (string) preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $number ), 0, 30 );
	}

	/**
	 * Ask TCS where a consignment is.
	 *
	 * @param string $number Consignment number.
	 * @param bool   $cached Use the short cache.
	 * @return array|WP_Error Decoded TCS reply.
	 */
	public static function track( $number, $cached = true ) {
		$number = self::clean( $number );

		if ( '' === $number ) {
			return new WP_Error( 'ptft_empty', __( 'Please enter your consignment number.', 'softsquare-parcel-tracking-for-tcs' ) );
		}

		$token = trim( (string) PTFT_Settings::get( 'bearer_token' ) );

		if ( '' === $token ) {
			return new WP_Error( 'ptft_not_set_up', __( 'Tracking is not set up yet. Please contact the store.', 'softsquare-parcel-tracking-for-tcs' ) );
		}

		$key = 'ptft_' . md5( PTFT_Settings::get( 'environment' ) . '|' . $number );

		if ( $cached ) {
			$hit = get_transient( $key );

			if ( is_array( $hit ) ) {
				return $hit;
			}
		}

		$url = add_query_arg( 'consignee', rawurlencode( $number ), PTFT_Settings::base_url() . '/tracking/api/Tracking/GetDynamicTrackDetail' );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 20,
				'headers'    => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
				'user-agent' => 'ParcelTrackingForTCS/' . PTFT_VERSION . '; WordPress',
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'ptft_unreachable', __( 'We could not reach TCS right now. Please try again in a moment.', 'softsquare-parcel-tracking-for-tcs' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 401 === $code || 403 === $code ) {
			return new WP_Error( 'ptft_auth', __( 'TCS did not accept the tracking token. The store needs to check its TCS settings.', 'softsquare-parcel-tracking-for-tcs' ) );
		}

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			return new WP_Error( 'ptft_bad_reply', __( 'TCS sent an unexpected reply. Please try again in a moment.', 'softsquare-parcel-tracking-for-tcs' ) );
		}

		$minutes = max( 1, min( 60, (int) PTFT_Settings::get( 'cache_minutes' ) ) );
		set_transient( $key, $body, $minutes * MINUTE_IN_SECONDS );

		return $body;
	}
}
