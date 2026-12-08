<?php
/**
 * Removes the plugin settings when WP Comment Notification is deleted.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wp_comment_notification_site_id ) {
		switch_to_blog( $wp_comment_notification_site_id );
		delete_option( 'wp_comment_notification_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'wp_comment_notification_settings' );
}
