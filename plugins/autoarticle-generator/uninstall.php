<?php
// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('autoarticle_settings');

// Delete user meta data
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('autoarticle_membership_email', 'autoarticle_password', 'autoarticle_topics', 'autoarticle_writing_style', 'autoarticle_image_style')");

// Drop custom tables
$scheduled_table = $wpdb->prefix . 'autoarticle_scheduled';
$usage_table = $wpdb->prefix . 'autoarticle_usage';

$wpdb->query("DROP TABLE IF EXISTS $scheduled_table");
$wpdb->query("DROP TABLE IF EXISTS $usage_table");

// Clear any transients
delete_transient('autoarticle_activation_redirect');
delete_transient('autoarticle_*'); 