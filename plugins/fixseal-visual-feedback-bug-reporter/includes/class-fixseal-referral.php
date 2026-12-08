<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Deprecated compatibility shim.
 *
 * Referral and central-dashboard functionality is provided by separate add-on
 * plugins and is not included in the WordPress.org build.
 */
class FixSeal_Referral {
    public static function register_site( string $backend_url ): array {
        return [
            'success' => false,
            'message' => 'No FixSeal central-dashboard add-on is active.',
        ];
    }

    public static function disconnect(): void {
        delete_option( 'fixseal_backend_url' );
        delete_option( 'fixseal_site_token' );
        delete_option( 'fixseal_connection_id' );
    }
}
