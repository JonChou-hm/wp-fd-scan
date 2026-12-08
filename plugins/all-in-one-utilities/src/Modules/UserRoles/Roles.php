<?php
/**
 * Role lookup/assignment helpers, shared by Free and Pro.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserRoles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small, stateless helpers around WordPress's role system. Kept separate
 * from Feature so Pro's bulk role manager can reuse the exact same
 * lookup/assignment logic instead of duplicating it.
 */
final class Roles {

	/**
	 * All roles known to WordPress.
	 *
	 * @return array<string,string> role slug => label.
	 */
	public static function all(): array {

		$wp_roles = wp_roles();

		/**
		 * Filters the full list of roles this module is aware of.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string,string> $roles Role slug => label.
		 */
		return apply_filters( 'aiou_user_roles', $wp_roles->role_names );
	}

	/**
	 * Roles the current user is allowed to assign.
	 *
	 * @return array<string,string> role slug => label.
	 */
	public static function editable(): array {

		$editable = get_editable_roles();
		$roles    = array();

		foreach ( $editable as $slug => $role ) {
			$roles[ $slug ] = $role['name'];
		}

		/**
		 * Filters the roles the current user may assign via the checklist.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string,string> $roles Role slug => label.
		 */
		return apply_filters( 'aiou_editable_user_roles', $roles );
	}

	/**
	 * A user's current roles.
	 *
	 * @param int $user_id User id.
	 * @return array<string,string> role slug => label.
	 */
	public static function for_user( int $user_id ): array {

		$user = get_userdata( $user_id );

		if ( ! $user || empty( $user->roles ) ) {
			return array();
		}

		$all   = self::all();
		$roles = array();

		foreach ( $user->roles as $slug ) {
			if ( isset( $all[ $slug ] ) ) {
				$roles[ $slug ] = $all[ $slug ];
			}
		}

		return $roles;
	}

	/**
	 * Replace a user's editable roles with the given set.
	 *
	 * Only touches roles the current user is allowed to assign/remove
	 * (`get_editable_roles()`), so this can never be used to grant or
	 * revoke a role above the caller's own permission level.
	 *
	 * @param int      $user_id User id.
	 * @param string[] $roles   New role slugs.
	 * @return bool
	 */
	public static function update( int $user_id, array $roles ): bool {

		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return false;
		}

		/**
		 * Fires before a user's roles are replaced.
		 *
		 * @since 2.0.0
		 */
		do_action( 'aiou_before_update_user_roles', $user_id, $roles );

		$roles          = array_map( 'sanitize_key', $roles );
		$roles          = array_filter(
			$roles,
			static function ( string $role ) {
				return null !== get_role( $role );
			}
		);
		$editable_slugs = array_keys( self::editable() );

		foreach ( $editable_slugs as $slug ) {
			$user->remove_role( $slug );
		}

		foreach ( $roles as $slug ) {
			if ( in_array( $slug, $editable_slugs, true ) ) {
				$user->add_role( $slug );
			}
		}

		/**
		 * Fires after a user's roles have been replaced.
		 *
		 * @since 2.0.0
		 */
		do_action( 'aiou_after_update_user_roles', $user_id, $user->roles );

		return true;
	}

	/**
	 * Add one role to each of several users, leaving their other roles
	 * untouched. Unlike `update()`, this never removes anything -- it's
	 * the primitive a bulk "add this role to N users" action needs.
	 *
	 * @param int[]  $user_ids User ids.
	 * @param string $role     Role slug to add. Must be one the current user may assign.
	 * @return int Number of users actually updated.
	 */
	public static function add_role_to_users( array $user_ids, string $role ): int {

		if ( ! array_key_exists( $role, self::editable() ) ) {
			return 0;
		}

		$updated = 0;

		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( $user ) {
				$user->add_role( $role );
				++$updated;
			}
		}

		return $updated;
	}

	/**
	 * Remove one role from each of several users, leaving their other
	 * roles untouched.
	 *
	 * @param int[]  $user_ids User ids.
	 * @param string $role     Role slug to remove. Must be one the current user may assign.
	 * @return int Number of users actually updated.
	 */
	public static function remove_role_from_users( array $user_ids, string $role ): int {

		if ( ! array_key_exists( $role, self::editable() ) ) {
			return 0;
		}

		$updated = 0;

		foreach ( $user_ids as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( $user ) {
				$user->remove_role( $role );
				++$updated;
			}
		}

		return $updated;
	}

	/**
	 * Whether the current user is allowed to manage roles right now.
	 *
	 * Mirrors WordPress core's own role-editing restrictions: must be able
	 * to `promote_users`, must not be in the network admin screens (bulk
	 * network role assignment isn't supported here), and may not change
	 * their own roles unless they're a network super admin -- this is what
	 * prevents an admin from accidentally locking themselves out via the
	 * checklist on their own profile.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage(): bool {

		if ( is_network_admin() || ! current_user_can( 'promote_users' ) ) {
			return false;
		}

		if ( defined( 'IS_PROFILE_PAGE' ) && IS_PROFILE_PAGE && ! current_user_can( 'manage_sites' ) ) {
			return false;
		}

		return true;
	}
}
