<?php

/**
 * Plugin Name:       User Profile Shortcode Display
 * Description:       This plugin displays user information for the current logged-in user or any other specified user using customizable shortcodes. It's designed to easily show user profiles anywhere on your site by simply inserting a shortcode.
 * Version:           1.1
 * Requires at least: 4.9
 * Requires PHP:      7.4
 * Author:            Galaxy Weblinks
 * Author URI:        https://www.galaxyweblinks.com/
 * License:           GPLv2
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       user-profile-shortcode-display
 */

if (! defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Define constants for plugin path and URL
 */
if (!defined('USERPRSH_PLUGINURL')) {
    define('USERPRSH_PLUGINURL', plugin_dir_url(__FILE__));
}

if (!defined('USERPRSH_BASENAME')) {
    define('USERPRSH_BASENAME', plugin_basename(__FILE__));
}

if (!defined('USERPRSH_PLUGINPATH')) {
    define('USERPRSH_PLUGINPATH', plugin_dir_path(__FILE__));
}

if (!defined('USERPRSH_VERSION')) {
    define('USERPRSH_VERSION', '1.1');
}

if (!class_exists('USERPRSH_Admin')) {

    class USERPRSH_Main
    {
        /**
        * construct
        */
        public function __construct(){   
            add_action( 'admin_menu', array( $this, 'userprsh_plugin_admin_menu' ) ); // Add admin menu page
            add_action( 'plugins_loaded', array($this, 'userprsh_loaded_profile')); // Use plugins_loaded for shortcode registration
            add_action( 'admin_enqueue_scripts', array($this,'userprsh_admin_enqueue_scripts')); // Enqueue admin scripts and styles
            add_filter( 'plugin_action_links', array($this, 'userprsh_add_plugin_action_links'), 10, 2);
        }

        /**
        * Adds the plugin's settings page to the WordPress admin menu.
        */
        public function userprsh_loaded_profile(){
            include_once USERPRSH_PLUGINPATH. 'includes/userprsh-loaded-main.php';
            $obj = new USERPRSH_Admin();
            $obj->userprsh_profile_shortcodes_init();
        }
        

        /**
        * Adds the plugin's settings page to the WordPress admin menu.
        */
        public function userprsh_plugin_admin_menu(){
            add_options_page(
                'User Profile Shortcode Display',
                'User Profile Shortcode Display',
                'manage_options',
                'userprsh-page',
                 array( $this, 'userprsh_admin_settings_page' )
            );
        }

        /**
        * Enqueues admin-specific scripts and styles.
        */
        public function userprsh_admin_enqueue_scripts(){
            wp_register_style( 'userprsh_admin_css', USERPRSH_PLUGINURL . '/assets/css/userprsh_admin.css', FALSE, '1.1' );
            wp_enqueue_style( 'userprsh_admin_css' );
        }

        /**
        * Add Settings Link on action list.
        */
        public function userprsh_add_plugin_action_links( $links, $plugin_file ) {
            if( USERPRSH_BASENAME == $plugin_file ){
                $settings_ui_links = sprintf( '<a href="%s">%s</a>', admin_url( 'options-general.php?page=userprsh-page' ), __( 'Settings', 'user-profile-shortcode-display' ) );
                array_unshift( $links, $settings_ui_links );
            }
            return $links;
        }

        /**
        * Displays the content of the plugin's settings page.
        */
        public function userprsh_admin_settings_page() {
            include_once USERPRSH_PLUGINPATH. 'includes/userprsh-setting-page.php';
        }
    }

    new USERPRSH_Main();
}
