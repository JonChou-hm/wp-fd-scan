<?php
/** Remove connector credentials, standalone options, attempt claims and cached insights; preserve user content and backups. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

function geo_tool_connector_uninstall_site() {
    delete_option( 'geo_tool_connector_connection' );
    delete_option( 'geo_tool_connector_llms_txt' );
    delete_option( 'geo_tool_connector_agent_discovery' );
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Discover only this plugin's transient keys during uninstall; the Options API cannot enumerate them.
    $transient_keys = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_geo_tool_connector_insight_' ) . '%',
            $wpdb->esc_like( '_transient_geo_tool_insight_' ) . '%'
        )
    );
    foreach ( $transient_keys as $key ) {
        delete_transient( substr( $key, strlen( '_transient_' ) ) );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Discover only this plugin's attempt-claim options during uninstall; draft posts and post-meta backups are preserved.
    $attempt_keys = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( 'geo_tool_connector_attempt_' ) . '%'
        )
    );
    foreach ( $attempt_keys as $attempt_key ) {
        delete_option( $attempt_key );
    }
}

function geo_tool_connector_uninstall() {
    if ( is_multisite() ) {
        $offset = 0;
        do {
            $site_ids = get_sites(
                array(
                    'fields' => 'ids',
                    'number' => 100,
                    'offset' => $offset,
                )
            );
            foreach ( $site_ids as $site_id ) {
                switch_to_blog( $site_id );
                geo_tool_connector_uninstall_site();
                restore_current_blog();
            }
            $offset += 100;
        } while ( count( $site_ids ) === 100 );
    } else {
        geo_tool_connector_uninstall_site();
    }
}

geo_tool_connector_uninstall();
