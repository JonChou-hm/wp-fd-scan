<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.7
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    IBS_WebMCP_For_Ninja_Forms
 * @subpackage IBS_WebMCP_For_Ninja_Forms/public
 * @author     ibsofts
 */
class IBS_Webmcp_For_Ninja_Forms_Public
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.7
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.7
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.7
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
     * @since    1.0.7
     */
    public function enqueue_styles()
    {
        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/ibs-webmcp-for-ninja-forms-public.css', array(), $this->version, 'all');

    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     *
     * @since    1.0.7
     */
    public function enqueue_scripts()
    {
        $script_handle = $this->plugin_name;

        wp_enqueue_script(
            $script_handle,
            IBS_WEBMCP_FOR_NINJA_FORMS_PLUGIN_URL . 'public/js/ibs-webmcp-for-ninja-forms-public.js',
            array('jquery'),
            $this->version,
            true
        );

        wp_localize_script(
            $script_handle,
            IBS_WEBMCP_FOR_NINJA_FORMS_JS_OBJECT,
            array(
                'manifest_url' => rest_url(
                    IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE . '/manifest'
                ),
                'tools_url' => rest_url(
                    IBS_WEBMCP_FOR_NINJA_FORMS_API_NAMESPACE . '/tools'
                ),
                'nonce' => wp_create_nonce('wp_rest'),
            )
        );
    }

}
