<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package    B2Bkit_Advanced_Wholesale_Suite
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove the custom wholesale role.
remove_role( 'b2bkit_wholesale_suite_user' );
