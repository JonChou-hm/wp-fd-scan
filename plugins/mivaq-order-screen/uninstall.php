<?php
/**
 * Clean up when the plugin is deleted.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Move any staff users to "Subscriber" so they keep a valid role, then remove ours.
$mivaq_os_staff = get_users(
	array(
		'role'   => 'mivaq_order_staff',
		'fields' => 'ID',
	)
);
foreach ( $mivaq_os_staff as $mivaq_os_user_id ) {
	$mivaq_os_user = new WP_User( (int) $mivaq_os_user_id );
	$mivaq_os_user->remove_role( 'mivaq_order_staff' );
	if ( empty( $mivaq_os_user->roles ) ) {
		$mivaq_os_user->set_role( 'subscriber' );
	}
}

remove_role( 'mivaq_order_staff' );

foreach ( array( 'administrator', 'shop_manager' ) as $mivaq_os_role_name ) {
	$mivaq_os_role = get_role( $mivaq_os_role_name );
	if ( $mivaq_os_role ) {
		$mivaq_os_role->remove_cap( 'mivaq_view_order_screen' );
	}
}

delete_option( 'mivaq_os_settings' );
delete_transient( 'mivaq_os_stats' );
delete_metadata( 'user', 0, 'mivaq_os_layout', '', true );
