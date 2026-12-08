<?php
/**
 * Fires only when the plugin is deleted from the Plugins screen (not on
 * deactivation). Deliberately conservative: we remove only our own
 * cached transients. We do NOT delete the "Name" posts, taxonomies, or
 * meta the site owner has built up, since silently destroying content
 * on uninstall would be a serious, unexpected data-loss risk.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_wpned_name_of_day_' ) . '%'
	)
);

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_timeout_wpned_name_of_day_' ) . '%'
	)
);

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_wpned_similar_' ) . '%'
	)
);

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_timeout_wpned_similar_' ) . '%'
	)
);

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_wpned_import_' ) . '%'
	)
);

$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		$wpdb->esc_like( '_transient_timeout_wpned_import_' ) . '%'
	)
);

// Remove the plugin's own working directory for in-progress import
// uploads (never touches wp-content/uploads generally, only its own
// dedicated subfolder).
$wpned_upload_dir  = wp_upload_dir();
$wpned_import_dir  = trailingslashit( $wpned_upload_dir['basedir'] ) . 'wpned-imports';
if ( is_dir( $wpned_import_dir ) ) {
	$wpned_files = glob( trailingslashit( $wpned_import_dir ) . '*' );
	if ( is_array( $wpned_files ) ) {
		foreach ( $wpned_files as $wpned_file ) {
			if ( is_file( $wpned_file ) ) {
				wp_delete_file( $wpned_file );
			}
		}
	}
	@rmdir( $wpned_import_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- removes the plugin's own empty import folder on uninstall.
}

// Settings are plugin configuration, not site content, so these are
// safe to remove unconditionally.
delete_option( 'wpned_settings' );
delete_option( 'wpned_rewrite_version' );

// If the optional FULLTEXT search index was ever turned on, reverse it
// now - it's a change to the shared wp_posts table, and leaving an
// index behind after the plugin that manages it is gone would be an
// orphaned, invisible change to the site's database. This intentionally
// does not use WPNED_Fulltext::disable() (the plugin's classes
// are not loaded during uninstall) and instead performs the same two
// steps directly, silencing any error - uninstall should not be able
// to fail just because this best-effort cleanup step couldn't run.
if ( get_option( 'wpned_fulltext_enabled' ) ) {
	$wpned_index_exists = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM information_schema.STATISTICS
			 WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = 'post_title' AND INDEX_TYPE = 'FULLTEXT'",
			DB_NAME,
			$wpdb->posts
		)
	);
	if ( (int) $wpned_index_exists > 0 ) {
		$wpdb->query( "ALTER TABLE {$wpdb->posts} DROP INDEX wpned_ft_post_title" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
	delete_option( 'wpned_fulltext_enabled' );
}
