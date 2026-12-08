<?php
/**
 * Runs when the plugin is deleted from the Plugins screen. Removes site options only; page content
 * (post meta) is kept so that reinstalling restores every design.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('zadex_settings');
delete_option('zadex_global');
delete_option('zadex_global_css');
delete_transient('zadex_has_elementor_content'); // Zadex Migrator banner: Elementor-content check cache.
delete_metadata('user', 0, '_zadex_migrator_banner_dismissed', '', true);
delete_option('zadex_snippets_cache'); // Left over from the removed Custom Code feature.
