<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Removes plugin settings and activity logs stored in the WordPress database.
 *
 * @package CODFraudDuplicateOrderGuardForWooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'cfdg_daily_log_cleanup' );

delete_option( 'cfdg_settings' );
delete_option( 'cfdg_logs' );
delete_option( 'cfdg_phone_index' );

if ( is_multisite() ) {
	delete_site_option( 'cfdg_settings' );
	delete_site_option( 'cfdg_logs' );
	delete_site_option( 'cfdg_phone_index' );

	$cfdg_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $cfdg_site_ids as $cfdg_site_id ) {
		switch_to_blog( absint( $cfdg_site_id ) );
		wp_clear_scheduled_hook( 'cfdg_daily_log_cleanup' );
		delete_option( 'cfdg_settings' );
		delete_option( 'cfdg_logs' );
		delete_option( 'cfdg_phone_index' );
		restore_current_blog();
	}
}
