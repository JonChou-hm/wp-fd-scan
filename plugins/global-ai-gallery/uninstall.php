<?php
/**
 * Uninstall handler for Global AI Gallery.
 *
 * Removes plugin settings and cached transients. Does NOT delete
 * gawpg_gallery / gawpg_album CPT posts to prevent accidental
 * data loss — users that want a full purge should manually delete
 * the CPTs before uninstalling.
 *
 * @package GrowthAIWPGallery
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

global $wpdb;

// Plugin settings
delete_option('gawpg_settings');
delete_site_option('gawpg_settings');

// gawpg_thumb_* transients (cached YouTube thumbnail URLs)
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_gawpg_thumb_%' OR option_name LIKE '_transient_timeout_gawpg_thumb_%'"
);
