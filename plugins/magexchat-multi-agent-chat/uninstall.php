<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean up plugin data for the current site.
 *
 * @since 1.0.0
 */
function magexchat_uninstall_cleanup_site() {

	// Respect admin choice.
	$delete_on_uninstall = get_option( 'magexchat_delete_data_on_uninstall', '0' );
	if ( '1' !== $delete_on_uninstall ) {
		return;
	}

	/**
	 * Delete plugin options.
	 */
	$option_keys = array(
		'magexchat_selected_agents',
		'magexchat_floating_widget_design',
		'magexchat_floating_widget_display',
		'magexchat_woocommerce_settings',
		'magexchat_analytics_settings',
		'magexchat_delete_data_on_uninstall',
	);

	foreach ( $option_keys as $key ) {
		delete_option( $key );
		delete_site_option( $key );
	}

	/**
	 * Fetch all magex-wa-account posts.
	 */
	$account_posts = get_posts(
		array(
			'post_type'      => 'magex-wa-account',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);

	if ( empty( $account_posts ) ) {
		return;
	}

	foreach ( $account_posts as $post_id ) {

		/**
		 * Delete ALL post meta for the agent.
		 * (Safe + faster than deleting keys one by one)
		 */
		$meta_keys = get_post_meta( $post_id );
		if ( ! empty( $meta_keys ) ) {
			foreach ( array_keys( $meta_keys ) as $meta_key ) {
				delete_post_meta( $post_id, $meta_key );
			}
		}

		/**
		 * Permanently delete the post.
		 */
		wp_delete_post( $post_id, true );
	}
}

/**
 * Run uninstall cleanup.
 *
 * On multisite, `uninstall.php` is not guaranteed to run in a network-admin context, so
 * `is_network_admin()` is unreliable here. Each site has its own options and posts, and
 * `magexchat_delete_data_on_uninstall` is stored per blog — we switch to every site and run
 * the same routine so opt-in removal is honored everywhere.
 *
 * @since 1.0.0
 */
if ( is_multisite() ) {
	$magexchat_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $magexchat_site_ids as $magexchat_site_id ) {
		switch_to_blog( (int) $magexchat_site_id );
		magexchat_uninstall_cleanup_site();
		restore_current_blog();
	}
} else {
	magexchat_uninstall_cleanup_site();
}
