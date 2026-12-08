<?php
/**
 * Capability management.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Single custom capability guarding every admin screen, REST route and action.
 */
class Capabilities {

	const MANAGE = 'manage_wksfc';

	/**
	 * Roles that receive the capability on install.
	 *
	 * @return string[]
	 */
	private static function roles() {
		/**
		 * Roles granted the `manage_wksfc` capability on install.
		 *
		 * @since 1.0.0
		 * @param string[] $roles Role names.
		 */
		return (array) apply_filters( 'wksfc_capability_roles', array( 'administrator', 'shop_manager' ) );
	}

	/**
	 * Grant capability.
	 */
	public static function add() {
		foreach ( self::roles() as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && ! $role->has_cap( self::MANAGE ) ) {
				$role->add_cap( self::MANAGE );
			}
		}
	}

	/**
	 * Revoke capability (uninstall).
	 */
	public static function remove() {
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( self::MANAGE );
		}
	}

	/**
	 * Whether the current user may manage the connector.
	 *
	 * @return bool
	 */
	public static function current_user_can() {
		return current_user_can( self::MANAGE );
	}
}
