<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'miaalo_wpforms_v5_retry_cron' );
delete_option( 'miaalo_wpforms_v5_settings' );
delete_option( 'miaalo_wpforms_v5_status' );
delete_option( 'miaalo_wpforms_v5_logs' );
delete_option( 'miaalo_wpforms_v5_spam_logs' );
delete_option( 'miaalo_wpforms_v5_spam_count' );
delete_option( 'miaalo_wpforms_v5_retry_queue' );
