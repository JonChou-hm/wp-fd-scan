<?php
/**
 * FixSeal Uninstall
 *
 * Runs when the plugin is deleted (not just deactivated) from the WordPress admin.
 * Removes all plugin data: options, custom posts, database tables, and cron events.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

global $wpdb;

// ── Options ───────────────────────────────────────────────────────────────────
$fixseal_options = [
    'fixseal_settings',
    'fixseal_backend_url',
    'fixseal_site_token',
    'fixseal_connection_id',
    'fixseal_redirects',
    'fixseal_form_health',
    'fixseal_last_snapshot',
    'fixseal_last_check_ts',
    'fixseal_pending_alert',
    'fixseal_mail_log',
    'fixseal_integrations',
    'fixseal_setup_completed',
    'fixseal_wizard_done',
    'fixseal_speed_baseline',
    'fixseal_speed_history',
    'fixseal_ssl_expiry',
    'fixseal_referral_count',
];

foreach ( $fixseal_options as $fixseal_option ) {
    delete_option( $fixseal_option );
    delete_site_option( $fixseal_option ); // multisite
}

// ── Transients ────────────────────────────────────────────────────────────────
delete_transient( 'fixseal_do_setup_redirect' );
delete_site_transient( 'fixseal_do_setup_redirect' );

// ── Custom post type: fixseal_lead ───────────────────────────────────────────
$fixseal_post_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'fixseal_lead'"
);
foreach ( $fixseal_post_ids as $fixseal_post_id ) {
    wp_delete_post( (int) $fixseal_post_id, true );
}

// ── Database table: fixseal_404_log ─────────────────────────────────────────
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fixseal_404_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery

// ── Cron events ───────────────────────────────────────────────────────────────
$fixseal_cron_hooks = [
    'fixseal_health_check',
    'fixseal_link_crawl',
    'fixseal_purge_images',
];
foreach ( $fixseal_cron_hooks as $fixseal_hook ) {
    $fixseal_timestamp = wp_next_scheduled( $fixseal_hook );
    if ( $fixseal_timestamp ) {
        wp_unschedule_event( $fixseal_timestamp, $fixseal_hook );
    }
    wp_clear_scheduled_hook( $fixseal_hook );
}
