<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'wgbp_settings' );
delete_transient( 'wgbp_activation_redirect' );

// The plugin's own tables are removed on uninstall.
// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wgbp_topics' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wgbp_publish_log' ) );

// Image-selection queues (wgbp_seq_*), saved Gemini model lists (wgbp_gemini_models_*) and notices (wgbp_notices_*).
foreach ( array( 'wgbp_seq_', 'wgbp_gemini_models_', 'wgbp_notices_' ) as $wgbp_prefix ) {
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_' . $wgbp_prefix ) . '%',
			$wpdb->esc_like( '_transient_timeout_' . $wgbp_prefix ) . '%'
		)
	);
}
// phpcs:enable

wp_clear_scheduled_hook( 'wgbp_daily_publish' );
