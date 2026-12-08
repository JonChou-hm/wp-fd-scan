<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Fired when the plugin is uninstalled.
 *
 * When populating this file, consider the following flow
 * of control:
 *
 * - This method should be static
 * - Check if the $_REQUEST content actually is the plugin name
 * - Run an admin referrer check to make sure it goes through authentication
 * - Verify the output of $_GET makes sense
 * - Repeat with other user roles. Best directly by using the links/query string parameters.
 * - Repeat things for multisite. Once for a single site in the network, once sitewide.
 *
 * This file may be updated more in future version of the Boilerplate; however, this is the
 * general skeleton and outline for how the file should work.
 *
 * For more information, see the following discussion:
 * https://github.com/tommcfarlin/WordPress-Plugin-Boilerplate/pull/123#issuecomment-28541913
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.7
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 */

// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('ibs_webmcp_for_ninja_forms_enabled_forms');
delete_option('ibs_webmcp_for_ninja_forms_enabled_count');
delete_option('ibs_webmcp_for_ninja_forms_error');
delete_option('ibs_webmcp_for_ninja_forms_last_refresh');

require_once plugin_dir_path(__FILE__) . 'includes/ibs-webmcp-for-ninja-forms-helper.php';
if (function_exists('ibs_webmcp_for_ninja_forms_send_plugin_data')) {
    ibs_webmcp_for_ninja_forms_send_plugin_data('ibs-webmcp-for-ninja-forms', 'uninstall', get_option('admin_email'), ibs_webmcp_for_ninja_forms_get_timezone());
}
