<?php
/**
 * Uninstall cleanup for Video Flow Audit for LearnDash.
 *
 * This plugin stores nothing of its own except Core's short-lived scan
 * caches and their two cache-version options. It never touches LearnDash data (`_sfwd-lessons` / `_sfwd-topic`
 * settings, `ld_course_*`, `_oembed_*`) or meta owned by other plugins.
 *
 * @package VideoFlowAuditForLearnDash
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off transient sweep on uninstall.
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '\_transient\_vfldaudit_course_videos\_%'
	    OR option_name LIKE '\_transient\_timeout\_vfldaudit_course_videos\_%'
	    OR option_name LIKE '\_transient\_vfldaudit_course_counts\_%'
	    OR option_name LIKE '\_transient\_timeout\_vfldaudit_course_counts\_%'
	    OR option_name LIKE '\_transient\_vfldaudit_course_images\_%'
	    OR option_name LIKE '\_transient\_timeout\_vfldaudit_course_images\_%'"
);

delete_option( 'vfldaudit_course_images_cache_ver' );
delete_option( 'vfldaudit_course_counts_cache_ver' );
