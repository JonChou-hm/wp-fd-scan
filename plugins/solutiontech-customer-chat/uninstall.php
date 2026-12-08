<?php
/**
 * Uninstall Solutiontech Whatsapp.
 *
 * Deletes all stored options upon plugin deletion via WordPress Admin.
 *
 * @package Solutiontech_WhatsApp
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete main options.
delete_option( 'st_wa_settings' );

// Delete any transients.
delete_transient( 'st_wa_cache' );
