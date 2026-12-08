<?php
/**
 * Uninstall Scolist – School Supply Lists.
 *
 * Data is removed only when the site administrator explicitly enabled the
 * deletion option in the plugin settings before uninstalling the plugin.
 *
 * @package ScolistSchoolSupplyLists
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$scolistssl_settings = get_option('scolistssl_settings', []);
if (empty($scolistssl_settings['delete_data_on_uninstall'])) {
    return;
}

$scolistssl_query = new WP_Query([
    'post_type' => 'scolistssl_sheet',
    'post_status' => 'any',
    'posts_per_page' => -1,
    'fields' => 'ids',
]);
foreach ($scolistssl_query->posts as $post_id) {
    wp_delete_post((int) $post_id, true);
}
delete_option('scolistssl_settings');
delete_option('scolistssl_plugin_version');
