<?php
/**
 * License Manager class.
 *
 * Handles license activation, deactivation, and verification
 * against the Amplest API.
 *
 * @package Amplest_Autopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License Manager.
 */
class Amplest_License_Manager {

	/**
	 * Option key for license data.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'amplest_license_data';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'amplest_daily_license_check', array( $this, 'verify' ) );
	}

	/**
	 * Activate a license key for the given domain.
	 *
	 * @param string $license_key License key to activate.
	 * @param string $domain      Domain to bind the license to.
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	public function activate( $license_key, $domain ) {
		$response = wp_remote_post( AMPLEST_API_URL . '/activate', array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array(
				'license_key' => $license_key,
				'domain'      => $domain,
			) ),
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'amplest_api_error',
				sprintf(
					/* translators: %s: Error message from API. */
					__( 'API connection error: %s', 'amplest-autopilot' ),
					$response->get_error_message()
				)
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status_code || empty( $body['success'] ) ) {
			$message = ! empty( $body['message'] )
				? sanitize_text_field( $body['message'] )
				: __( 'License activation failed.', 'amplest-autopilot' );
			return new WP_Error( 'amplest_activation_failed', $message );
		}

		$allowed_tiers = array( 'free', 'planner', 'operator', 'autopilot' );
		$raw_tier      = isset( $body['plan_tier'] ) ? sanitize_text_field( $body['plan_tier'] ) : 'free';
		$plan_tier     = in_array( $raw_tier, $allowed_tiers, true ) ? $raw_tier : 'free';

		$license_data = array(
			'license_key'  => sanitize_text_field( $license_key ),
			'domain'       => sanitize_text_field( $domain ),
			'plan_tier'    => $plan_tier,
			'is_active'    => true,
			'activated_at' => current_time( 'mysql' ),
			'expires_at'   => isset( $body['expires_at'] ) ? sanitize_text_field( $body['expires_at'] ) : '',
		);

		update_option( self::OPTION_KEY, $license_data );

		return true;
	}

	/**
	 * Deactivate the current license.
	 *
	 * @return true|WP_Error True on success, WP_Error on failure.
	 */
	public function deactivate() {
		$license_data = get_option( self::OPTION_KEY, array() );

		if ( empty( $license_data['license_key'] ) ) {
			return new WP_Error(
				'amplest_no_license',
				__( 'No active license found.', 'amplest-autopilot' )
			);
		}

		$response = wp_remote_post( AMPLEST_API_URL . '/deactivate', array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array(
				'license_key' => $license_data['license_key'],
				'domain'      => wp_parse_url( home_url(), PHP_URL_HOST ),
			) ),
		) );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'amplest_api_error',
				sprintf(
					/* translators: %s: Error message from API. */
					__( 'API connection error: %s', 'amplest-autopilot' ),
					$response->get_error_message()
				)
			);
		}

		delete_option( self::OPTION_KEY );

		return true;
	}

	/**
	 * Verify the current license against the API.
	 *
	 * Called daily via wp_cron.
	 *
	 * @return bool True if license is valid.
	 */
	public function verify() {
		$license_data = get_option( self::OPTION_KEY, array() );

		if ( empty( $license_data['license_key'] ) ) {
			return false;
		}

		$response = wp_remote_post( AMPLEST_API_URL . '/verify', array(
			'timeout' => 30,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( array(
				'license_key' => $license_data['license_key'],
				'domain'      => wp_parse_url( home_url(), PHP_URL_HOST ),
			) ),
		) );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['success'] ) || empty( $body['is_active'] ) ) {
			// License is no longer valid; mark as inactive.
			$license_data['is_active']  = false;
			$license_data['plan_tier']  = 'free';
			update_option( self::OPTION_KEY, $license_data );
			return false;
		}

		// Update plan tier in case it changed.
		$allowed_tiers              = array( 'free', 'planner', 'operator', 'autopilot' );
		$raw_tier                   = isset( $body['plan_tier'] ) ? sanitize_text_field( $body['plan_tier'] ) : $license_data['plan_tier'];
		$license_data['plan_tier']  = in_array( $raw_tier, $allowed_tiers, true ) ? $raw_tier : 'free';
		$license_data['is_active']  = true;
		$license_data['expires_at'] = isset( $body['expires_at'] ) ? sanitize_text_field( $body['expires_at'] ) : $license_data['expires_at'];
		update_option( self::OPTION_KEY, $license_data );

		return true;
	}

	/**
	 * Get the current plan tier.
	 *
	 * @return string Plan tier: 'free', 'planner', 'operator', or 'autopilot'.
	 */
	public function get_plan_tier() {
		$license_data = get_option( self::OPTION_KEY, array() );

		if ( empty( $license_data['is_active'] ) || empty( $license_data['plan_tier'] ) ) {
			return 'free';
		}

		return sanitize_text_field( $license_data['plan_tier'] );
	}

	/**
	 * Check if the license is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		$license_data = get_option( self::OPTION_KEY, array() );
		return ! empty( $license_data['is_active'] );
	}
}
