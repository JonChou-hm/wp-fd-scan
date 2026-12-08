<?php
/**
 * Uninstall cleanup for Attic.
 *
 * Attic's tables and options are per-site, so on multisite this has to run
 * once per site — WordPress calls this file a single time, no matter how many
 * sites the network has.
 *
 * @package attic
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove Attic's data for the current site, unless the site asked to keep it.
 */
function attic_uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'attic_settings', [] );
	if ( is_array( $settings ) && ! empty( $settings['keep_data_on_uninstall'] ) ) {
		return;
	}

	$tables = [
		'attic_scans',
		'attic_findings',
		'attic_quarantine_batches',
		'attic_quarantine',
		'attic_usage',
	];

	foreach ( $tables as $attic_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall; dropping our own tables only, identifier backtick-quoted (%i needs WordPress 6.2).
		$wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '``', $wpdb->prefix . $attic_table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	// Quarantined tables are renamed, not dropped, so they can outlive the
	// findings that produced them. Uninstall must not silently destroy them:
	// they are left in place, renamed, for the site owner to deal with.

	foreach (
		[
			'attic_settings',
			'attic_db_version',
			'attic_usage_requests',
			'attic_ref_index',
			'attic_map_version',
		] as $attic_option
	) {
		delete_option( $attic_option );
	}

	// Per-scan cursors and cached file inventories are dynamically named.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- option-name pattern match during uninstall; runs once ever.
	$attic_dynamic = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options}
			WHERE option_name LIKE %s
				OR option_name LIKE %s
				OR option_name LIKE %s",
			$wpdb->esc_like( 'attic_cursor_' ) . '%',
			$wpdb->esc_like( '_transient_attic_ref_files_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_attic_ref_files_' ) . '%'
		)
	);

	foreach ( (array) $attic_dynamic as $attic_name ) {
		delete_option( $attic_name );
	}

	wp_clear_scheduled_hook( 'attic_scheduled_scan' );
}

if ( is_multisite() ) {
	$attic_site_ids = get_sites(
		[
			'fields'                 => 'ids',
			'number'                 => 0,
			'update_site_meta_cache' => false,
		]
	);

	foreach ( $attic_site_ids as $attic_site_id ) {
		switch_to_blog( (int) $attic_site_id );
		attic_uninstall_site();
		restore_current_blog();
	}
} else {
	attic_uninstall_site();
}
