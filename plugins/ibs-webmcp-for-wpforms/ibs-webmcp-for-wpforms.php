<?php

/**
 * The plugin bootstrap file
 *
 * @link              https://webmcpworld.com/
 * @since             1.0.8
 * @package           IBS_WebMCP_For_WPForms
 *
 * @wordpress-plugin
 * Plugin Name:       IBS WebMCP for WPForms
 * Description:       Connect WPForms to AI. Make your forms accessible to AI agents and browser assistants, allowing them to discover, read, and submit forms on behalf of users.
 * Version:           1.0.8
 * Author:            webmcpworld
 * Author URI:        https://webmcpworld.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Requires Plugins:  wpforms-lite
 * Text Domain:       ibs-webmcp-for-wpforms
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

define('IBS_WEBMCP_FOR_WPFORMS_VERSION', '1.0.8');

define('IBS_WEBMCP_FOR_WPFORMS_PLUGIN_FILE', __FILE__);
define('IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('IBS_WEBMCP_FOR_WPFORMS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('IBS_WEBMCP_FOR_WPFORMS_API_NAMESPACE', dirname(plugin_basename(__FILE__)) . '/v1');
define('IBS_WEBMCP_FOR_WPFORMS_SLUG', 'ibs-webmcp-for-wpforms');
define('IBS_WEBMCP_FOR_WPFORMS_NAME', 'IBS WebMCP for WPForms');
define('IBS_WEBMCP_FOR_WPFORMS_OPTION_ENABLED_FORMS', 'ibs_webmcp_for_wpforms_enabled_forms');

if (!function_exists('is_plugin_active')) {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

/**
 * Check whether WPForms is active.
 * @return bool
 */
function ibs_webmcp_is_wpforms_active()
{

    return (
        is_plugin_active('wpforms-lite/wpforms.php') ||
        is_plugin_active('wpforms/wpforms.php')
    );
}

require_once plugin_dir_path(__FILE__) . 'includes/ibs-webmcp-for-wpforms-helper.php';
function ibs_webmcp_for_wpforms_activate()
{

    if (!ibs_webmcp_is_wpforms_active()) {
        update_option('ibs_webmcp_for_wpforms_error', 1);
        return;
    }

    if (function_exists('ibs_webmcp_for_wpforms_send_plugin_data')) {
        ibs_webmcp_for_wpforms_send_plugin_data('ibs-webmcp-for-wpforms', 'activate', get_option('admin_email'), ibs_webmcp_for_wpforms_get_timezone());
    }

    require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-activator.php';

    require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-logger.php';

    Ibs_Webmcp_For_Wpforms_Logger::init();

    Ibs_Webmcp_For_Wpforms_Activator::activate();
}

register_activation_hook(__FILE__, 'ibs_webmcp_for_wpforms_activate');

function ibs_webmcp_for_wpforms_force_deactivate()
{

    if (!get_option('ibs_webmcp_for_wpforms_error')) {
        return;
    }

    if (ibs_webmcp_is_wpforms_active()) {
        return;
    }

    deactivate_plugins(plugin_basename(__FILE__));
}

add_action('admin_init', 'ibs_webmcp_for_wpforms_force_deactivate');

function ibs_webmcp_for_wpforms_deactivate()
{

    if (function_exists('ibs_webmcp_for_wpforms_send_plugin_data')) {
        ibs_webmcp_for_wpforms_send_plugin_data('ibs-webmcp-for-wpforms', 'deactivate', get_option('admin_email'), ibs_webmcp_for_wpforms_get_timezone());
    }

    require_once IBS_WEBMCP_FOR_WPFORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-wpforms-deactivator.php';

    Ibs_Webmcp_For_Wpforms_Deactivator::deactivate();
}

register_deactivation_hook(__FILE__, 'ibs_webmcp_for_wpforms_deactivate');

function ibs_webmcp_for_wpforms_admin_notice()
{

    if (!get_option('ibs_webmcp_for_wpforms_error')) {
        return;
    }

    echo '<div class="notice notice-error is-dismissible">';
    echo '<p>';
    echo '<strong>IBS WebMCP for WPForms:</strong> ';
    echo 'Plugin not activated because ';
    echo '<strong>WPForms is not active</strong>.';
    echo '</p>';
    echo '</div>';

    delete_option('ibs_webmcp_for_wpforms_error');
}

add_action('admin_notices', 'ibs_webmcp_for_wpforms_admin_notice');


function ibs_webmcp_for_wpforms_detect_wpforms_deactivation($plugin, $network_wide)
{

    if (
        'wpforms-lite/wpforms.php' === $plugin ||
        'wpforms/wpforms.php' === $plugin
    ) {
        set_transient('ibs_webmcp_for_wpforms_deactivated', true, 30);
    }
}

add_action('deactivated_plugin', 'ibs_webmcp_for_wpforms_detect_wpforms_deactivation', 10, 2);

function ibs_webmcp_for_wpforms_deactivate_self_after_wpforms()
{
    if (
        !get_transient(
            'ibs_webmcp_for_wpforms_deactivated'
        )
    ) {
        return;
    }

    deactivate_plugins(
        plugin_basename(__FILE__)
    );

    set_transient(
        'ibs_webmcp_for_wpforms_deactivated_notice',
        true,
        30
    );

    delete_transient(
        'ibs_webmcp_for_wpforms_deactivated'
    );
}

add_action(
    'admin_init',
    'ibs_webmcp_for_wpforms_deactivate_self_after_wpforms'
);


function ibs_webmcp_for_wpforms_deactivated_notice()
{

    if (
        !get_transient(
            'ibs_webmcp_for_wpforms_deactivated_notice'
        )
    ) {
        return;
    }

    echo '<div class="notice notice-warning is-dismissible">';
    echo '<p>';
    echo '<strong>IBS WebMCP for WPForms:</strong> ';
    echo 'Plugin deactivated because ';
    echo '<strong>WPForms was deactivated</strong>.';
    echo '</p>';
    echo '</div>';

    delete_transient(
        'ibs_webmcp_for_wpforms_deactivated_notice'
    );
}

add_action(
    'admin_notices',
    'ibs_webmcp_for_wpforms_deactivated_notice'
);


function ibs_webmcp_for_wpforms_run()
{

    require plugin_dir_path(__FILE__) . 'includes/class-ibs-webmcp-for-wpforms.php';

    $plugin = new IBS_WebMCP_For_WPForms();

    $plugin->run();
}

function ibs_webmcp_for_wpformsinit_plugin()
{

    if (!ibs_webmcp_is_wpforms_active()) {
        return;
    }

    ibs_webmcp_for_wpforms_run();
}

add_action('plugins_loaded', 'ibs_webmcp_for_wpformsinit_plugin');

add_action('admin_head', 'ibs_webmcp_for_wpformshide_wpforms_branding');

function ibs_webmcp_for_wpformshide_wpforms_branding()
{
    $screen = get_current_screen();

    if (
        !$screen ||
        $screen->id !== 'wpforms_page_webmcpfy-wpforms'
    ) {
        return;
    }
}

/*
 * Add Settings link in plugins page
 */
add_filter(
    'plugin_action_links_' . plugin_basename(__FILE__),
    'ibs_webmcp_for_wpforms_settings_link'
);

function ibs_webmcp_for_wpforms_settings_link($links)
{

    $settings_link = sprintf(
        '<a href="%s">Settings</a>',
        admin_url(
            'admin.php?page=ibs-webmcp-for-wpforms'
        )
    );

    array_unshift(
        $links,
        $settings_link
    );

    return $links;
}
