<?php
/**
 * Uninstall — runs when the plugin is deleted from WP Admin.
 * Removes all plugin options and transients added by this (free) version.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Remove gateway settings
delete_option( 'woocommerce_authnet_settings' );

// Remove debug log transient
delete_transient( 'kristinapay123_checkout_logs' );
