<?php
/**
 * Sender identity override.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies Settings → Emails → Sender Identity to every email WordPress
 * sends, not only the managed ones.
 */
final class SenderIdentity {

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_mail_from', array( $this, 'apply_from_email' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'apply_from_name' ) );
	}

	/**
	 * Override the "from" address when a valid one is configured.
	 *
	 * @param string $email Default address.
	 * @return string
	 */
	public function apply_from_email( string $email ): string {
		$custom = trim( (string) aiou_get_setting( 'emails', 'sender', 'from_email', '' ) );

		if ( '' !== $custom && is_email( $custom ) ) {
			return $custom;
		}

		// WordPress's default is `wordpress@{site host}`. On a host without a
		// dot (e.g. `localhost`) that isn't a valid address, and PHPMailer
		// then refuses every email the site sends. Fall back to the admin
		// email in that case only; a valid default is left alone.
		if ( ! is_email( $email ) ) {
			$admin = (string) get_option( 'admin_email' );
			if ( is_email( $admin ) ) {
				return $admin;
			}
		}

		return $email;
	}

	/**
	 * Override the "from" name when one is configured.
	 *
	 * @param string $name Default name.
	 * @return string
	 */
	public function apply_from_name( string $name ): string {
		$custom = trim( (string) aiou_get_setting( 'emails', 'sender', 'from_name', '' ) );
		return '' !== $custom ? $custom : $name;
	}
}
