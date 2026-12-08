<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Logger {
    const OPTION = 'multixor_copy_log';

    public static function activate() {
        if ( ! is_multisite() ) {
            update_option( 'multixor_requires_multisite_notice', 1, false );
            return;
        }

        delete_option( 'multixor_requires_multisite_notice' );
    }

    public static function single_site_notice() {
        if ( is_multisite() || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        if ( ! get_option( 'multixor_requires_multisite_notice' ) ) {
            return;
        }

        echo '<div class="notice notice-warning"><p><strong>' .
            esc_html__( 'Multixor – Multisite Sync & Manager', 'multixor-multisite-sync' ) .
            '</strong> ' .
            esc_html__( 'requires WordPress Multisite. The plugin activated successfully, but its network-management features are available only after Multisite is enabled.', 'multixor-multisite-sync' ) .
            '</p></div>';
    }

    public static function add( array $entry ) {
        Multixor_Storage::migrate_legacy_logs( self::OPTION );
        return Multixor_Storage::add_log( $entry );
    }

    public static function all() {
        Multixor_Storage::migrate_legacy_logs( self::OPTION );
        return Multixor_Storage::logs( 500 );
    }

    public static function clear() {
        Multixor_Storage::clear_logs();
        delete_site_option( self::OPTION );
    }
}
