<?php
/**
 * Removes the plugin's settings and the capabilities it granted. Flipbooks
 * themselves are left in place, the same way WordPress keeps posts when a
 * theme or plugin goes away.
 *
 * @package Turnquill
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans up the current site.
 */
function turnquill_uninstall_site(): void {
	delete_option( 'turnquill_settings' );
	delete_option( 'turnquill_capabilities_version' );

	$capabilities = array(
		'edit_turnquill_books',
		'edit_others_turnquill_books',
		'publish_turnquill_books',
		'read_private_turnquill_books',
		'delete_turnquill_books',
		'delete_private_turnquill_books',
		'delete_published_turnquill_books',
		'delete_others_turnquill_books',
		'edit_private_turnquill_books',
		'edit_published_turnquill_books',
	);
	foreach ( wp_roles()->role_objects as $role ) {
		foreach ( $capabilities as $capability ) {
			$role->remove_cap( $capability );
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $turnquill_site_id ) {
		switch_to_blog( (int) $turnquill_site_id );
		turnquill_uninstall_site();
		restore_current_blog();
	}
} else {
	turnquill_uninstall_site();
}
