<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://webmcpworld.com/
 * @since             1.0.7
 * @package           IBS_WebMCP_For_Ninja_Forms
 *
 * @wordpress-plugin
 * Plugin Name:       IBS WebMCP for Ninja Forms
 * Description:       Bridge Ninja Forms to AI. Allow AI agents and browser assistants to securely discover, read, and submit your web forms automatically.
 * Version:           1.0.7
 * Author:            webmcpworld
 * Author URI:        https://webmcpworld.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Requires Plugins:  ninja-forms
 * Text Domain:       ibs-webmcp-for-ninja-forms
 * Domain Path:       /languages
 */

/**
 * Currently plugin version.
 * Start at version 1.0.7 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

define('IBS_WEBMCP_FOR_NINJA_FORMS_VERSION', '1.0.7');
define('IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_FILE', __FILE__);
define('IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE', dirname(plugin_basename(__FILE__)) . '/v1');
define('IBS_WEBMCP_FOR_NINJA_FORMS_SLUG', 'ibs-webmcp-for-ninja-forms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_NAME', 'IBS WebMCP For Ninja Forms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_JS_OBJECT', 'ibsWebmcpForNinjaForms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_SETTINGS_SECTION', 'ibs_webmcp_for_ninja_forms_main_section');
define('IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ERROR', 'ibs_webmcp_for_ninja_forms_error');
define('IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED', 'ibs_webmcp_for_ninja_forms_deactivated');
define('IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED_NOTICE', 'ibs_webmcp_for_ninja_forms_deactivated_notice');
define('IBS_WEBMCP_FOR_NINJA_FORMS_PREFIX', 'ibs_webmcp_for_ninja_forms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_NONCE_ACTION', 'ibs_webmcp_for_ninja_forms_nonce');
define('IBS_WEBMCP_FOR_NINJA_FORMS_PARENT_MENU', 'ninja-forms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_PARENT_PLUGIN', 'Ninja Forms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ENABLED_FORMS', 'ibs_webmcp_for_ninja_forms_enabled_forms');
define('IBS_WEBMCP_FOR_NINJA_FORMS_CACHE_KEY', 'ibs_webmcp_for_ninja_forms_cache');
define('IBS_WEBMCP_FOR_NINJA_FORMS_LOGS', 'ibs-webmcp-for-ninja-forms-logs');

function ibs_webmcp_is_ninja_forms_active()
{
    return (
        is_plugin_active('ninja-forms/ninja-forms.php') ||
        class_exists('Ninja_Forms')
    );
}
require_once plugin_dir_path(__FILE__) . 'includes/ibs-webmcp-for-ninja-forms-helper.php';
function ibs_webmcp_for_ninja_forms_activate()
{
    if (!ibs_webmcp_is_ninja_forms_active()) {
        update_option(IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ERROR, 1);
        return;
    }

    if (function_exists('ibs_webmcp_for_ninja_forms_send_plugin_data')) {
        ibs_webmcp_for_ninja_forms_send_plugin_data('ibs-webmcp-for-ninja-forms', 'activate', get_option('admin_email'), ibs_webmcp_for_ninja_forms_get_timezone());
    }

    require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-activator.php';
    IBS_Webmcp_For_Ninja_Forms_Activator::activate();
}

function ibs_webmcp_for_ninja_forms_force_deactivate()
{

    if (!get_option(IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ERROR)) {
        return;
    }

    if (ibs_webmcp_is_ninja_forms_active()) {
        return;
    }

    deactivate_plugins(IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_FILE);
}
add_action('admin_init', 'ibs_webmcp_for_ninja_forms_force_deactivate');

function ibs_webmcp_for_ninja_forms_deactivate()
{
    if (function_exists('ibs_webmcp_for_ninja_forms_send_plugin_data')) {
        ibs_webmcp_for_ninja_forms_send_plugin_data('ibs-webmcp-for-ninja-forms', 'deactivate', get_option('admin_email'), ibs_webmcp_for_ninja_forms_get_timezone());
    }

    require_once IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms-deactivator.php';
    IBS_Webmcp_For_Ninja_Forms_Deactivator::deactivate();
}

register_activation_hook(IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_FILE, 'ibs_webmcp_for_ninja_forms_activate');
register_deactivation_hook(IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_FILE, 'ibs_webmcp_for_ninja_forms_deactivate');

/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */
require IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_DIR . 'includes/class-ibs-webmcp-for-ninja-forms.php';

/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * then kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.7
 */
function ibs_webmcp_for_ninja_forms_run()
{

    $plugin = new IBS_WebMCP_For_Ninja_Forms();
    $plugin->run();

}
ibs_webmcp_for_ninja_forms_run();

function ibs_webmcp_for_ninja_forms_admin_notice()
{

    if (!get_option(IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ERROR)) {
        return;
    }

    echo '<div class="notice notice-error is-dismissible">';
    echo '<p>';
    echo '<strong>' . esc_html(IBS_WEBMCP_FOR_NINJA_FORMS_NAME) . ':</strong> ';
    echo 'Plugin not activated because ';
    echo '<strong>Ninja Forms is not active</strong>.';
    echo '</p>';
    echo '</div>';

    delete_option(IBS_WEBMCP_FOR_NINJA_FORMS_OPTION_ERROR);
}

add_action('admin_notices', 'ibs_webmcp_for_ninja_forms_admin_notice');

function ibs_webmcp_for_ninja_forms_detect_ninja_forms_deactivation($plugin, $network_wide)
{
    if ('ninja-forms/ninja-forms.php' === $plugin) {
        set_transient(IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED, true, 30);
    }
}

add_action('deactivated_plugin', 'ibs_webmcp_for_ninja_forms_detect_ninja_forms_deactivation', 10, 2);

function ibs_webmcp_for_ninja_forms_deactivate_self_after_ninja_forms()
{
    if (!get_transient(IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED)) {
        return;
    }

    deactivate_plugins(IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_FILE);
    set_transient(IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED_NOTICE, true, 30);
    delete_transient(IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED);
}

add_action('admin_init', 'ibs_webmcp_for_ninja_forms_deactivate_self_after_ninja_forms');

function ibs_webmcp_for_ninja_forms_deactivated_notice()
{

    if (!get_transient(IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED_NOTICE)) {
        return;
    }

    echo '<div class="notice notice-warning is-dismissible">';
    echo '<p>';
    echo '<strong>' . esc_html(IBS_WEBMCP_FOR_NINJA_FORMS_NAME) . ':</strong> ';
    echo 'Plugin deactivated because ';
    echo '<strong>Ninja Forms was deactivated</strong>.';
    echo '</p>';
    echo '</div>';

    delete_transient(IBS_WEBMCP_FOR_NINJA_FORMS_TRANSIENT_DEACTIVATED_NOTICE);
}


add_action('admin_notices', 'ibs_webmcp_for_ninja_forms_deactivated_notice');

add_filter('plugin_action_links_' . IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_BASENAME, 'ibs_webmcp_for_ninja_forms_settings_link');

function ibs_webmcp_for_ninja_forms_settings_link($links)
{
    $plugin_file = 'ibs-webmcp-for-ninja-forms/ibs-webmcp-for-ninja-forms.php';

    $active_plugins = (array) get_option('active_plugins', []);

    $network_plugins = (array) get_site_option('active_sitewide_plugins', []);

    if (
        !in_array($plugin_file, $active_plugins, true) &&
        !isset($network_plugins[$plugin_file])
    ) {
        return $links;
    }

    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        esc_url(admin_url('admin.php?page=' . IBS_WEBMCP_FOR_NINJA_FORMS_SLUG)),
        __('Settings', 'ibs-webmcp-for-ninja-forms')
    );

    array_unshift($links, $settings_link);

    return $links;
}
