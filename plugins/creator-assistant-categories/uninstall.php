<?php
/**
 * Uninstall: removes everything the plugin stored, except the categories,
 * which are content of the site.
 *
 * @package CreatorAssistantCategories
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Literal names, not Config constants: Hub may be gone, and with it the
// autoloader the plugin's classes need.
delete_option( 'creator_assistant_categories_settings' );
delete_option( 'creator_assistant_categories_run' );
delete_transient( 'creator_assistant_categories_check_throttle' );
wp_clear_scheduled_hook( 'creator_assistant_categories_name_tree' );
wp_clear_scheduled_hook( 'creator_assistant_categories_check_run' );
delete_metadata( 'term', 0, 'creator_assistant_categories_managed', '', true );
delete_metadata( 'term', 0, 'creator_assistant_categories_protected', '', true );
delete_metadata( 'post', 0, '_creator_assistant_categories_primary', '', true );
