<?php
/*
Plugin Name: Custom 404 Redirect
Plugin URI: https://graphixlab.ch/plugins
Description: A plugin to redirect 404 pages to a custom page or keep the default behavior.
Version: 1.2
Author: Bogdan Anton
Author URI: https://graphixlab.ch
Copyright: © 2024 GraphixLAB. All rights reserved.
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Ensure the file is not directly accessed
if (!defined('ABSPATH')) {
    exit;
}

// Function to handle 404 redirects
function custom_404_redirect() {
    $status = get_option('custom_404_redirect_status');
    $redirect_type = get_option('custom_404_redirect_type');
    $page_id = get_option('custom_404_redirect_page_id');

    if ($status == 'enabled' && is_404()) {
        if ($redirect_type == 'page_id' && !empty($page_id)) {
            wp_redirect(get_permalink($page_id));
            exit();
        }
    }
}
add_action('template_redirect', 'custom_404_redirect');

// Add admin menu for settings page
function custom_404_redirect_menu() {
    add_menu_page(
        'Custom 404 Redirect Settings',   // Page title
        '404 Redirect',                   // Menu title
        'manage_options',                 // Capability
        'custom-404-redirect',            // Menu slug
        'custom_404_redirect_settings_page', // Callback function
        'dashicons-admin-settings'        // Icon
    );
}
add_action('admin_menu', 'custom_404_redirect_menu');

// Enqueue custom admin CSS for the settings page
function custom_404_redirect_enqueue_admin_styles() {
    wp_enqueue_style(
        'custom-404-redirect-admin-styles',              // Handle
        plugin_dir_url(__FILE__) . 'admin-settings.css', // Source
        array(),                                         // Dependencies (empty array means no dependencies)
        '1.0.0'                                          // Version
    );
}
add_action('admin_enqueue_scripts', 'custom_404_redirect_enqueue_admin_styles');

// Enqueue custom admin JS for the settings page
function custom_404_redirect_enqueue_admin_scripts() {
    wp_enqueue_script(
        'custom-404-redirect-admin-script',              // Handle
        plugin_dir_url(__FILE__) . 'admin-settings.js', // Source (assuming you will create this file)
        array('jquery'),                                  // Dependencies
        '1.0.0',                                          // Version
        true                                              // Load in footer
    );
}
add_action('admin_enqueue_scripts', 'custom_404_redirect_enqueue_admin_scripts');

// Display the settings page content
function custom_404_redirect_settings_page() {
    ?>
    <div class="wrap">
        <h1>Custom 404 Redirect Settings</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('custom_404_redirect_settings_group');
            do_settings_sections('custom-404-redirect');
            submit_button();
            ?>
        </form>
        <div class="donation-section">
            <p>If you find this plugin useful, please consider donating:</p>
            <a href="https://paypal.me/BogdanIonutAnton" target="_blank" class="button button-primary">
                Donate via PayPal
            </a>
        </div>
    </div>
    <?php
}

// Register plugin settings
function custom_404_redirect_settings_init() {
    register_setting('custom_404_redirect_settings_group', 'custom_404_redirect_status');
    register_setting('custom_404_redirect_settings_group', 'custom_404_redirect_type');
    register_setting('custom_404_redirect_settings_group', 'custom_404_redirect_page_id');

    add_settings_section(
        'custom_404_redirect_settings_section', // ID
        'Settings',                             // Title
        null,                                   // Callback
        'custom-404-redirect'                   // Page
    );

    add_settings_field(
        'custom_404_redirect_status', // ID
        'Status',                     // Title
        'custom_404_redirect_status_render', // Callback function
        'custom-404-redirect',        // Page
        'custom_404_redirect_settings_section' // Section
    );

    add_settings_field(
        'custom_404_redirect_type', // ID
        'Redirect Type',            // Title
        'custom_404_redirect_type_render', // Callback function
        'custom-404-redirect',      // Page
        'custom_404_redirect_settings_section' // Section
    );

    add_settings_field(
        'custom_404_redirect_page_id', // ID
        'Page',                        // Title (modified to 'Page')
        'custom_404_redirect_page_id_render', // Callback function (modified to render dropdown)
        'custom-404-redirect',         // Page
        'custom_404_redirect_settings_section' // Section
    );
}
add_action('admin_init', 'custom_404_redirect_settings_init');

// Render Status field (Enable/Disable switch)
function custom_404_redirect_status_render() {
    $status = get_option('custom_404_redirect_status', 'disabled');
    ?>
    <label class="switch">
        <input type="checkbox" name="custom_404_redirect_status" value="enabled" <?php checked($status, 'enabled'); ?>>
        <span class="slider round"></span>
    </label>
    <?php
}

// Render Redirect Type field (Default/Page ID)
function custom_404_redirect_type_render() {
    $redirect_type = get_option('custom_404_redirect_type', 'default');
    ?>
    <select name="custom_404_redirect_type" id="custom_404_redirect_type">
        <option value="default" <?php selected($redirect_type, 'default'); ?>>Default</option>
        <option value="page_id" <?php selected($redirect_type, 'page_id'); ?>>Page</option>
    </select>
    <?php
}

// Render Page ID field as a dropdown with all available pages
function custom_404_redirect_page_id_render() {
    $selected_page_id = get_option('custom_404_redirect_page_id', '');
    $redirect_type = get_option('custom_404_redirect_type', 'default');

    // Get all published pages
    $pages = get_pages(array('post_status' => 'publish'));

    ?>
    <select name="custom_404_redirect_page_id" id="custom_404_redirect_page_id" <?php if ($redirect_type != 'page_id') echo 'disabled'; ?>>
        <option value="">Select a Page</option>
        <?php foreach ($pages as $page): ?>
            <option value="<?php echo esc_attr($page->ID); ?>" <?php selected($selected_page_id, $page->ID); ?>>
                <?php echo esc_html($page->post_title); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php
}
