<?php
/**
 * Removes plugin options when the user deletes the plugin via the WordPress UI.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
delete_option( 'enconvert_jpeg_to_heic_api_key' );
delete_option( 'enconvert_jpeg_to_heic_max_file_mb' );
// Cleanup of pre-1.0 widget-iframe options
delete_option( 'enconvert_jpeg_to_heic_uuid' );
delete_option( 'enconvert_jpeg_to_heic_height' );
