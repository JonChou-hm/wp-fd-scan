<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$plugin_slug = basename(dirname(__FILE__));

$options = [
    $plugin_slug . '_tracking_enabled',
    $plugin_slug . '_tracking_last_declined',
    $plugin_slug . '_install_id',
    $plugin_slug . '_menu_type',
    $plugin_slug . '_tracking_notice_dismissed',
    $plugin_slug . '_do_activation_redirect'
];

foreach ($options as $option) {
    delete_option($option);
}