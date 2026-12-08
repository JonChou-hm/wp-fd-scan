<?php
/**
 * Removes every trace of OwnerTrail.
 *
 * @package OwnerTrail
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/src/Autoloader.php';
(new OwnerTrail\Autoloader(__DIR__ . '/src'))->register();

// On a network, every site has its own tables, options and schedule.
$ownertrail_clean_site = static function (): void {
    OwnerTrail\Storage\Schema::drop();

    delete_option('ownertrail_settings');
    delete_option('ownertrail_code_errors');
    delete_option('ownertrail_scan_queue');
    delete_option('ownertrail_last_full_scan');
    delete_option('ownertrail_svn_failures');
    delete_option('ownertrail_db_version');
    delete_transient('ownertrail_tables_ok');
    delete_transient('ownertrail_scan_lock');
    delete_option('ownertrail_code_queue');
    delete_option('ownertrail_code_results');
    delete_option('ownertrail_code_last_full');
    delete_option('ownertrail_owner_assigned');
    delete_option('ownertrail_lock_gaps');
    delete_transient('ownertrail_code_lock'); // before 1.2.x the lock was a transient
    delete_option('ownertrail_code_lock');
    delete_option('ownertrail_code_attempts');
    delete_option('ownertrail_code_cursor');
    delete_option('ownertrail_review_since');
    delete_option('ownertrail_review_prompt');
    delete_option('ownertrail_orphan_folders');
    delete_option('ownertrail_bootstrap_results');
    delete_option('ownertrail_bootstrap_seen');
    delete_option('ownertrail_search_view');
    // 1.3.0: verified manifests (vendor and wordpress.org theme zips), package
    // records, and the code check's bookkeeping.
    foreach (array_keys((new OwnerTrail\Integrity\ManifestStore())->all()) as $ownertrail_component) {
        (new OwnerTrail\Integrity\ManifestStore())->delete((string) $ownertrail_component);
    }
    foreach (array('ownertrail_manifests', 'ownertrail_packages_seen', 'ownertrail_wp_installs', 'ownertrail_code_first_sweep', 'ownertrail_code_rehash_at', 'ownertrail_wp_installed_at', 'ownertrail_code_zone_runs', 'ownertrail_code_zone_cursor', 'ownertrail_theme_sources_tried') as $ownertrail_option) {
        delete_option($ownertrail_option);
    }

    wp_clear_scheduled_hook('ownertrail_scan_tick');
    wp_clear_scheduled_hook('ownertrail_scan_daily');
    wp_clear_scheduled_hook('ownertrail_scan_continue');
    wp_clear_scheduled_hook('ownertrail_weekly_summary');
    wp_clear_scheduled_hook('ownertrail_code_daily');
    wp_clear_scheduled_hook('ownertrail_urgent_retry');
    wp_clear_scheduled_hook('ownertrail_code_continue');
    wp_clear_scheduled_hook('ownertrail_search_view_daily');
};
if (is_multisite() && function_exists('get_sites')) {
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $ownertrail_site_id) {
        switch_to_blog((int) $ownertrail_site_id);
        $ownertrail_clean_site();
        foreach (get_users(array('capability' => 'ownertrail_owner', 'fields' => 'ID')) as $ownertrail_owner_id) {
            (new WP_User((int) $ownertrail_owner_id))->remove_cap('ownertrail_owner');
        }
        restore_current_blog();
    }
} else {
    $ownertrail_clean_site();
}

// Per-user settings: first-run report hidden, last login (access watch), Pro notes dismissed.
foreach (array('ownertrail_first_run_done', 'ownertrail_last_login', 'ownertrail_pro_notes_dismissed') as $ownertrail_meta_key) {
    delete_metadata('user', 0, $ownertrail_meta_key, '', true);
}

// Site owners (Code lock, 1.2.0).
foreach (get_users(array('capability' => 'ownertrail_owner', 'fields' => 'ID')) as $ownertrail_owner_id) {
    (new WP_User((int) $ownertrail_owner_id))->remove_cap('ownertrail_owner');
}
