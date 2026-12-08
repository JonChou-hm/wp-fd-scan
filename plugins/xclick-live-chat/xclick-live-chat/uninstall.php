<?php
/**
 * Remove the ChatX.click settings when the plugin is deleted.
 */

namespace ChatXClick\LiveChat;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function delete_widget_settings() {
    if ( ! is_multisite() ) {
        delete_option( 'chatx_live_chat_settings' );
        return;
    }

    $offset     = 0;
    $batch_size = 100;

    do {
        $site_ids = get_sites(
            array(
                'fields'  => 'ids',
                'number'  => $batch_size,
                'offset'  => $offset,
                'orderby' => 'id',
                'order'   => 'ASC',
            )
        );

        foreach ( $site_ids as $site_id ) {
            delete_blog_option( $site_id, 'chatx_live_chat_settings' );
        }
        $offset += $batch_size;
    } while ( count( $site_ids ) === $batch_size );
}

delete_widget_settings();
