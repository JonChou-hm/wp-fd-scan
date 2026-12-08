<?php

namespace DaftPlug\Snapshotify\Admin;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class Settings {
    public function __construct() {
        // Init default settings
        $defaultSettings = [
            'emailNotifications'                 => 'off',
            'emailNotificationsRecipient'        => get_option( 'admin_email' ),
            'emailNotificationsBackupCompleted'  => 'on',
            'emailNotificationsBackupFailed'     => 'on',
            'emailNotificationsRestoreCompleted' => 'on',
            'emailNotificationsRestoreFailed'    => 'on',
            'excludePaths'                       => '',
            'excludeTables'                      => '',
        ];
        // Get existing settings
        $existingSettings = get_option( 'snapshotify_settings', [] );
        // Add default settings (only adds if option doesn't exist)
        add_option( 'snapshotify_settings', $defaultSettings );
        // Backfill defaults a site installed before this version has never seen.
        // The update handler below only runs when WordPress's own updater fired,
        // so without this a newly added setting stays missing (and reads as false)
        // until the user happens to save the settings form. Re-read the option
        // rather than reusing $existingSettings — the premium merge above may
        // already have written to it.
        $currentSettings = get_option( 'snapshotify_settings', [] );
        $missingSettings = array_diff_key( $defaultSettings, $currentSettings );
        if ( !empty( $currentSettings ) && !empty( $missingSettings ) ) {
            update_option( 'snapshotify_settings', array_merge( $currentSettings, $missingSettings ) );
        }
        // Handle plugin update - add any new default settings that don't exist yet
        if ( get_transient( 'snapshotify_updated' ) ) {
            $currentSettings = get_option( 'snapshotify_settings', [] );
            $allDefaults = ( \DaftPlug\Snapshotify\snapshotify_pro()->is__premium_only() ? array_merge( $defaultSettings, $premiumSettings ?? [] ) : $defaultSettings );
            // Only add settings that don't exist, preserving user's existing values
            $newSettings = array_diff_key( $allDefaults, $currentSettings );
            if ( !empty( $newSettings ) ) {
                update_option( 'snapshotify_settings', array_merge( $currentSettings, $newSettings ) );
            }
            delete_transient( 'snapshotify_updated' );
        }
        add_action(
            'upgrader_process_complete',
            [$this, 'onUpdate'],
            10,
            2
        );
        \DaftPlug\Snapshotify\snapshotify_pro()->add_action( 'after_uninstall', [$this, 'onUninstall'] );
        add_action( 'rest_api_init', [$this, 'registerRoutes'] );
    }

    public function onUpdate( $upgraderObject, $options ) {
        if ( $options['action'] == 'update' && $options['type'] == 'plugin' && isset( $options['plugins'] ) ) {
            foreach ( $options['plugins'] as $plugin ) {
                if ( $plugin == SNAPSHOTIFY_BASENAME ) {
                    set_transient( 'snapshotify_updated', 'yes', 3600 );
                }
            }
        }
    }

    public function onUninstall() {
        delete_option( 'snapshotify_settings' );
    }

    public function registerRoutes() {
        register_rest_route( 'snapshotify/v1', '/settings', [
            'methods'             => 'PUT',
            'callback'            => [$this, 'updateSettings'],
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ] );
    }

    public function updateSettings( \WP_REST_Request $request ) {
        if ( !wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
            return new \WP_Error('invalid_nonce', 'Invalid nonce', [
                'status' => 403,
            ]);
        }
        $newSettings = $request->get_param( 'settings' );
        if ( !is_array( $newSettings ) ) {
            return new \WP_Error('invalid_settings', 'Invalid settings format', [
                'status' => 400,
            ]);
        }
        $currentSettings = get_option( 'snapshotify_settings', [] );
        $settings = wp_parse_args( $newSettings, $currentSettings );
        do_action( 'snapshotify_settings_update:before', $settings );
        // update_option() returns false both on failure AND when the value is unchanged.
        // Always fire the after action and return success since settings are in the desired state.
        update_option( 'snapshotify_settings', $settings );
        do_action( 'snapshotify_settings_update:after', $settings );
        return new \WP_REST_Response([
            'status' => 'success',
        ], 200);
    }

}
