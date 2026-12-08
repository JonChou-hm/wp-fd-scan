<?php
/**
 * Portal AJAX API — auth endpoints only.
 * Inbox mutations reuse Sobiforms_Admin_Inbox_Ajax (actor + nopriv).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles portal authentication AJAX endpoints.
 */
final class Sobiforms_Portal_Ajax {

	const NONCE_ACTION = 'sobiforms_portal';

	/**
	 * Initialize AJAX handlers.
	 */
	public static function init() {
		$handlers = array(
			'sobiforms_portal_request_login' => 'ajax_request_login',
			'sobiforms_portal_verify_otp'    => 'ajax_verify_otp',
			'sobiforms_portal_logout'        => 'ajax_logout',
		);

		foreach ( $handlers as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}
	}

	/**
	 * Request login (single email: magic link + OTP).
	 */
	public static function ajax_request_login() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'sobi-forms' ) ), 403 );
		}

		if ( ! Sobiforms_Inbox_Pro_Settings::portal_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Portal is disabled.', 'sobi-forms' ) ), 403 );
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'sobi-forms' ) ) );
		}

		$success = Sobiforms_Portal_Auth::request_login( $email );

		if ( $success ) {
			wp_send_json_success(
				array(
					'message' => __( 'Check your email for a sign-in link and code.', 'sobi-forms' ),
				)
			);
		}

		wp_send_json_error( array( 'message' => __( 'Too many requests. Please try again later.', 'sobi-forms' ) ) );
	}

	/**
	 * Verify OTP code.
	 */
	public static function ajax_verify_otp() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'sobi-forms' ) ), 403 );
		}

		if ( ! Sobiforms_Inbox_Pro_Settings::portal_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Portal is disabled.', 'sobi-forms' ) ), 403 );
		}

		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$code  = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'sobi-forms' ) ) );
		}

		$viewer = Sobiforms_Portal_Auth::redeem_otp( $email, $code );
		if ( $viewer ) {
			wp_send_json_success( array( 'message' => __( 'Login successful.', 'sobi-forms' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Invalid or expired code.', 'sobi-forms' ) ) );
	}

	/**
	 * Logout (destroy session).
	 */
	public static function ajax_logout() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token. Please refresh and try again.', 'sobi-forms' ) ), 403 );
		}
		Sobiforms_Portal_Auth::destroy_session();
		wp_send_json_success( array( 'message' => __( 'Logged out successfully.', 'sobi-forms' ) ) );
	}
}
