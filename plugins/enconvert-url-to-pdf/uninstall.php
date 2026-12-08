<?php
/**
 * Removes plugin options when the user deletes the plugin via the WordPress UI.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
delete_option( 'enconvert_url_to_pdf_api_key' );
// Cleanup of pre-1.0 widget-iframe options
delete_option( 'enconvert_url_to_pdf_uuid' );
delete_option( 'enconvert_url_to_pdf_height' );
