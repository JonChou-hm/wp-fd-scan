<?php
/**
 * Email address changed notice.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's "your email address was changed" notice, sent to the old address.
 */
final class EmailChangedEmail extends WordPressEmail {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'email_changed';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Email Address Changed', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recipient_label(): string {
		return __( 'The user\'s previous address', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'After their email address is changed', 'all-in-one-utilities' );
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
		return __( '[{site_name}] Your email address has been changed', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "Hi {username},\n\nThis notice confirms that your email address on {site_name} was changed to {new_email}.\n\nIf you did not make this change, please contact the site administrator.", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name' => __( 'Site name', 'all-in-one-utilities' ),
			'username'  => __( 'Account username', 'all-in-one-utilities' ),
			'new_email' => __( 'The new email address', 'all-in-one-utilities' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'email_change_email', array( $this, 'apply' ), 10, 3 );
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

		$user     = (array) $user;
		$userdata = (array) $userdata;

		return $this->rewrite(
			(array) $email,
			array(
				'site_name' => self::site_name(),
				'username'  => (string) ( $user['user_login'] ?? '' ),
				'new_email' => (string) ( $userdata['user_email'] ?? '' ),
			),
			array(
				'user'     => $user,
				'userdata' => $userdata,
			)
		);
	}
}
