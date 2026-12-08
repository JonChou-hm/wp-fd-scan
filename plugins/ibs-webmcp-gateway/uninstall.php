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
 * @link       https://https://www.ibsofts.com
 * @since      2.0.1
 *
 * @package    Ibs_Webmcp_Gateway
 */

// If uninstall not called from WordPress, then exit.

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('ibs_webmcp_gateway_enable');
delete_option('ibs_webmcp_gateway_enabled_tools');
delete_option('ibs_webmcp_gateway_enable_woocommerce');
delete_option('ibs_webmcp_gateway_enable_logs');
delete_option('ibs_webmcp_gateway_rate_limit');
delete_option('ibs_webmcp_gateway_rate_window');
delete_option('ibs_webmcp_gateway_logs');



global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    "DELETE FROM {$wpdb->options}
     WHERE option_name LIKE '_transient_webmcp_%'
     OR option_name LIKE '_transient_timeout_webmcp_%'"
);

// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:enable WordPress.DB.DirectDatabaseQuery.NoCaching


require_once plugin_dir_path(__FILE__) . 'includes/ibs-webmcp-gateway-helper.php';
if (function_exists('ibs_webmcp_gateway_send_plugin_data')) {
    ibs_webmcp_gateway_send_plugin_data('ibswebmcpgateway', 'uninstall', get_option('admin_email'), ibs_webmcp_gateway_get_timezone());
}
