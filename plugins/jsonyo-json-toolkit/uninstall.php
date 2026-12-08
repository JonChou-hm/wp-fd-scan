<?php
/**
 * Uninstall handler — runs only when the plugin is deleted via wp-admin.
 *
 * jsonyo stores nothing in the database (zero options, zero tables, zero
 * usermeta). This file exists for forward-compatibility and to comply with
 * the WordPress.org plugin guidelines.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
