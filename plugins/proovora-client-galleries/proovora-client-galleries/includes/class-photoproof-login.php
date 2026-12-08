<?php
/**
 * The client access box: takes a gallery link or code and sends the client to that gallery.
 *
 * Nothing is stored. The only thing this does is validate the input and redirect to photoproof.io.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Form handler for [photoproof_login].
 */
final class Photoproof_Login {

	const ACTION = 'photoproof_client_access';

	/**
	 * Register the form handler for logged-in and logged-out visitors.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Messages by error code.
	 *
	 * @return array<string,string>
	 */
	private static function messages() {
		return array(
			'invalid' => __( 'That does not look like a gallery link or code. Paste the link exactly as your photographer sent it.', 'proovora-client-galleries' ),
			'nonce'   => __( 'This page was open for too long. Reload it and try again.', 'proovora-client-galleries' ),
		);
	}

	/**
	 * The error to show above the form, taken from the redirect query.
	 *
	 * @return string Translated message or an empty string.
	 */
	public static function current_error() {
		if ( ! isset( $_GET['photoproof_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; only picks one of two fixed messages.
			return '';
		}
		$code     = sanitize_key( wp_unslash( $_GET['photoproof_error'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = self::messages();
		return isset( $messages[ $code ] ) ? $messages[ $code ] : '';
	}

	/**
	 * Validate the nonce and the input, then redirect.
	 *
	 * @return void
	 */
	public static function handle() {
		$return = isset( $_POST['photoproof_return'] ) ? sanitize_text_field( wp_unslash( $_POST['photoproof_return'] ) ) : '/'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below, before it is used.
		$return = home_url( '/' === substr( $return, 0, 1 ) && 0 !== strpos( $return, '//' ) && false === strpos( $return, '\\' ) ? $return : '/' );

		$nonce = isset( $_POST['photoproof_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['photoproof_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_safe_redirect( add_query_arg( 'photoproof_error', 'nonce', $return ) . '#photoproof-login' );
			exit;
		}

		$slug = Photoproof_API::parse_gallery( isset( $_POST['photoproof_gallery'] ) ? sanitize_text_field( wp_unslash( $_POST['photoproof_gallery'] ) ) : '' );
		if ( '' === $slug ) {
			wp_safe_redirect( add_query_arg( 'photoproof_error', 'invalid', $return ) . '#photoproof-login' );
			exit;
		}

		// The target is always the configured photoproof.io origin plus a validated slug.
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) {
				return array_merge( $hosts, array( wp_parse_url( Photoproof_API::base_url(), PHP_URL_HOST ) ) );
			}
		);
		wp_safe_redirect( Photoproof_API::gallery_url( $slug ) );
		exit;
	}
}
