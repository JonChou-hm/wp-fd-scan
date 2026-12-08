<?php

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
 * @since      1.0.8
 *
 * @package    IBS_WebMCP_For_WPForms
 */

// If uninstall not called from WordPress, then exit.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/*
 * Delete plugin options.
 */
delete_option('ibs_webmcp_for_wpforms_error');

/*
 * Delete plugin transients.
 */
delete_transient('ibs_webmcp_for_wpforms_cache');
delete_transient('ibs_webmcp_for_wpforms_deactivated');

/*
 * Clear site transients for multisite compatibility.
 */
delete_site_transient('ibs_webmcp_for_wpforms_cache');
delete_site_transient('ibs_webmcp_for_wpforms_deactivated');

require_once plugin_dir_path(__FILE__) . 'includes/ibs-webmcp-for-wpforms-helper.php';
if (function_exists('ibs_webmcp_for_wpforms_send_plugin_data')) {
    ibs_webmcp_for_wpforms_send_plugin_data('ibs-webmcp-for-wpforms', 'uninstall', get_option('admin_email'), ibs_webmcp_for_wpforms_get_timezone());
}
