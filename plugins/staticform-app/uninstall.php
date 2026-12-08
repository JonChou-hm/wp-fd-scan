<?php
/**
 * Removes the stored API key, form configs and cached API responses.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

function staticform_uninstall_site() {
    global $wpdb;

    foreach ( [ 'staticform_api_key', 'staticform_user_email', 'staticform_forms', 'staticform_version',
        'staticform_embed_index', 'staticform_embed_scan', 'staticform_stats_snapshot', 'staticform_embed_revision' ] as $staticform_option ) {
        delete_option( $staticform_option );
    }
    wp_clear_scheduled_hook( 'staticform_index_embeds' );
    wp_clear_scheduled_hook( 'staticform_refresh_counts' );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_staticform_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_staticform_' ) . '%'
        )
    );
}

if ( is_multisite() ) {
    foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $staticform_site_id ) {
        switch_to_blog( $staticform_site_id );
        staticform_uninstall_site();
        restore_current_blog();
    }
} else {
    staticform_uninstall_site();
}
