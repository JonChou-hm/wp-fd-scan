<?php
/**
 * Username changed notice.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\EmailSettings\Emails;

use WordTenance\AllInOneUtilities\Emails\Email;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's own notice that an administrator (or an approved Pro
 * request) changed someone's username. Sent by
 * `UsernameUpdater\Service::notify_user()`.
 */
final class UsernameUpdatedEmail extends Email {

	public const ID = 'username_updated';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function title(): string {
		return __( 'Username Updated', 'all-in-one-utilities' );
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
		return __( 'When their username is changed for them', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_subject(): string {
		return __( 'Your username on {site_name} has changed', 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function default_body(): string {
		return __( "Hi {display_name},\n\nYour username on {site_name} was changed from \"{old_username}\" to \"{new_username}\".\n\nIf you did not expect this change, please contact the site administrator.", 'all-in-one-utilities' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function variables(): array {
		return array(
			'site_name'    => __( 'Site name', 'all-in-one-utilities' ),
			'display_name' => __( 'User\'s display name', 'all-in-one-utilities' ),
			'old_username' => __( 'Previous username', 'all-in-one-utilities' ),
			'new_username' => __( 'New username', 'all-in-one-utilities' ),
		);
	}

	/**
	 * Nothing to hook: `Service::notify_user()` sends it.
	 *
	 * @return void
	 */
	public function register(): void {}

	/**
	 * Send it to one user.
	 *
	 * @param WP_User $user         The user (already holding the new username).
	 * @param string  $old_username Previous username.
	 * @param string  $new_username New username.
	 * @param bool    $even_if_off  Send while switched off in Settings → Emails.
	 * @return bool
	 */
	public function send_to( WP_User $user, string $old_username, string $new_username, bool $even_if_off = false ): bool {
		return $this->send(
			$user->user_email,
			array(
				'site_name'    => wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ),
				'display_name' => $user->display_name,
				'old_username' => $old_username,
				'new_username' => $new_username,
			),
			array( 'user' => $user ),
			$even_if_off
		);
	}
}
