<?php
/**
 * Remove the plugin's settings, including the saved service key. Visitors'
 * conversations are never stored on the site.
 *
 * @package StartupHub_AI_Chat_Bar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'askdock_settings' );
delete_option( 'askdock_stats' );
