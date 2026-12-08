<?php
/**
 * Staff role and access rules.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the "Order Staff" role and keeps staff users inside the order screen.
 */
class Mivaq_OS_Roles {

	/**
	 * Create the role and grant the capability (runs on activation).
	 */
	public static function install() {
		if ( ! get_role( MIVAQ_OS_ROLE ) ) {
			add_role(
				MIVAQ_OS_ROLE,
				__( 'Order Staff', 'mivaq-order-screen' ),
				array(
					'read'       => true,
					MIVAQ_OS_CAP => true,
				)
			);
		}

		foreach ( array( MIVAQ_OS_ROLE, 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( MIVAQ_OS_CAP );
			}
		}
	}

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 99, 3 );
		add_action( 'admin_init', array( __CLASS__, 'block_admin' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ), 99 );
	}

	/**
	 * Whether a user is staff only (no editing or shop management rights).
	 *
	 * @param WP_User|null $user User, defaults to the current user.
	 * @return bool
	 */
	public static function is_staff_only( $user = null ) {
		if ( ! $user instanceof WP_User ) {
			$user = wp_get_current_user();
		}

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		return in_array( MIVAQ_OS_ROLE, (array) $user->roles, true )
			&& ! user_can( $user, 'edit_posts' )
			&& ! user_can( $user, 'manage_woocommerce' );
	}

	/**
	 * Send staff straight to the order screen after logging in.
	 *
	 * @param string           $redirect_to           Default redirect.
	 * @param string           $requested_redirect_to Requested redirect.
	 * @param WP_User|WP_Error $user                  Logged-in user.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( $user instanceof WP_User && self::is_staff_only( $user ) ) {
			return Mivaq_OS_Screen::url();
		}
		return $redirect_to;
	}

	/**
	 * Keep staff out of wp-admin.
	 */
	public static function block_admin() {
		if ( wp_doing_ajax() || ! self::is_staff_only() ) {
			return;
		}
		wp_safe_redirect( Mivaq_OS_Screen::url() );
		exit;
	}

	/**
	 * Hide the admin bar for staff.
	 *
	 * @param bool $show Whether to show the admin bar.
	 * @return bool
	 */
	public static function hide_admin_bar( $show ) {
		return self::is_staff_only() ? false : $show;
	}
}
