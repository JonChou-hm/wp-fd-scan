<?php

/**
 * Fired when the plugin is uninstalled.
 * 
 * @package Temple
 */

// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
	die;
}

/**
 * Delete options we have saved
 */
delete_option('temple_bearer_token');
delete_option('temple_tiers');
