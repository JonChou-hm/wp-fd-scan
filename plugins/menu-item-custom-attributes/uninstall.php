<?php
/**
 * Plugin Uninstall Script
 *
 * Handles cleanup when the plugin is uninstalled.
 * Removes all custom metadata created by the plugin.
 */

// Exit if accessed directly or not during uninstall
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Array of meta keys to delete during uninstallation.
 *
 * These keys store the custom attributes added to menu items:
 * - _menu_item_custom_id
 * - _menu_item_custom_class
 * - _menu_item_custom_data
 */
$menu_item_custom_attributes_meta_keys = [
    '_menu_item_custom_id',
    '_menu_item_custom_class',
    '_menu_item_custom_data',
];

// Delete all instances of each meta key from the database.
foreach ( $menu_item_custom_attributes_meta_keys as $menu_item_custom_attributes_meta_key ) {
    delete_post_meta_by_key( $menu_item_custom_attributes_meta_key );
}

// Clean up plugin options if any were stored (safe placeholder).
delete_option( 'menu_item_custom_attributes_settings' );
