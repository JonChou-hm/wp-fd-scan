<?php
/**
 * Fired when the plugin is uninstalled (Plugins → Delete).
 *
 * @package Dadan_Video
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete plugin data for the current site.
 */
function dadan_uninstall_site() {
	delete_option( 'dadan_video_settings' );
	delete_option( 'dadan_default_instance_id' );
	delete_option( 'dadan_instances_migrated' );
	delete_option( 'dadan_creating_default_instance' );
	delete_option( 'dadan_sys_audio_default_on_v1' );

	$statuses = array( 'publish', 'private', 'draft', 'pending', 'future', 'trash', 'auto-draft' );
	$ids      = get_posts(
		array(
			'post_type'              => 'dadan_instance',
			'post_status'            => $statuses,
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'nopaging'               => true,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	foreach ( $ids as $post_id ) {
		wp_delete_post( (int) $post_id, true );
	}
}

if ( is_multisite() ) {
	$dadan_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $dadan_site_ids as $dadan_site_id ) {
		switch_to_blog( (int) $dadan_site_id );
		dadan_uninstall_site();
		restore_current_blog();
	}
} else {
	dadan_uninstall_site();
}

flush_rewrite_rules( false );
