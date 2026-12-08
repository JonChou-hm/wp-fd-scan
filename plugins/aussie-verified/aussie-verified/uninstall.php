<?php
// Removes the plugin's settings, cached badge details and per-user notes when it's deleted.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'aussie_verified_settings' );
delete_option( 'aussie_verified_badge_cache' );
delete_metadata( 'user', 0, 'aussie_verified_state', '', true );
delete_metadata( 'user', 0, 'aussie_verified_notice_dismissed', '', true );
wp_clear_scheduled_hook( 'aussie_verified_refresh' );
