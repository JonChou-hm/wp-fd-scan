<?php
/**
 * Successful-login tracking.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserManagement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records each user's most recent successful login and their running
 * login count as user meta, via core's `wp_login` action. WordPress keeps
 * neither, so nothing before tracking was first switched on can be
 * recovered -- `tracking_since()` records that moment so the Users screen
 * can tell "never logged in" apart from "logged in before we were
 * watching".
 *
 * The count is tracked here in Free (even though only Pro displays it) so
 * the history is already there the day a site upgrades.
 */
final class LoginTracker {

	public const META_LAST_LOGIN  = 'aiou_last_login';
	public const META_LOGIN_COUNT = 'aiou_login_count';
	public const OPTION_SINCE     = 'aiou_login_tracking_since';

	/**
	 * Hook everything.
	 *
	 * @return void
	 */
	public function register(): void {

		if ( false === get_option( self::OPTION_SINCE ) ) {
			add_option( self::OPTION_SINCE, time() );
		}

		add_action( 'wp_login', array( $this, 'record' ), 10, 2 );
	}

	/**
	 * Record one successful login.
	 *
	 * @param string   $user_login Username.
	 * @param \WP_User $user       The user who just logged in.
	 * @return void
	 */
	public function record( string $user_login, \WP_User $user ): void {
		update_user_meta( $user->ID, self::META_LAST_LOGIN, time() );
		update_user_meta( $user->ID, self::META_LOGIN_COUNT, self::login_count( $user->ID ) + 1 );
	}

	/**
	 * Unix timestamp of a user's last recorded login, or 0 if none.
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function last_login( int $user_id ): int {
		return (int) get_user_meta( $user_id, self::META_LAST_LOGIN, true );
	}

	/**
	 * Number of recorded logins.
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function login_count( int $user_id ): int {
		return (int) get_user_meta( $user_id, self::META_LOGIN_COUNT, true );
	}

	/**
	 * Unix timestamp tracking first started, or 0 if it never has.
	 *
	 * @return int
	 */
	public static function tracking_since(): int {
		return (int) get_option( self::OPTION_SINCE, 0 );
	}

	/**
	 * A user's registration time as a Unix timestamp. `user_registered`
	 * is stored in UTC.
	 *
	 * @param \WP_User $user User.
	 * @return int
	 */
	public static function registered( \WP_User $user ): int {
		return (int) strtotime( $user->user_registered . ' UTC' );
	}

	/**
	 * Whether a user without a recorded login has genuinely never logged
	 * in -- true only if they registered after tracking began.
	 *
	 * @param \WP_User $user User.
	 * @return bool
	 */
	public static function is_known_never( \WP_User $user ): bool {
		$since = self::tracking_since();
		return $since > 0 && self::registered( $user ) >= $since;
	}
}
