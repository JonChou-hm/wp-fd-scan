<?php

/**
 * The plugin bootstrap file
 *
 * @link              https://webmcpworld.com
 * @since             2.0.1
 * @package           IBS_WebMCP_Gateway
 *
 * @wordpress-plugin
 * Plugin Name:       IBS WebMCP Gateway
 * Description:       IBS WebMCP Gateway is a lightweight integration plugin that enables seamless communication between web applications and Model Context Protocol (MCP) servers. It acts as a bridge, allowing web-based clients to securely connect, exchange data, and interact with MCP-compatible services in real time.
 * Version:           2.0.1
 * Author:            webmcpworld
 * Author URI:        https://webmcpworld.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       ibs-webmcp-gateway
 * Domain Path:       /languages
 */


if (!defined('WPINC')) {
    die;
}


define('IBS_WEBMCP_GATEWAY_VERSION', '2.0.1');

define('IBS_WEBMCP_GATEWAY_PLUGIN_FILE', __FILE__);
define('IBS_WEBMCP_GATEWAY_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('IBS_WEBMCP_GATEWAY_PLUGIN_URL', plugin_dir_url(__FILE__));

define('IBS_WEBMCP_GATEWAY_SLUG', 'ibs-webmcp-gateway');
define('IBS_WEBMCP_GATEWAY_NAME', 'IBS WebMCP Gateway');
define('IBS_WEBMCP_GATEWAY_REST_NAMESPACE', 'ibs-webmcp-gateway/v1');
define('IBS_WEBMCP_GATEWAY_JS_OBJECT', 'ibswebmcpGatewayData');
define(
    'IBS_WEBMCP_GATEWAY_SETTINGS_SECTION',
    'ibs_webmcp_gateway_main_section'
);



function ibs_webmcp_gateway_clear_content_cache($post_id)
{

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $type = get_post_type($post_id);

    if (!in_array($type, ['post', 'page', 'product'], true)) {
        return;
    }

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
}

add_action('save_post', 'ibs_webmcp_gateway_clear_content_cache');

require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/ibs-webmcp-gateway-helper.php';

function ibs_webmcp_gateway_activate()
{

    if (get_option('ibs_webmcp_gateway_enable') === false) {
        update_option('ibs_webmcp_gateway_enable', '1');
    }


    /*
     * Initialize WooCommerce tools on first Gateway activation.
     * Enable them automatically if WooCommerce is already active.
     * Preserve any existing administrator setting.
     */

    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $woocommerce_plugin_file = 'woocommerce/woocommerce.php';

    $woocommerce_is_active = (
        class_exists('WooCommerce') ||
        is_plugin_active($woocommerce_plugin_file)
    );

    // Support network-activated WooCommerce.
    if (
        is_multisite() &&
        function_exists('is_plugin_active_for_network') &&
        is_plugin_active_for_network($woocommerce_plugin_file)
    ) {
        $woocommerce_is_active = true;
    }

    // Add only when the option does not already exist.
    // Existing administrator preferences will be preserved.
    add_option(
        'ibs_webmcp_gateway_enable_woocommerce',
        $woocommerce_is_active ? 1 : 0,
        '',
        false
    );

    $existing = get_option('ibs_webmcp_gateway_enabled_tools');

    if (empty($existing) || !is_array($existing)) {

        if (class_exists('Ibs_Webmcp_Gateway_Tools')) {

            $ibs_webmcp_gateway_all_tools = Ibs_Webmcp_Gateway_Tools::register();
            $ibs_webmcp_gateway_tool_names = array_column(
                $ibs_webmcp_gateway_all_tools,
                'name'
            );

            update_option(
                'ibs_webmcp_gateway_enabled_tools',
                $ibs_webmcp_gateway_tool_names
            );
        }
    }

    require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR .
        'includes/class-ibs-webmcp-gateway-activator.php';

    Ibs_Webmcp_Gateway_Activator::activate();

    if (function_exists('ibs_webmcp_gateway_send_plugin_data')) {
        ibs_webmcp_gateway_send_plugin_data('ibswebmcpgateway', 'activate', get_option('admin_email'), ibs_webmcp_gateway_get_timezone());
    }
}

function ibs_webmcp_gateway_deactivate()
{

    require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway-deactivator.php';
    Ibs_Webmcp_Gateway_Deactivator::deactivate();

    if (function_exists('ibs_webmcp_gateway_send_plugin_data')) {
        ibs_webmcp_gateway_send_plugin_data('ibswebmcpgateway', 'deactivate', get_option('admin_email'), ibs_webmcp_gateway_get_timezone());
    }
}

register_activation_hook(__FILE__, 'ibs_webmcp_gateway_activate');
register_deactivation_hook(__FILE__, 'ibs_webmcp_gateway_deactivate');



require_once IBS_WEBMCP_GATEWAY_PLUGIN_DIR . 'includes/class-ibs-webmcp-gateway.php';

function ibs_webmcp_gateway_run()
{
    $plugin = new Ibs_Webmcp_Gateway();
    $plugin->run();
}

add_action('plugins_loaded', 'ibs_webmcp_gateway_run', 30);

/*
 * Add Settings link in plugins page
 */
add_filter(
    'plugin_action_links_' . plugin_basename(__FILE__),
    'ibs_webmcp_gateway_settings_link'
);

function ibs_webmcp_gateway_settings_link($links)
{

    $settings_link = sprintf(
        '<a href="%s">Settings</a>',
        admin_url(
            'admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG
        )
    );

    array_unshift(
        $links,
        $settings_link
    );

    return $links;
}

function ibs_webmcp_gateway_wc_notice()
{
    ?>
    <div class="notice notice-warning is-dismissible">
        <p>
            <?php esc_html_e(
                'WooCommerce is not installed or activated. IBS WebMCP Gateway will continue to work, but WooCommerce-specific tools are disabled until WooCommerce is available.',
                'ibs-webmcp-gateway'
            ); ?>
        </p>
    </div>
    <?php
}

function ibs_webmcp_gateway_register_notice()
{
    if (
        current_user_can('manage_options')
        && !class_exists('WooCommerce')
    ) {
        add_action(
            'admin_notices',
            'ibs_webmcp_gateway_wc_notice'
        );
    }
}

// add_action('plugins_loaded', 'ibs_webmcp_gateway_register_notice');

function ibs_webmcp_gateway_woocommerce_deactivated($plugin)
{
    if ('woocommerce/woocommerce.php' !== $plugin) {
        return;
    }

    update_option('ibs_webmcp_gateway_auto_disabling_wc_tools', 1);

    update_option('ibs_webmcp_gateway_enable_woocommerce', 0);

    Ibs_Webmcp_Gateway_Logger::log(
        'WooCommerce plugin has been deactivated. WooCommerce tools are now unavailable.',
        'WARNING'
    );
}

add_action(
    'deactivated_plugin',
    'ibs_webmcp_gateway_woocommerce_deactivated'
);

function ibs_webmcp_gateway_wc_available_notice()
{
    if (
        !class_exists('WooCommerce')
        || get_option('ibs_webmcp_gateway_enable_woocommerce')
    ) {
        return;
    }

    $screen = get_current_screen();

    $is_plugin_page = (
        $screen &&
        isset($screen->id) &&
        strpos($screen->id, IBS_WEBMCP_GATEWAY_SLUG) !== false
    );

    $settings_url = admin_url(
        'admin.php?page=' . IBS_WEBMCP_GATEWAY_SLUG
    );
    ?>
    <div class="notice notice-info is-dismissible">
        <p>
            <?php
            if ($is_plugin_page) {

                $message = sprintf(
                    /* translators: 1: Settings page URL, 2: Plugin name. */
                    __(
                        'WooCommerce is active. Enable WooCommerce tools in <a href="%1$s"><strong>%2$s</strong></a> settings if you want agents to access products, carts, and coupons.',
                        'ibs-webmcp-gateway'
                    ),
                    esc_url($settings_url),
                    esc_html(IBS_WEBMCP_GATEWAY_NAME)
                );

                echo wp_kses(
                    $message,
                    [
                        'a' => ['href' => []],
                        'strong' => [],
                    ]
                );

            } else {

                /* translators: 1: Settings page URL, 2: Plugin name. */
                $message = __(
                    'WooCommerce is active. Enable WooCommerce tools in <a href="%1$s"><strong>%2$s</strong></a> settings if you want agents to access products, carts, and coupons.',
                    'ibs-webmcp-gateway'
                );

                printf(
                    wp_kses(
                        $message,
                        [
                            'a' => ['href' => []],
                            'strong' => [],
                        ]
                    ),
                    esc_url($settings_url),
                    esc_html(IBS_WEBMCP_GATEWAY_NAME)
                );
            }
            ?>
        </p>
    </div>
    <?php
}

// add_action('admin_notices', 'ibs_webmcp_gateway_wc_available_notice');
