<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// If uninstall is not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit();
}

unregister_setting('dash-notice-settings-group', 'dash-notice-unique-name');
unregister_setting('dash-notice-settings-group', 'dash-notice-unique-key');
unregister_setting('dash-notice-settings-group', 'dash-notice-unique-url');

delete_option('dash-notice-unique-name');
delete_option('dash-notice-unique-key');
delete_option('dash-notice-unique-url');