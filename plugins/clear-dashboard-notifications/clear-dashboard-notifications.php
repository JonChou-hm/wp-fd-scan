<?php
/*
Plugin Name: Clear Dashboard Notifications
Description: This plugin helps to clear all unwanted notifications from your WordPress dashboard, making it cleaner with a single click.
Version: 1.0
Author: Nikson P J
Author URI: https://www.linkedin.com/in/nikson-pj/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

// Remove all admin notices
function cdn_clear_admin_notifications() {
    remove_all_actions('admin_notices');
    remove_all_actions('all_admin_notices');
}
add_action('admin_init', 'cdn_clear_admin_notifications');

// Remove welcome panel
remove_action('welcome_panel', 'wp_welcome_panel');

// Optionally, remove WordPress update notifications
function cdn_disable_update_nag() {
    remove_action( 'admin_notices', 'update_nag', 3 );
}
add_action('admin_menu', 'cdn_disable_update_nag');
