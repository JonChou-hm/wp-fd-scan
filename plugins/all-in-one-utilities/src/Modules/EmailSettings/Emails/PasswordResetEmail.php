<?php
/**
 * Password reset email.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's password reset email (`retrieve_password()`). Can't be switched
 * off: without it nobody can recover their account.
 */
final class PasswordResetEmail extends WordPressEmail {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'password_reset';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Password Reset Request', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recipient_label(): string {
		return __( 'The user', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'When someone asks to reset their password', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function can_disable(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_subject(): string {
		return __( '[{site_name}] Password Reset', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "Someone has requested a password reset for the following account:\n\nSite Name: {site_name}\nUsername: {username}\n\nIf this was a mistake, ignore this email and nothing will happen.\n\nTo reset your password, visit the following address:\n\n{reset_url}", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name' => __( 'Site name', 'all-in-one-utilities' ),
			'username'  => __( 'Account username', 'all-in-one-utilities' ),
			'reset_url' => __( 'Link to reset the password (required)', 'all-in-one-utilities' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'retrieve_password_notification_email', array( $this, 'apply' ), 10, 4 );
	}

	/**
	 * Rewrite core's email.
	 *
	 * @param array   $email      Core's email (to/subject/message/headers).
	 * @param string  $key        Reset key.
	 * @param string  $user_login Username.
	 * @param WP_User $user_data  The user.
	 * @return array
	 */
	public function apply( $email, $key, $user_login, $user_data ) {

		$reset_url = network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( (string) $user_login ), 'login' );

		return $this->rewrite(
			(array) $email,
			array(
				'site_name' => self::site_name(),
				'username'  => (string) $user_login,
				'reset_url' => $reset_url,
			),
			array(
				'user' => $user_data,
				'key'  => $key,
			),
			false
		);
	}
}
