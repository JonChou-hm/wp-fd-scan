<?php
/**
 * Plugin capability helpers (forms + submissions).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * WP capabilities for forms builder and submissions inbox.
 *
 * Site admins (`manage_options`) always pass. Non-admins need Inbox Pro
 * (`advanced_inbox`) plus the matching role capability.
 */
final class Sobiforms_Capabilities {

	const CAP_FORMS       = 'sobiforms_manage_forms';
	const CAP_SUBMISSIONS = 'sobiforms_manage_submissions';

	/**
	 * Grant default capabilities to the Administrator role.
	 */
	public static function register_default_caps() {
		$admin = get_role( 'administrator' );
		if ( ! $admin ) {
			return;
		}

		if ( ! $admin->has_cap( self::CAP_SUBMISSIONS ) ) {
			$admin->add_cap( self::CAP_SUBMISSIONS );
		}
		if ( ! $admin->has_cap( self::CAP_FORMS ) ) {
			$admin->add_cap( self::CAP_FORMS );
		}
	}

	/**
	 * Whether the user may manage forms (list + builder).
	 *
	 * @param int|null $user_id User ID (default: current).
	 * @return bool
	 */
	public static function can_manage_forms( $user_id = null ) {
		return self::user_can_plugin_cap( self::CAP_FORMS, $user_id );
	}

	/**
	 * Whether the user may access the submissions inbox.
	 *
	 * @param int|null $user_id User ID (default: current).
	 * @return bool
	 */
	public static function can_manage_submissions( $user_id = null ) {
		return self::user_can_plugin_cap( self::CAP_SUBMISSIONS, $user_id );
	}

	/**
	 * Whether the user may see any Sobi Forms admin menu item.
	 *
	 * @param int|null $user_id User ID (default: current).
	 * @return bool
	 */
	public static function can_access_admin_menu( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		if ( ! $user_id ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		return self::can_manage_forms( $user_id ) || self::can_manage_submissions( $user_id );
	}

	/**
	 * Capability string for add_menu_page / add_submenu_page (must exist on the user).
	 *
	 * Prefers submissions, then forms, then manage_options.
	 *
	 * @return string
	 */
	public static function menu_parent_capability() {
		if ( self::can_manage_submissions() ) {
			return self::CAP_SUBMISSIONS;
		}
		if ( self::can_manage_forms() ) {
			return self::CAP_FORMS;
		}
		return 'manage_options';
	}

	/**
	 * Parent menu slug matching {@see menu_parent_capability()}.
	 *
	 * @return string
	 */
	public static function menu_parent_slug() {
		if ( self::can_manage_submissions() ) {
			return 'sobiforms-submissions';
		}
		if ( self::can_manage_forms() ) {
			return 'sobiforms-forms';
		}
		return 'sobiforms-settings';
	}

	/**
	 * Roles that can receive plugin caps via Pro UI (excludes Administrator).
	 *
	 * Uses {@see get_editable_roles()} so network/site restrictions apply.
	 *
	 * @return array<string, WP_Role>
	 */
	public static function editable_roles_for_access() {
		$editable = function_exists( 'get_editable_roles' ) ? get_editable_roles() : array();
		if ( ! is_array( $editable ) ) {
			$editable = array();
		}

		$out = array();
		foreach ( array_keys( $editable ) as $key ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || 'administrator' === $key ) {
				continue;
			}
			$role = get_role( $key );
			if ( $role ) {
				$out[ $key ] = $role;
			}
		}

		return $out;
	}

	/**
	 * Apply Forms / Submissions caps on a role (Pro settings).
	 *
	 * @param string $role_key        Role key.
	 * @param bool   $grant_forms     Grant forms cap.
	 * @param bool   $grant_submissions Grant submissions cap.
	 * @return bool False if role missing or is administrator.
	 */
	public static function set_role_access( $role_key, $grant_forms, $grant_submissions ) {
		$role_key = sanitize_key( $role_key );
		if ( '' === $role_key || 'administrator' === $role_key ) {
			return false;
		}

		$role = get_role( $role_key );
		if ( ! $role ) {
			return false;
		}

		if ( $grant_forms ) {
			$role->add_cap( self::CAP_FORMS );
		} else {
			$role->remove_cap( self::CAP_FORMS );
		}

		if ( $grant_submissions ) {
			$role->add_cap( self::CAP_SUBMISSIONS );
		} else {
			$role->remove_cap( self::CAP_SUBMISSIONS );
		}

		return true;
	}

	/**
	 * @param string   $cap     CAP_FORMS or CAP_SUBMISSIONS.
	 * @param int|null $user_id User ID.
	 * @return bool
	 */
	private static function user_can_plugin_cap( $cap, $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );
		if ( ! $user_id ) {
			return false;
		}

		// Site admins always retain full forms + inbox access.
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		// Non-admin grants only apply while Inbox Pro is active.
		if ( ! sobiforms_has_feature( 'advanced_inbox' ) ) {
			return false;
		}

		return user_can( $user_id, $cap );
	}
}
