<?php

if (!defined('ABSPATH')) {
    exit;
}
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://www.ibsofts.com/
 * @since      1.0.8
 *
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    IBS_WebMCP_For_WPForms
 * @subpackage IBS_WebMCP_For_WPForms/public
 * @author     ibsofts
 */
class Ibs_Webmcp_For_Wpforms_Public
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.8
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.8
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.8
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
     * @since    1.0.8
     */
    public function enqueue_styles()
    {

        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Ibs_Webmcp_For_Wpforms_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Ibs_Webmcp_For_Wpforms_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */

        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/ibs-webmcp-for-wpforms-public.css', array(), $this->version, 'all');

    }

    public function enqueue_scripts()
    {
        wp_enqueue_script(
            $this->plugin_name,
            plugin_dir_url(__FILE__) . 'js/ibs-webmcp-for-wpforms-public.js',
            array('jquery'),
            $this->version,
            true
        );

        wp_localize_script(
            $this->plugin_name,
            'webmcpfyWPFormsData',
            array(
                'manifest_url' => esc_url_raw(rest_url('ibs-webmcp-for-wpforms/v1/manifest')),
                'execute_url' => esc_url_raw(rest_url('ibs-webmcp-for-wpforms/v1/execute')),
                'location' => get_site_url(),
            )
        );

    }


}
