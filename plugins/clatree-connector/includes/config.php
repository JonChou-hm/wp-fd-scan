<?php

if (!defined('ABSPATH')) {
    exit;
}

define('CLATREE_OPT_DASHBOARD_BASE_URL', 'clatree_dashboard_base_url');

define('CLATREE_DEFAULT_DASHBOARD_BASE_URL', 'https://app.clatree.com');

function clatree_dashboard_base_url() {
    if (defined('CLATREE_DASHBOARD_BASE_URL') && CLATREE_DASHBOARD_BASE_URL !== '') {
        return rtrim(CLATREE_DASHBOARD_BASE_URL, '/');
    }

    $bundled = clatree_bundled_dashboard_url();
    if ($bundled !== '') {
        return $bundled;
    }

    $stored = get_option(CLATREE_OPT_DASHBOARD_BASE_URL, '');
    if (is_string($stored) && $stored !== '') {
        return rtrim($stored, '/');
    }

    return CLATREE_DEFAULT_DASHBOARD_BASE_URL;
}

function clatree_bundled_dashboard_url() {
    $file = plugin_dir_path(CLATREE_PLUGIN_FILE) . 'clatree-license.php';

    if (!is_readable($file)) {
        return '';
    }

    $contents = file_get_contents($file);

    if (is_string($contents) && preg_match('#clatree-dashboard:\s*(https://[A-Za-z0-9.:/_-]{4,200})#', $contents, $matches)) {
        return rtrim($matches[1], '/');
    }

    return '';
}

function clatree_has_provisioned_dashboard() {
    if (defined('CLATREE_DASHBOARD_BASE_URL') && CLATREE_DASHBOARD_BASE_URL !== '') {
        return true;
    }

    $stored = get_option(CLATREE_OPT_DASHBOARD_BASE_URL, '');

    return is_string($stored) && $stored !== '';
}

function clatree_remember_dashboard_base_url() {
    if (defined('CLATREE_DASHBOARD_BASE_URL') && CLATREE_DASHBOARD_BASE_URL !== '') {
        return;
    }

    $base = clatree_dashboard_base_url();

    if (get_option(CLATREE_OPT_DASHBOARD_BASE_URL, '') !== $base) {
        update_option(CLATREE_OPT_DASHBOARD_BASE_URL, $base, false);
    }
}
