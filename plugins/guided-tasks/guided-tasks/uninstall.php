<?php
/**
 * Explicitly opted-in, per-site cleanup.
 *
 * @package GuidedTasks
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
$guided_tasks_uninstall_site = static function () {
	wp_clear_scheduled_hook( 'guided_tasks_cleanup' );
	if ( ! get_option( 'guided_tasks_delete', get_option( 'vgt_delete' ) ) ) {
		return;
	}
	global $wpdb;
	do {
		$ids = get_posts(
			array(
				'post_type'      => array( 'guided_tasks_guide', 'vgt_guide' ),
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	} while ( $ids );
	foreach ( array( 'guided_tasks_run', 'vgt_run' ) as $key ) {
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . $key, '', true );
	}
	foreach ( array( 'guided_tasks_retention', 'guided_tasks_delete', 'vgt_retention', 'vgt_delete', 'guided_tasks_storage_migrated_at', 'guided_tasks_storage_prefix', 'guided_tasks_legacy_imports' ) as $key ) {
		delete_option( $key );
	}
};
if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $guided_tasks_site ) {
		switch_to_blog( $guided_tasks_site );
		$guided_tasks_uninstall_site();
		restore_current_blog();
	}
} else {
	$guided_tasks_uninstall_site();
}
