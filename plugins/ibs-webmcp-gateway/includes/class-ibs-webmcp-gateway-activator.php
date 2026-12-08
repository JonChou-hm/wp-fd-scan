<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * Fired during plugin activation
 *
 * @link       https://www.ibsofts.com
 * @since      2.0.1
 *
 * @package    IBS_Webmcp_Gateway
 * @subpackage IBS_Webmcp_Gateway/includes
 */

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      2.0.1
 * @package    IBS_Webmcp_Gateway
 * @subpackage IBS_Webmcp_Gateway/includes
 * @author     ibsofts
 */
class Ibs_Webmcp_Gateway_Activator
{
    /**
     * Short Description. (use period)
     *
     * Long Description.
     *
     * @since    2.0.1
     */
    public static function activate()
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        if (!get_option('wmc_settings')) {
            add_option(
                'wmc_settings',
                [
                    'enabled' => true,
                    'api_key' => '',
                    'namespace' => IBS_WEBMCP_GATEWAY_REST_NAMESPACE,
                    'enabled_tools' => ['posts', 'woocommerce'],
                ]
            );
        }

        update_option('wmc_version', IBS_WEBMCP_GATEWAY_VERSION);

        flush_rewrite_rules();
    }
}
