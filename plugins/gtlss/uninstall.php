<?php
/**
 * Uninstall GTLSS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete options.
$option_keys = [
	'gtlss_enabled',
	'gtlss_api_key',
	'gtlss_display_mode',
	'gtlss_insert_fallback',
	'gtlss_post_types',
	'gtlss_bulk_batch_size',
	'gtlss_bulk_state',
	'gtlss_connection_state',
];

foreach ( $option_keys as $key ) {
	delete_option( $key );
}

// Delete post meta.
global $wpdb;

$meta_keys = [
	'_gtlss_ai_bullets',
	'_gtlss_ai_updated_at',
	'_gtlss_ai_source_hash',
	'_gtlss_ai_model',
	'_gtlss_ai_last_error',
];

foreach ( $meta_keys as $meta_key ) {
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
			$meta_key
		)
	);
}
