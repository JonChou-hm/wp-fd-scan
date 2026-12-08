<?php
/**
 * New user registration notice to the admin.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's `wp_new_user_notification()` admin notice.
 */
final class NewUserAdminEmail extends WordPressEmail {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'new_user_admin';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'New User Registration (Admin)', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recipient_label(): string {
		return __( 'Site administrator', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return __( 'When a new account is created', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_subject(): string {
		return __( '[{site_name}] New User Registration', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "New user registration on your site {site_name}:\n\nUsername: {username}\nEmail: {user_email}", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name'  => __( 'Site name', 'all-in-one-utilities' ),
			'username'   => __( 'New user\'s username', 'all-in-one-utilities' ),
			'user_email' => __( 'New user\'s email address', 'all-in-one-utilities' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {
		add_filter( 'wp_send_new_user_notification_to_admin', array( $this, 'maybe_suppress' ) );
		add_filter( 'wp_new_user_notification_email_admin', array( $this, 'apply' ), 10, 3 );
	}

	/**
	 * Don't send at all when switched off.
	 *
	 * @param bool $send Whether core will send it.
	 * @return bool
	 */
	public function maybe_suppress( $send ) {
		return $send && $this->is_enabled();
	}

	/**
	 * Rewrite core's email.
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

		return $this->rewrite(
			(array) $email,
			array(
				'site_name'  => (string) $blogname,
				'username'   => $user->user_login,
				'user_email' => $user->user_email,
			),
			array(
				'user'     => $user,
				'blogname' => $blogname,
			)
		);
	}
}
