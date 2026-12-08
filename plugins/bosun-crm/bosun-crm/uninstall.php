<?php
/**
 * Remove Bosun CRM settings when the plugin is deleted.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bosun_crm_settings' );
