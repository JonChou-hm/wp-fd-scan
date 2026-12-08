<?php
/**
 * Feature: ask only administrators to confirm the admin email address.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Login;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Skips the admin email confirmation after login for users who are not administrators.
 *
 * WordPress asks every user with the manage_options capability, which a role
 * editor can grant to other roles. Administrators are still asked, and the
 * interval itself is not changed.
 *
 * @since 1.1.0
 */
final class AdminEmailCheckAdminsOnly implements FeatureInterface {

	/**
	 * User who has just logged in.
	 *
	 * @since 1.1.0
	 * @var \WP_User|null
	 */
	private $user = null;

	/**
	 * Remembers the user at login and filters the check interval for that request.
	 *
	 * @since 1.1.0
	 */
	public function register() {
		add_action( 'wp_login', array( $this, 'remember' ), 10, 2 );
		add_filter( 'admin_email_check_interval', array( $this, 'interval' ) );
	}

	/**
	 * Stores the user who has just logged in.
	 *
	 * @since 1.1.0
	 *
	 * @param string   $user_login Login name.
	 * @param \WP_User $user       User object.
	 */
	public function remember( $user_login, $user ) {
		$this->user = $user instanceof \WP_User ? $user : null;
	}

	/**
	 * Returns 0, which skips the check, unless the user is an administrator.
	 *
	 * @since 1.1.0
	 *
	 * @param int $interval Seconds between two checks.
	 * @return int Interval, or 0 to skip the check.
	 */
	public function interval( $interval ) {

		if ( ! $this->user instanceof \WP_User ) {
			return $interval;
		}

		if ( in_array( 'administrator', (array) $this->user->roles, true ) || is_super_admin( $this->user->ID ) ) {
			return $interval;
		}

		return 0;
	}
}
