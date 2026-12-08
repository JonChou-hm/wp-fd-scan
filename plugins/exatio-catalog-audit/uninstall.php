<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes plugin data for currently selected blog.
 *
 * @return void
 */
function exatio_catalog_audit_uninstall_cleanup_blog() {
	global $wpdb;

	$prefix = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix );
	$tables = array(
		'exatio_ca_issue_items',
		'exatio_ca_issues',
		'exatio_ca_runs',
	);

	foreach ( $tables as $table_suffix ) {
		$table_name = $prefix . $table_suffix;
		if ( '' === $table_name ) {
			continue;
		}

		$drop_query = $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name );
		if ( false === $drop_query ) {
			continue;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $drop_query );
	}

	delete_option( 'exatio_catalog_audit_db_version' );
	delete_option( 'exatio_catalog_audit_active_run_id' );
	delete_option( 'exatio_catalog_audit_settings' );
}

$exatio_catalog_audit_preserve_data = defined( 'EXATIO_CATALOG_AUDIT_PRESERVE_DATA' ) && EXATIO_CATALOG_AUDIT_PRESERVE_DATA;
$exatio_catalog_audit_preserve_data = (bool) apply_filters( 'exatio_catalog_audit_uninstall_preserve_data', $exatio_catalog_audit_preserve_data );

if ( $exatio_catalog_audit_preserve_data ) {
	return;
}

if ( is_multisite() ) {
	$exatio_catalog_audit_site_ids = get_sites(
		array(
			'fields' => 'ids',
		)
	);

	if ( is_array( $exatio_catalog_audit_site_ids ) && ! empty( $exatio_catalog_audit_site_ids ) ) {
		$exatio_catalog_audit_current_blog_id = get_current_blog_id();

		foreach ( $exatio_catalog_audit_site_ids as $exatio_catalog_audit_site_id ) {
			switch_to_blog( (int) $exatio_catalog_audit_site_id );
			exatio_catalog_audit_uninstall_cleanup_blog();
		}

		switch_to_blog( (int) $exatio_catalog_audit_current_blog_id );
		return;
	}
}

exatio_catalog_audit_uninstall_cleanup_blog();
