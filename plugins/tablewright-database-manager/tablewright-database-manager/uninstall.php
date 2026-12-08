<?php
/**
 * Removes this plugin's own settings. Never touches site data.
 *
 * If the trash still holds removed data, its tables stay in place so deleting the
 * plugin never destroys something the owner could still restore.
 *
 * @package Tablewright\DatabaseManager
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Cleans up one site. */
function tablewright_dm_uninstall_site(): void {
	global $wpdb;
	foreach ( array( 'tablewright_dm_scan', 'tablewright_dm_report', 'tablewright_dm_log', 'tablewright_dm_revisions_keep', 'tablewright_dm_abilities', 'tablewright_dm_auto', 'tablewright_dm_auto_state', 'tablewright_dm_auto_lock', 'tablewright_dm_check', 'tablewright_dm_alerts', 'tablewright_dm_alerts_state', 'tablewright_dm_woo_choices', 'tablewright_dm_woo_last', 'tablewright_dm_woo_skip_trash', 'tablewright_dm_woo_skip_purge', 'tablewright_dm_woo_trashed', 'tablewright_dm_woo_auto', 'tablewright_dm_woo_auto_state', 'tablewright_dm_woo_auto_lock', 'tablewright_dm_comments_choices', 'tablewright_dm_posts_choices', 'tablewright_dm_locks_days', 'tablewright_dm_comments_auto', 'tablewright_dm_comments_auto_state', 'tablewright_dm_comments_auto_lock', 'tablewright_dm_embeds_auto', 'tablewright_dm_embeds_auto_state', 'tablewright_dm_embeds_auto_lock', 'tablewright_dm_embeds_days', 'tablewright_dm_findings_count' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'tablewright_dm_health' );
	delete_transient( 'tablewright_dm_woo_stats' );
	delete_transient( 'tablewright_dm_embeds_stats' );
	delete_transient( 'tablewright_dm_dupes' );
	delete_transient( 'tablewright_dm_findings' );
	wp_clear_scheduled_hook( 'tablewright_dm_daily' );
	foreach ( array( 'post', 'comment', 'term', 'user' ) as $tablewright_dm_type ) {
		delete_transient( 'tablewright_dm_orphan_' . $tablewright_dm_type );
	}
	$trash = $wpdb->prefix . 'tablewright_dm_trash';
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $trash ) ) ) === $trash;
	if ( $has && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $trash ) ) > 0 ) {
		return; // Keep the trash and the settings it needs.
	}
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $trash ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'tablewright_dm_snapshots' ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	delete_option( 'tablewright_dm_schema' );
	delete_option( 'tablewright_dm_trash_days' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $tablewright_dm_site_id ) {
		switch_to_blog( (int) $tablewright_dm_site_id );
		tablewright_dm_uninstall_site();
		restore_current_blog();
	}
} else {
	tablewright_dm_uninstall_site();
}
