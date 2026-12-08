<?php
/**
 * Who may use TagDuck: the dynamic "use TagDuck" capability.
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * The capability is never written to a role: it is resolved on every check
 * from the settings (roles and/or specific users) through `user_has_cap`.
 * Administrators always have it.
 *
 * Access is checked when a person acts. Jobs already queued or sent are NOT
 * cancelled when someone's access is revoked; they finish in the background
 * (the engine never depends on the current user).
 */
final class Access {

	public const CAP = 'tagduck_use';

	/**
	 * Whether the current user may pause / resume the site-wide queue and cancel everyone's images
	 * (the same people who see everyone's images: `edit_others_posts`). Others cancel only their own images.
	 *
	 * @return bool
	 */
	public static function can_control_queue(): bool {
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'user_has_cap', array( $this, 'filter' ), 10, 4 );
	}

	/**
	 * Grants CAP. Evaluated only from the filter arguments (never current_user_can()
	 * or user_can() here: that would recurse into this filter).
	 *
	 * @param mixed $allcaps All capabilities of the user.
	 * @param mixed $caps    Mapped capabilities being checked.
	 * @param mixed $args    [ requested capability, user ID, ... ].
	 * @param mixed $user    The user being checked.
	 * @return mixed
	 */
	public function filter( $allcaps, $caps = array(), $args = array(), $user = null ) {
		if ( ! is_array( $allcaps ) || ! is_array( $args ) || ! isset( $args[0] ) || self::CAP !== $args[0] ) {
			return $allcaps;
		}
		if ( ! is_object( $user ) || ! isset( $user->ID ) ) {
			return $allcaps;
		}

		$user_id = (int) $user->ID;
		if ( ! empty( $allcaps['manage_options'] ) || is_super_admin( $user_id ) ) {
			$allcaps[ self::CAP ] = true;
			return $allcaps;
		}
		// Without upload_files the person cannot use the Media Library, whatever the lists say.
		if ( empty( $allcaps['upload_files'] ) ) {
			return $allcaps;
		}

		$access = Settings::access();
		$roles  = ( isset( $user->roles ) && is_array( $user->roles ) ) ? $user->roles : array();
		if ( array() !== array_intersect( $roles, $access['roles'] ) || in_array( $user_id, $access['users'], true ) ) {
			$allcaps[ self::CAP ] = true;
		}

		return $allcaps;
	}
}
