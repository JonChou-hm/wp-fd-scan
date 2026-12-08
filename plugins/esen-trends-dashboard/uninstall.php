<?php
/**
 * Uninstall Esen Trends Dashboard
 *
 * @package     Esen_Trends_Dashboard
 * @author      Kemal CIZOĞLU
 * @copyright   2023
 * @license     GPL-2.0+
 * @since       1.0.0
 */

// If uninstall not called from WordPress, then exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete options created by plugin
delete_option('esen_gt_default_country');
delete_option('esen_gt_show_in_dashboard');
delete_option('esen_gt_show_in_posts');
delete_option('esen_gt_dashboard_widget_options');

// Clear any cached data (transients)
// Desteklenen ülke kodları - helper-functions.php içinde tanımlanan ülkeler
$esen_gt_country_codes = array('TR', 'US', 'DE', 'FR', 'GB', 'JP', 'IN', 'BR', 'CA', 'AU');

// Her bir ülke için transient'i temizle
foreach ($esen_gt_country_codes as $esen_gt_code) {
    delete_transient('esen_gt_trends_' . $esen_gt_code);
}

// Clear any post meta stored by the plugin
delete_post_meta_by_key('_esen_gt_country_code'); 