<?php
/**
 * Uninstall handler for Export Users for Ultimate Member (Free).
 * Runs when the plugin is deleted from the WP admin.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

// Delete all plugin options.
delete_option( 'umef_templates' );
delete_option( 'umef_version' );
delete_option( 'umef_storage_settings' );
delete_option( 'umef_export_activity_log' );

// Delete transients.
delete_transient( 'umef_meta_keys' );
delete_transient( 'umef_meta_keys_limit' );
delete_transient( 'umef_form_fields' );
