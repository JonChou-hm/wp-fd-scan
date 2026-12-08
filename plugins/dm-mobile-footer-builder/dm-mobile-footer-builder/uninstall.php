
<?php
/**
 * Fired when the plugin is deleted.
 *
 * Cleans up options and transients created by the Design Matra Mobile Footer Builder plugin,
 * including backward-compatible cleanup for legacy prefix entries and all backup keys.
 *
 * @package DM_Mobile_Footer_Builder
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// If uninstall not called from WordPress, exit.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete plugin-owned options and transients for the currently active blog/site.
 *
 * @return void
 */
function designmatra_mobile_footer_builder_delete_site_options_and_transients(): void {
    global $wpdb;

    // 1. Canonical and historical options. Legacy keys remain listed for clean upgrades/uninstalls.
    $core_options = [
        'designmatra_mobile_footer_builder_settings',
        'designmatra_mobile_footer_builder_db_version',
        'designmatra_mobile_footer_builder_installed_version',
        'dmfb_settings',
        'dmfb_db_version',
        'dmfb_installed_version',
        'mfb_settings',
        'mfb_db_version',
        'mfb_installed_version',
    ];

    foreach ( $core_options as $option ) {
        delete_option( $option );
    }

    // 2. Transients (active conditions, SVG caches), including historical names.
    $transients_to_delete = [
        'designmatra_mobile_footer_builder_cached_svgs',
        'designmatra_mobile_footer_builder_active_conditions',
        'dmfb_cached_svgs',
        'dmfb_active_conditions',
        'mfb_cached_svgs',
        'mfb_active_conditions',
    ];

    foreach ( $transients_to_delete as $transient ) {
        delete_transient( $transient );
    }

    // 3. Dynamic backup cleanup for distinctive current and prior plugin prefixes.
    // Do not wildcard-delete every mfb_settings_backup_* key: the short legacy prefix could collide with another plugin.
    // Known historical mfb backup versions are handled explicitly below.
    if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->options ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall must enumerate dynamically versioned plugin-owned backup options; caching is unnecessary during deletion.
        $backup_options = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like( 'designmatra_mobile_footer_builder_settings_backup_' ) . '%',
                $wpdb->esc_like( 'dmfb_settings_backup_' ) . '%'
            )
        );

        if ( is_array( $backup_options ) ) {
            foreach ( $backup_options as $backup_option ) {
                // Strict validation ensuring option is plugin-owned.
                if ( 0 === strpos( $backup_option, 'designmatra_mobile_footer_builder_settings_backup_' ) || 0 === strpos( $backup_option, 'dmfb_settings_backup_' ) ) {
                    delete_option( $backup_option );
                }
            }
        }
    }

    // 4. Fallback direct option API scan for known versions and numbered collision suffixes.
    // Guarantees thorough cleanup in environments where $wpdb table access is restricted or mocked.
    $known_versions = [ '0_0_0', '1_0_0', '1_1_0', '1_2_0', '1_3_0', '1_3_1', '1_4_0' ];

    foreach ( [ 'designmatra_mobile_footer_builder_settings_backup_', 'dmfb_settings_backup_', 'mfb_settings_backup_' ] as $prefix ) {
        foreach ( $known_versions as $version ) {
            $base_key = $prefix . $version;
            delete_option( $base_key );

            // Clean numbered collision suffixes (e.g. designmatra_mobile_footer_builder_settings_backup_1_2_0_1, _2, etc.).
            for ( $i = 1; $i <= 50; $i++ ) {
                $suffix_key = $base_key . '_' . $i;

                if ( false !== get_option( $suffix_key, false ) ) {
                    delete_option( $suffix_key );
                }
            }
        }
    }
}

/**
 * Clean up plugin database entries across single site or multisite networks.
 *
 * Uses WordPress core delete_option() and delete_transient() APIs.
 *
 * @return void
 */
function designmatra_mobile_footer_builder_uninstall_cleanup(): void {
    if ( is_multisite() ) {
        // get_sites() defaults to a limited result set. Page through the whole
        // network so networks with more than 100 sites are fully cleaned.
        $offset     = 0;
        $batch_size = 100;

        do {
            $site_ids = get_sites(
                [
                    'fields'  => 'ids',
                    'number'  => $batch_size,
                    'offset'  => $offset,
                    'orderby' => 'id',
                    'order'   => 'ASC',
                ]
            );

            if ( empty( $site_ids ) || ! is_array( $site_ids ) ) {
                break;
            }

            foreach ( $site_ids as $site_id ) {
                switch_to_blog( (int) $site_id );

                try {
                    designmatra_mobile_footer_builder_delete_site_options_and_transients();
                } finally {
                    restore_current_blog();
                }
            }

            $retrieved = count( $site_ids );
            $offset   += $retrieved;
        } while ( $retrieved === $batch_size );
    } else {
        designmatra_mobile_footer_builder_delete_site_options_and_transients();
    }
}

designmatra_mobile_footer_builder_uninstall_cleanup();
