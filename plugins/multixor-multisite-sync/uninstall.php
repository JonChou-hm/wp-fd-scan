<?php
// Plugin uninstall cleanup intentionally deletes plugin-owned metadata/tables.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;
if ( ! is_multisite() ) return;

$multisite_manager_settings = get_site_option( 'multixor_sync_settings', array() );
if ( empty( $multisite_manager_settings['delete_data_on_uninstall'] ) ) return;

global $wpdb;

delete_site_option( 'multixor_sync_settings' );
delete_site_option( 'multixor_copy_log' );
delete_site_option( 'multixor_background_jobs' );
delete_site_option( 'multixor_full_site_jobs' );
delete_site_option( 'multixor_db_version' );

$multisite_manager_sites = get_sites( array( 'number'=>0, 'fields'=>'ids' ) );
foreach ( (array) $multisite_manager_sites as $blog_id ) {
    switch_to_blog( (int) $blog_id );
    global $wpdb;
    $multisite_manager_keys = array(
        '_multixor_source_blog_id',
        '_multixor_source_post_id',
        '_multixor_copy_batch_id',
        '_multixor_source_attachment_id',
        '_multixor_shared_media',
        '_multixor_source_upload_baseurl',
    );
    foreach ( $multisite_manager_keys as $multisite_manager_key ) {
        $wpdb->delete( $wpdb->postmeta, array( 'meta_key'=>$multisite_manager_key ), array( '%s' ) );
    }
    restore_current_blog();
}

$multisite_manager_jobs_table = $wpdb->base_prefix . 'multisite_manager_jobs';
$multisite_manager_manifest_table = $wpdb->base_prefix . 'multisite_manager_manifest';
$multisite_manager_logs_table = $wpdb->base_prefix . 'multisite_manager_logs';
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $multisite_manager_logs_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $multisite_manager_manifest_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $multisite_manager_jobs_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
