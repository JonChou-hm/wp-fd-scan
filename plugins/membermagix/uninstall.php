<?php
/**
 * Uninstall handler for MemberMagix.
 *
 * Cleans up all plugin data when the plugin is deleted via the WordPress admin.
 * Handles both new (mmax_) and legacy (ssm_) prefixes for migrated installations.
 *
 * @package MemberMagix
 */

// Exit if not called by WordPress uninstall
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// Drop custom tables (base plugin creates mmax_tokens; add-ons may create others via mmax_db_tables filter).
// Legacy prefixes (mmx_, ssm_) cleaned for migrated installations. IF EXISTS ensures no-op when absent.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup.
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}mmax_tokens");
// Legacy token tables from pre-rename versions (mmx_, ssm_). IF EXISTS ensures no-op when absent.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup.
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}mmx_tokens");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall cleanup.
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}ssm_tokens");

// Delete all mmax_* and ssm_* options
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, no WP API for bulk option delete.
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'mmax\_%' OR option_name LIKE 'mmx\_%' OR option_name LIKE 'ssm\_%'");

// Delete all mmax_* and ssm_* user meta
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, no WP API for bulk meta delete.
$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'mmax\_%' OR meta_key LIKE 'mmx\_%' OR meta_key LIKE 'ssm\_%'");

// Delete all mmax_* and ssm_* post meta
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, no WP API for bulk meta delete.
$wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE 'mmax\_%' OR meta_key LIKE '\_mmax\_%' OR meta_key LIKE 'mmx\_%' OR meta_key LIKE '\_mmx\_%' OR meta_key LIKE 'ssm\_%' OR meta_key LIKE '\_ssm\_%'");

// Delete overlay CPT posts and their meta (both new and legacy)
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
$membermagix_overlay_ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('mmax_overlay', 'ssm_overlay')");
if (!empty($membermagix_overlay_ids)) {
    $membermagix_ids_placeholder = implode(',', array_map('absint', $membermagix_overlay_ids));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup, IDs already sanitized via absint().
    $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($membermagix_ids_placeholder)");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type IN ('mmax_overlay', 'ssm_overlay')");
}

// Clear scheduled cron hooks (current mmax_, legacy mmx_, legacy ssm_)
wp_clear_scheduled_hook('mmax_cleanup_expired_tokens');
wp_clear_scheduled_hook('mmx_cleanup_expired_tokens');
wp_clear_scheduled_hook('ssm_cleanup_expired_tokens');

// Delete transients (both new and legacy)
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup, no WP API for bulk transient delete.
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_mmax\_%' OR option_name LIKE '\_transient\_timeout\_mmax\_%' OR option_name LIKE '\_transient\_mmx\_%' OR option_name LIKE '\_transient\_timeout\_mmx\_%' OR option_name LIKE '\_transient\_ssm\_%' OR option_name LIKE '\_transient\_timeout\_ssm\_%'");

