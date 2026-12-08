<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function search_desk_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'search_desk_settings', array() );
	$rounds   = 0;
	do {
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s LIMIT 500', $wpdb->options, $wpdb->esc_like( 'search_desk_index_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $names as $name ) {
			delete_option( $name );
		}
		$found = count( (array) $names );
	} while ( $found >= 500 && ++$rounds < 200 );
	foreach ( array( 'search_desk_last_changed', 'search_desk_live', 'search_desk_welcome', 'search_desk_guard_key', 'search_desk_text_mode', 'search_desk_inactive_since', 'search_desk_activated_notice', 'search_desk_feedback_since', 'search_desk_since' ) as $name ) {
		delete_option( $name );
	}
	foreach ( array( 'search_desk_rl_', 'search_desk_form_', 'search_desk_synonyms_report_' ) as $prefix ) {
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s LIMIT 5000', $wpdb->options, $wpdb->esc_like( '_transient_' . $prefix ) . '%', $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $names as $name ) {
			delete_option( $name );
		}
	}
	if ( is_array( $settings ) && ! empty( $settings['delete_data'] ) ) {
		delete_option( 'search_desk_settings' );
		delete_option( 'search_desk_synonyms' );
	}
	delete_metadata( 'user', 0, 'search_desk_notice_hidden_until', '', true );
	delete_metadata( 'user', 0, 'search_desk_feedback', '', true );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'search-desk' );
	} else {
		foreach ( array( 'search_desk_build_batch', 'search_desk_process_changes' ) as $hook ) {
			$table = $wpdb->prefix . 'actionscheduler_actions';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE hook = %s AND status = %s', $table, $hook, 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			}
		}
	}
	if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'search_desk' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields'                 => 'ids',
			'number'                 => 0,
			'update_site_meta_cache' => false,
		)
	) as $search_desk_site ) {
		switch_to_blog( (int) $search_desk_site );
		search_desk_uninstall_site();
		restore_current_blog();
	}
} else {
	search_desk_uninstall_site();
}
