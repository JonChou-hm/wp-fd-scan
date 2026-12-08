<?php
/** Preserve the uninstall choice when only one package has been updated. */
if (!defined('ABSPATH')) exit;

// Both packages carry this file: register once, independently of Pro boot/licensing.
if (!function_exists('rankforge_mirror_uninstall_preference')) {
    function rankforge_mirror_uninstall_preference() {
        // Released Free reads the opposite flag. No new option means no consent to delete.
        $keep = empty(get_option('rankforge_delete_data_on_uninstall', 0)) ? 1 : 0;
        $stored = get_option('rankforge_keep_data_on_uninstall', null);
        if ($stored !== null && (string) $stored === (string) $keep) {
            return;
        }
        update_option('rankforge_keep_data_on_uninstall', $keep);
    }

    add_action('admin_init', 'rankforge_mirror_uninstall_preference');
    add_action('add_option_rankforge_delete_data_on_uninstall', 'rankforge_mirror_uninstall_preference');
    add_action('update_option_rankforge_delete_data_on_uninstall', 'rankforge_mirror_uninstall_preference');
}
