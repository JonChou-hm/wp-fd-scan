<?php
/**
 * Password changed notice.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's "your password was changed" notice (`wp_update_user()`).
 */
final class PasswordChangedEmail extends WordPressEmail {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'password_changed';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Password Changed', 'all-in-one-utilities' );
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
		return __( 'After their password is changed', 'all-in-one-utilities' );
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
		return __( '[{site_name}] Your password has been changed', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "Hi {username},\n\nThis notice confirms that your password was changed on {site_name}.\n\nIf you did not make this change, please contact the site administrator.", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name' => __( 'Site name', 'all-in-one-utilities' ),
			'username'  => __( 'Account username', 'all-in-one-utilities' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'password_change_email', array( $this, 'apply' ), 10, 3 );
	}

	/**
	 * Rewrite core's email.
	 *
	 * @param array $email    Core's email.
	 * @param array $user     The user, before the change.
	 * @param array $userdata The updated user data.
	 * @return array
	 */
	public function apply( $email, $user, $userdata ) {

		$user = (array) $user;

		return $this->rewrite(
			(array) $email,
			array(
				'site_name' => self::site_name(),
				'username'  => (string) ( $user['user_login'] ?? '' ),
			),
			array(
				'user'     => $user,
				'userdata' => (array) $userdata,
			)
		);
	}
}
