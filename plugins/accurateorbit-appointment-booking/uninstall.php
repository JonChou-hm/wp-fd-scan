<?php
/**
 * Uninstall: remove plugin-owned data only where the site owner opted in.
 *
 * Data is kept by default. Each site's "Delete plugin data on uninstall" setting (Settings → General,
 * off by default) decides for that site. On multisite, every site of the network is checked on its own:
 * sites with the setting on are cleaned, all other sites keep their bookings and settings.
 *
 * @package accurateorbitab
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Whether the current site's owner chose to delete the plugin data on uninstall.
 *
 * @return bool True only when the setting is on.
 */
function accurateorbitab_uninstall_opted_in() {
	$accurateorbitab_settings = get_option( 'ACCURATEORBITAB_settings', array() );
	return is_array( $accurateorbitab_settings ) && ! empty( $accurateorbitab_settings['accurateorbitab_delete_data_on_uninstall'] );
}

/**
 * Remove this plugin's tables, options, transients, scheduled job and capability from the current site.
 *
 * @return void
 */
function accurateorbitab_uninstall_site() {
	global $wpdb;
	// The scheduled job never runs without the plugin, so it is cleared on every site.
	wp_clear_scheduled_hook( 'accurateorbitab_send_reminders' );
	if ( ! accurateorbitab_uninstall_opted_in() ) {
		return;
	}
	foreach ( array( 'admin_notifications', 'order_payments', 'order_items', 'orders', 'appointment_fields', 'notification_log', 'time_locks', 'appointments', 'form_field_options', 'form_fields', 'notification_templates', 'customers', 'service_staff', 'services', 'categories', 'staff' ) as $accurateorbitab_suffix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall must remove only this plugin's custom tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'accurateorbitab_' . $accurateorbitab_suffix ) );
	}
	// Use WordPress deletion APIs so option caches are invalidated too.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall enumerates only plugin-owned options, including legacy lowercase names.
	$accurateorbitab_options = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'ACCURATEORBITAB_' ) . '%', $wpdb->esc_like( 'accurateorbitab_' ) . '%' ) );
	foreach ( $accurateorbitab_options as $accurateorbitab_option ) {
		delete_option( $accurateorbitab_option );
	}
	// Expire stored sessions/rate limits through the WordPress API, including its cache.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- No WordPress API enumerates transients by prefix.
	$accurateorbitab_transients = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_accurateorbitab_' ) . '%' ) );
	foreach ( $accurateorbitab_transients as $accurateorbitab_transient ) {
		delete_transient( substr( $accurateorbitab_transient, 11 ) );
	}
	// Each user's read state of the header notifications on this site.
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'accurateorbitab_notifications_read', '', true );
	$accurateorbitab_role = get_role( 'administrator' );
	if ( $accurateorbitab_role ) {
		$accurateorbitab_role->remove_cap( 'accurateorbitab_manage_services' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields'     => 'ids',
			'number'     => 0,
			'network_id' => get_current_network_id(),
		)
	) as $accurateorbitab_site_id ) {
		switch_to_blog( (int) $accurateorbitab_site_id );
		accurateorbitab_uninstall_site();
		restore_current_blog();
	}
} else {
	accurateorbitab_uninstall_site();
}
