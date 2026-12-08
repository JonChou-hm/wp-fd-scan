<?php

 /*
 * Plugin Name:       Sleek Elementor Addon
 * Plugin URI:        https://wordpress.org/plugins/search/sleek-elementor-addon
 * Description:       Sleek Elementor Addon provides custom Elementor widgets with modern designs, allowing users to enhance their websites with ease.
 * Version:           1.0.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Elenova Digital
 * Author URI:        https://elenovadigital.com/
 * License:           GPL-3.0 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       sleek-elementor-addon
 * Requires Plugins:  elementor
 * Domain Path:       /languages
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SLEEK_EA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SLEEK_EA_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include necessary files
function sleek_ea_include_files() {
    require_once SLEEK_EA_PLUGIN_DIR . 'admin/admin-functions.php'; // First, include admin functions
    require_once SLEEK_EA_PLUGIN_DIR . 'admin/admin-general.php';
    require_once SLEEK_EA_PLUGIN_DIR . 'admin/admin-widgets.php';
    require_once SLEEK_EA_PLUGIN_DIR . 'admin/admin-global.php';
    require_once SLEEK_EA_PLUGIN_DIR . 'admin/admin-integrations.php';
}
add_action('admin_init', 'sleek_ea_include_files');


// Include main class
require_once SLEEK_EA_PLUGIN_DIR . 'includes/class-sleek-elementor-addon.php';

function sleek_elementor_addon_enqueue_styles() {
    $version = filemtime(plugin_dir_path(__FILE__) . '/assets/css/style.css');
    wp_enqueue_style('sleek-elementor-addon-style', plugins_url('/assets/css/style.css', __FILE__), array(), $version);
}

add_action('wp_enqueue_scripts', 'sleek_elementor_addon_enqueue_styles');


// Enqueue admin styles & scripts
function sleek_admin_assets($hook) {
    if (strpos($hook, 'sleek-ea') === false) {
        return;
    }

    // Admin CSS
    wp_enqueue_style(
        'sleek-admin-style',
        SLEEK_EA_PLUGIN_URL . 'assets/css/admin-style.css',
        [],
        '1.0.0'
    );

    // Admin JavaScript
    wp_enqueue_script(
        'sleek-admin-script',
        SLEEK_EA_PLUGIN_URL . 'assets/js/admin-script.js',
        ['jquery'],
        '1.0.0',
        true
    );

    // Enqueue Google Fonts - Poppins
    wp_enqueue_style(
        'sleek-google-fonts',
        'https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap',
        [],
        '1.0'
    );    
}
add_action('admin_enqueue_scripts', 'sleek_admin_assets');

// Hook to add admin menu
add_action('admin_menu', 'sleek_ea_add_admin_menu');

function sleek_ea_add_admin_menu() {
    add_menu_page(
        __('Sleek Elementor Addon', 'sleek-elementor-addon'),
        __('Sleek Addon', 'sleek-elementor-addon'),
        'manage_options',
        'sleek-ea-settings',
        'sleek_ea_general_settings_page',
        'dashicons-editor-code',
        75
    );

    add_submenu_page(
        'sleek-ea-settings',
        __('Widgets & Add-ons', 'sleek-elementor-addon'),
        __('Widgets & Add-ons', 'sleek-elementor-addon'),
        'manage_options',
        'sleek-ea-widgets',
        'sleek_ea_widgets_settings_page'
    );

    add_submenu_page(
        'sleek-ea-settings',
        __('Global Features', 'sleek-elementor-addon'),
        __('Global Features', 'sleek-elementor-addon'),
        'manage_options',
        'sleek-ea-global',
        'sleek_ea_global_settings_page'
    );

    add_submenu_page(
        'sleek-ea-settings',
        __('Integrations', 'sleek-elementor-addon'),
        __('Integrations', 'sleek-elementor-addon'),
        'manage_options',
        'sleek-ea-integrations',
        'sleek_ea_integrations_settings_page'
    );
}


if (!function_exists('sleek_ea_save_widget_status')) {
    function sleek_ea_save_widget_status() {
        // Ensure this is an AJAX request
        if (!defined('DOING_AJAX') || !DOING_AJAX) {
            wp_send_json_error(['message' => __('Invalid request.', 'sleek-elementor-addon')]);
            die();
        }

        // Security check
        check_ajax_referer('sleek_ea_save_widget_nonce', '_wpnonce');

        // Ensure user has the correct permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized action.', 'sleek-elementor-addon')]);
            die();
        }

        // Validate inputs
        if (!isset($_POST['widget']) || !isset($_POST['status'])) {
            wp_send_json_error(['message' => __('Invalid input.', 'sleek-elementor-addon')]);
            die();
        }

        $widget_id = isset($_POST['widget']) ? sanitize_text_field(wp_unslash($_POST['widget'])) : '';
        $status = isset($_POST['status']) ? filter_var(wp_unslash($_POST['status']), FILTER_VALIDATE_BOOLEAN) : false;


        // Fetch current settings
        $enabled_widgets = get_option('sleek_ea_enabled_widgets', []);
        if (!is_array($enabled_widgets)) {
            $enabled_widgets = [];
        }

        // Update widget status
        if ($status) {
            $enabled_widgets[$widget_id] = true;
        } else {
            unset($enabled_widgets[$widget_id]);
        }

        // Save settings
        update_option('sleek_ea_enabled_widgets', $enabled_widgets);

        // Debugging log
        do_action('sleek_ea_custom_log', 'Widget ' . $widget_id . ' updated to ' . ($status ? 'enabled' : 'disabled'));

        // Send success response
        wp_send_json_success(['message' => __('Widget settings updated.', 'sleek-elementor-addon')]);
        die();
    }
}
add_action('wp_ajax_sleek_ea_save_widget_status', 'sleek_ea_save_widget_status');

// Activation Hook to Set Flag
function sleek_ea_activate_plugin() {
    update_option('sleek_ea_plugin_activated', true);
}
register_activation_hook(__FILE__, 'sleek_ea_activate_plugin');

// Redirect After Activation & Set Transient for Notice
function sleek_ea_redirect_after_activation() {
    if (get_option('sleek_ea_plugin_activated', false)) {
        delete_option('sleek_ea_plugin_activated');

        // Set a transient to show the notice after redirection
        set_transient('sleek_ea_elementor_notice', true, 60);

        wp_safe_redirect(admin_url('admin.php?page=sleek-ea-settings'));
        exit;
    }
}
add_action('admin_init', 'sleek_ea_redirect_after_activation');


// Show Dismissible Notice on the Settings Page
function sleek_ea_show_admin_notice() {
    $screen = get_current_screen();

    if ($screen && $screen->id === 'toplevel_page_sleek-ea-settings') {
        if (get_transient('sleek_ea_elementor_notice')) {
            if (!did_action('elementor/loaded')) {
                echo '<div class="notice notice-error is-dismissible sleek-ea-elementor-notice">
                        <p><strong>You must install Elementor for the plugin to work.</strong></p>
                     </div>';
            }

            // Delete the transient after displaying the notice
            delete_transient('sleek_ea_elementor_notice');
        }
    }
}
add_action('admin_notices', 'sleek_ea_show_admin_notice');


add_action('admin_enqueue_scripts', 'sleek_ea_enqueue_admin_scripts');
function sleek_ea_enqueue_admin_scripts() {
    // Only load on plugin settings page (optional improvement)
    $screen = get_current_screen();
    if ($screen && strpos($screen->id, 'sleek-ea') === false) {
        return;
    }

    wp_enqueue_script(
        'sleek-ea-widget-toggle',
        plugin_dir_url(__FILE__) . 'assets/js/sleek-widget-toggle.js',
        ['jquery'], // dependencies
        '1.0',
        true // in footer
    );

    wp_localize_script('sleek-ea-widget-toggle', 'sleekWidgetToggle', [
        'ajax_url'     => admin_url('admin-ajax.php'),
        'toggle_nonce' => wp_create_nonce('sleek_ea_toggle_all_widgets_nonce'),
        'save_nonce'   => wp_create_nonce('sleek_ea_save_widget_nonce'),
    ]);
}
