<?php
/**
 * New account email to the user.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's `wp_new_user_notification()` email to the new user, carrying the
 * link to set their password.
 */
final class NewUserUserEmail extends WordPressEmail {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'new_user_user';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'New User Registration (User)', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recipient_label(): string {
		return __( 'The new user', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'With the link to set their password', 'all-in-one-utilities' );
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
		return __( 'Your account on {site_name}', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "Username: {username}\n\nTo set your password, visit the following address:\n\n{reset_url}", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name' => __( 'Site name', 'all-in-one-utilities' ),
			'username'  => __( 'The new account\'s username', 'all-in-one-utilities' ),
			'reset_url' => __( 'Link to set a password (needed for the account to be usable)', 'all-in-one-utilities' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'wp_new_user_notification_email', array( $this, 'apply' ), 10, 3 );
	}

	/**
	 * Rewrite core's email. The set-password link only exists inside
	 * core's own message, so it's read from there.
	 *
	 * @param array   $email    Core's email.
	 * @param WP_User $user     The new user.
	 * @param string  $blogname Site name.
	 * @return array
	 */
	public function apply( $email, $user, $blogname ) {

		if ( ! $user instanceof WP_User ) {
			return $email;
		}

		$reset_url = '';

		if ( isset( $email['message'] ) && preg_match( '#https?://\S+#', (string) $email['message'], $matches ) ) {
			$reset_url = $matches[0];
		}

		return $this->rewrite(
			(array) $email,
			array(
				'site_name' => (string) $blogname,
				'username'  => $user->user_login,
				'reset_url' => $reset_url,
			),
			array(
				'user'     => $user,
				'blogname' => $blogname,
			)
		);
	}
}
