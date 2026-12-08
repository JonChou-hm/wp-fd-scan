<?php
/**
 * WordPress-backed secret provider.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Uses WordPress salts when available.
 */
final class WordPressSecretProvider implements SecretProviderInterface {
	/**
	 * Get secret material.
	 */
	public function get_secret(): string {
		if ( function_exists( 'wp_salt' ) ) {
			return wp_salt( 'auth' ) . wp_salt( 'secure_auth' );
		}

		if ( defined( 'AUTH_KEY' ) && defined( 'SECURE_AUTH_KEY' ) ) {
			return (string) AUTH_KEY . (string) SECURE_AUTH_KEY;
		}

		return '2o2code-spamless-forms-local-secret-fallback';
	}
}
