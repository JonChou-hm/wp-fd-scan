<?php
/**
 * Uninstall handler. Deletes owned data only when the site opted in beforehand.
 *
 * @package Sanestly\ConditionManager
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove plugin data for the current blog when uninstall cleanup is enabled.
 *
 * @return void
 */
function sncm_uninstall_cleanup_current_site() {
	$settings = get_option( 'sncm_settings', array() );
	if ( ! is_array( $settings ) ) {
		return;
	}
	$opt_in = ! empty( $settings['delete_data_on_uninstall'] );
	if ( ! $opt_in ) {
		return;
	}

	delete_option( 'sncm_settings' );

	// Exact meta key only — never a wildcard that could remove future add-on keys.
	$post_ids = get_posts(
		array(
			'post_type'              => array( 'product', 'product_variation' ),
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_key'               => '_sncm_condition', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Uninstall-only exact key cleanup.
		)
	);

	if ( ! is_array( $post_ids ) ) {
		return;
	}

	foreach ( $post_ids as $post_id ) {
		delete_post_meta( (int) $post_id, '_sncm_condition' );
	}
}

if ( is_multisite() ) {
	$sncm_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $sncm_site_ids as $sncm_site_id ) {
		switch_to_blog( (int) $sncm_site_id );
		sncm_uninstall_cleanup_current_site();
		restore_current_blog();
	}
} else {
	sncm_uninstall_cleanup_current_site();
}
