<?php
/**
 * Deleting the plugin removes the module choice, each module's option and whatever a module's own uninstall.php
 * removes, on every site of a network.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$hiperlink_consent_clean = static function () {
    // Quiet-mode copies of consent.js (and banner.css before 1.0.2) in uploads/, with those kept from an earlier version, and their folder when nothing else is left in it.
    $quiet = get_option( 'hiperlink_consent_quiet', array() );
    $paths = is_array( $quiet ) ? array_merge( array_values( (array) ( $quiet['paths'] ?? array() ) ), (array) ( $quiet['old'] ?? array() ) ) : array();
    foreach ( $paths as $path ) {
        if ( is_string( $path ) && is_file( $path ) ) {
            wp_delete_file( $path );
        }
        $dir = dirname( (string) $path );
        if ( is_dir( $dir ) && array( 'index.php' ) === array_values( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) ) ) {
            wp_delete_file( $dir . '/index.php' );
            rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's empty folder.
        }
    }
    delete_option( 'hiperlink_consent_quiet' );
    delete_option( 'hiperlink_consent_modules' );
    foreach ( glob( __DIR__ . '/modules/*/meta.php' ) ?: array() as $meta ) {
        $dir = dirname( $meta );
        delete_option( 'hiperlink_consent_' . basename( $dir ) );
        if ( is_readable( $dir . '/uninstall.php' ) ) {
            include $dir . '/uninstall.php';
        }
    }
};

if ( is_multisite() ) {
    foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $hiperlink_consent_site ) {
        switch_to_blog( $hiperlink_consent_site );
        $hiperlink_consent_clean();
        restore_current_blog();
    }
} else {
    $hiperlink_consent_clean();
}
