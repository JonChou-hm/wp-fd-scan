<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://https://www.ibsofts.com
 * @since      2.0.1
 *
 * @package    Ibs_WebMCP_Gateway
 * @subpackage Ibs_WebMCP_Gateway/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Ibs_WebMCP_Gateway
 * @subpackage Ibs_WebMCP_Gateway/public
 * @author     ibsofts
 */
class Ibs_Webmcp_Gateway_Public
{
    /**
     * The ID of this plugin.
     *
     * @since    2.0.1
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    2.0.1
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    2.0.1
     * @param      string    $plugin_name       The name of the plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

    }

    /**
     * Register the stylesheets for the public-facing side of the site.
     *
     * @since    2.0.1
     */
    public function enqueue_styles()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Ibs_Webmcp_Gateway_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Ibs_Webmcp_Gateway_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/ibs-webmcp-gateway-public.css', array(), $this->version, 'all');

    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     *
     * @since    2.0.1
     */
    public function enqueue_scripts()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Ibs_Webmcp_Gateway_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Ibs_Webmcp_Gateway_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        // Do not load Gateway functionality when the Gateway is disabled.
        if (!(bool) get_option('ibs_webmcp_gateway_enable', 0)) {
            return;
        }

        wp_enqueue_script(
            $this->plugin_name,
            plugin_dir_url(__FILE__) . 'js/ibs-webmcp-gateway-public.js',
            array('jquery'),
            $this->version,
            true
        );


        $store_api_available = function_exists('WC') && class_exists('WC_Cart');

        wp_localize_script(
            $this->plugin_name,
            IBS_WEBMCP_GATEWAY_JS_OBJECT,
            array(
                // Existing WebMCP API URLs.
                'manifest_url' => esc_url_raw(
                    rest_url(
                        IBS_WEBMCP_GATEWAY_REST_NAMESPACE . '/manifest'
                    )
                ),
                'execute_url' => esc_url_raw(
                    rest_url(
                        IBS_WEBMCP_GATEWAY_REST_NAMESPACE . '/execute'
                    )
                ),

                // WooCommerce Store API configuration.
                'store_api_base_url' => $store_api_available
                    ? esc_url_raw(
                        rest_url('wc/store/v1')
                    )
                    : '',

                'store_api_nonce' => $store_api_available
                    ? wp_create_nonce('wc_store_api')
                    : '',
            )
        );

    }

}
