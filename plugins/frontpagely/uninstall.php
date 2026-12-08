<?php
/**
 * Uninstall — runs only on explicit plugin deletion (§9). Preserves the client's
 * posts unconditionally. Removes Frontpagely tables, options, and `_frontpagely_*` post
 * meta ONLY when the admin opted in (`uninstall_purge`). Default: keep content,
 * remove nothing destructive.
 *
 * @package Frontpagely
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$frontpagely_opt = get_option( 'frontpagely_settings' );
$frontpagely_purge  = is_array( $frontpagely_opt ) && ! empty( $frontpagely_opt['uninstall_purge'] );

// Always clear transient-ish scheduled work and caches (non-destructive).
wp_clear_scheduled_hook( 'frontpagely_idem_gc' );
delete_transient( 'frontpagely_metrics_snapshots' );
delete_transient( 'frontpagely_metrics_status' );

if ( ! $frontpagely_purge ) {
	return; // Default: leave all plugin data + content intact.
}

global $wpdb;

// Drop custom tables.
foreach ( array( 'idempotency', 'redirects', 'log', 'apply_log' ) as $frontpagely_t ) {
	$frontpagely_table = $wpdb->prefix . 'frontpagely_' . $frontpagely_t;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $frontpagely_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

// Delete our post meta (never the posts themselves).
$frontpagely_meta_keys = array(
	'_frontpagely_managed',
	'_frontpagely_revision_id',
	'_frontpagely_revision_at',
	'_frontpagely_last_editor',
	'_frontpagely_primary_keyword',
	'_frontpagely_title',
	'_frontpagely_meta_description',
	'_frontpagely_canonical_url',
	'_frontpagely_schema_jsonld',
	'_frontpagely_schema_type',
	'_frontpagely_alt',
	'_frontpagely_og_title',
	'_frontpagely_og_description',
	'_frontpagely_remediation_targeted',
);
foreach ( $frontpagely_meta_keys as $frontpagely_mk ) {
	delete_post_meta_by_key( $frontpagely_mk );
}

// Remove options + the granted capability.
delete_option( 'frontpagely_settings' );
delete_option( 'frontpagely_db_version' );
delete_option( 'frontpagely_last_seen' );
delete_metadata( 'user', 0, 'frontpagely_connect_pending', '', true );

$frontpagely_role = get_role( 'administrator' );
if ( $frontpagely_role && $frontpagely_role->has_cap( 'frontpagely_adapter' ) ) {
	$frontpagely_role->remove_cap( 'frontpagely_adapter' );
}
