<?php
/**
 * Feature: standardize login errors.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Login;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Replaces login errors that reveal whether an account exists with one generic message.
 *
 * @since 0.5.0
 */
final class StandardizeLoginErrors implements FeatureInterface {

	/**
	 * Error codes that reveal whether an account exists.
	 *
	 * Errors with any other code pass through unchanged, so messages from
	 * other plugins, such as a lockout notice or a failed second factor, stay
	 * intact.
	 *
	 * @since 0.42.0
	 *
	 * @var string[]
	 */
	const CODES = array( 'invalid_username', 'invalid_email', 'incorrect_password' );

	/**
	 * Hooks the authenticate filter late, after Core's own checks.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'authenticate', array( $this, 'generic_error' ), 99 );
	}

	/**
	 * Replaces account-revealing errors with a generic one.
	 *
	 * @since 0.42.0
	 *
	 * @param \WP_User|\WP_Error|null $user Result of the authentication so far.
	 * @return \WP_User|\WP_Error|null The unchanged result, or the generic error.
	 */
	public function generic_error( $user ) {

		if ( ! is_wp_error( $user ) ) {
			return $user;
		}

		$codes = $user->get_error_codes();

		if ( ! $codes || array_diff( $codes, self::CODES ) ) {
			return $user;
		}

		// One code for all three keeps the message, the shake and the lost-password hint identical.
		return new \WP_Error( 'incorrect_password', $this->generic_message() );
	}

	/**
	 * Returns the generic login error message.
	 *
	 * @since 0.5.0
	 *
	 * @return string Error message.
	 */
	public function generic_message() {
		return __( 'Incorrect username/email or password.', 'lazybee-admin' );
	}
}
