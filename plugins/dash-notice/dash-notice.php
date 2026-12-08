<?php
/*
 * Plugin Name: Dash Notice
 * Plugin URI: https://wordpress.org/plugins/dash-notice/
 * Description: Dash Notice allows users with access to dashboard to publish notice(s) for other members to read. It works in backend only.
 * Version: 1.2
 * Author: Paritosh Bhatia
 * Author URI: http://yopers.com/dashnotice
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Adds a widget to the dashboard.
 */
function dash_notice_dashboard_widget()
{
    wp_add_dashboard_widget(
        'dash_notice_dashboard_widget',         // Widget slug
        'Dash Notice',                          // Title
        'dash_notice_dashboard_widget_function' // Display function
    );
}

add_action('wp_dashboard_setup', 'dash_notice_dashboard_widget');

/**
 * Create the function to output the contents of our Dashboard Widget.
 */
function dash_notice_dashboard_widget_function()
{
    $uniqueKey = esc_attr(get_option('dash-notice-unique-key'));
    if (isset($uniqueKey) && $uniqueKey != '') {
        include_once 'admin/widget/dash-widget.html';
    } else {
        include_once 'admin/widget/dash-widget-setup.html';
    }
}

/**
 * Creates plugin settings menu
 */
add_action('admin_menu', 'dash_notice_plugin_menu');

function dash_notice_plugin_menu()
{
    // Creates new sub-level menu
    $page = add_submenu_page('options-general.php', 'Dash Notice Settings', 'Dash Notice', 'administrator',
        'dash-notice-settings', 'dash_notice_plugin_settings_page');

    // Call register settings function
    add_action('admin_init', 'dash_notice_plugin_menu_register_settings');

    /* Using registered $page handle to hook script load */
    add_action('admin_print_scripts-' . $page, 'dash_notice_admin_scripts');
    add_action('admin_enqueue_scripts', 'dash_chat_load_scripts');
}

function dash_chat_load_scripts($hook)
{

    if ($hook != 'index.php')
        return;

    if (is_account_configured()) {
        wp_enqueue_script('io-script');
        wp_enqueue_script('dash-widget-script');
    }
}

function dash_notice_admin_scripts()
{
    /*
     * It will be called only on your plugin admin page, enqueue our script here
     */
    if (!is_account_configured()) {
        wp_enqueue_script('io-script');
        wp_enqueue_script('dash-settings-script');
    }
}

function dash_notice_plugin_menu_register_settings()
{
    // Register our settings
    register_setting('dash-notice-settings-group', 'dash-notice-unique-name');
    register_setting('dash-notice-settings-group', 'dash-notice-unique-key');
    register_setting('dash-notice-settings-group', 'dash-notice-unique-url');

    /* Register our script. */
    wp_register_script('io-script', plugins_url('js/io-minified.js', __FILE__));
    wp_register_script('dash-settings-script', plugins_url('js/dash-settings.js', __FILE__));
    wp_register_script('dash-widget-script', plugins_url('js/dash-widget.js', __FILE__), array(), false, true);

}

function dash_notice_plugin_settings_page()
{
    if (is_account_configured()) {
        include_once 'admin/settings/dash-setup-complete.html';
    } else {
        include_once 'admin/settings/dash-settings.html';
    }
}

function is_account_configured()
{
    // Check other values as well i.e. url, and name field too
    $uniqueKey = esc_attr(get_option('dash-notice-unique-key'));

    if (isset($uniqueKey) && $uniqueKey != '') {
        return true;
    } else {
        return false;
    }
}
