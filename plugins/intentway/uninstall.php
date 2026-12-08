<?php
/**
 * IntentWay uninstall routine.
 *
 * Removes only IntentWay-owned options when the plugin is deleted from WordPress.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

function intentway_delete_site_options() {
    delete_option( 'intentway_settings' );
}

if ( is_multisite() ) {
    $intentway_offset = 0;
    $intentway_number = 100;

    do {
        $intentway_site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => $intentway_number,
                'offset' => $intentway_offset,
            )
        );

        foreach ( $intentway_site_ids as $intentway_site_id ) {
            switch_to_blog( (int) $intentway_site_id );
            intentway_delete_site_options();
            restore_current_blog();
        }

        $intentway_offset += $intentway_number;
    } while ( count( $intentway_site_ids ) === $intentway_number );
} else {
    intentway_delete_site_options();
}
