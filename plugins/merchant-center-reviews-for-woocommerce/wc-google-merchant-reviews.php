<?php
/**
 * Legacy bootstrap for installs that activated the pre-1.0.9 main file.
 *
 * The plugin's main file was renamed to match the WordPress.org slug. Existing
 * sites may still have this old path stored in the active_plugins option, so
 * keep this loader and migrate the active path to the new main file.
 */

if (!defined('ABSPATH')) {
    exit;
}

$brumigmcreview_legacy_file = function_exists('plugin_basename') ? plugin_basename(__FILE__) : 'merchant-center-reviews-for-woocommerce/wc-google-merchant-reviews.php';
$brumigmcreview_new_file    = function_exists('plugin_basename') ? plugin_basename(__DIR__ . '/merchant-center-reviews-for-woocommerce.php') : 'merchant-center-reviews-for-woocommerce/merchant-center-reviews-for-woocommerce.php';

if (function_exists('get_option') && function_exists('update_option')) {
    $brumigmcreview_active_plugins = (array) get_option('active_plugins', array());
    $brumigmcreview_legacy_index   = array_search($brumigmcreview_legacy_file, $brumigmcreview_active_plugins, true);

    if ($brumigmcreview_legacy_index !== false) {
        if (!in_array($brumigmcreview_new_file, $brumigmcreview_active_plugins, true)) {
            $brumigmcreview_active_plugins[$brumigmcreview_legacy_index] = $brumigmcreview_new_file;
        } else {
            unset($brumigmcreview_active_plugins[$brumigmcreview_legacy_index]);
        }

        update_option('active_plugins', array_values($brumigmcreview_active_plugins));
    }
}

if (function_exists('is_multisite') && is_multisite() && function_exists('get_site_option') && function_exists('update_site_option')) {
    $brumigmcreview_network_plugins = (array) get_site_option('active_sitewide_plugins', array());

    if (isset($brumigmcreview_network_plugins[$brumigmcreview_legacy_file])) {
        if (!isset($brumigmcreview_network_plugins[$brumigmcreview_new_file])) {
            $brumigmcreview_network_plugins[$brumigmcreview_new_file] = $brumigmcreview_network_plugins[$brumigmcreview_legacy_file];
        }

        unset($brumigmcreview_network_plugins[$brumigmcreview_legacy_file]);
        update_site_option('active_sitewide_plugins', $brumigmcreview_network_plugins);
    }
}

require_once __DIR__ . '/merchant-center-reviews-for-woocommerce.php';
