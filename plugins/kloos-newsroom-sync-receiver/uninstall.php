<?php
/**
 * Uninstall handler.
 *
 * Nothing is deleted unless the administrator explicitly enabled
 * "Delete plugin data on uninstall". Imported posts, media and categories are never touched.
 *
 * @package WPNewsSync\Receiver
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes plugin data for the current site if the opt-in setting is enabled.
 *
 * @return void
 */
function knsrcv_uninstall_site() {
	$settings = get_option( 'knsrcv_settings', array() );

	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	global $wpdb;

	delete_option( 'knsrcv_settings' );
	delete_option( 'knsrcv_credentials' );
	delete_option( 'knsrcv_db_version' );
	wp_clear_scheduled_hook( 'knsrcv_purge_logs' );

	// Every remaining option of this plugin (locks, the categories seen so far…) and its transients (request IDs, rate limits).
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'knsrcv_' ) . '%',
			$wpdb->esc_like( '_transient_knsrcv_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_knsrcv_' ) . '%'
		)
	);

	// The log table. Imported posts, media, categories and their _knsrcv_* post meta are intentionally kept.
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}knsrcv_logs`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
	// phpcs:enable
}

if ( is_multisite() ) {
	$knsrcv_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $knsrcv_site_ids as $knsrcv_blog_id ) {
		switch_to_blog( (int) $knsrcv_blog_id );
		knsrcv_uninstall_site();
		restore_current_blog();
	}
} else {
	knsrcv_uninstall_site();
}
