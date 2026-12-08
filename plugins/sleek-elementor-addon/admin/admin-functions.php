<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Function to display navigation tabs in the settings pages
function sleek_ea_admin_tabs($current = 'sleek-ea-settings') {
    $tabs = [
        'sleek-ea-settings'    => ['label' => __('General', 'sleek-elementor-addon'), 'icon' => 'dashicons-admin-generic'],
        'sleek-ea-widgets'     => ['label' => __('Widgets & Add-ons', 'sleek-elementor-addon'), 'icon' => 'dashicons-welcome-widgets-menus'],
        'sleek-ea-global'      => ['label' => __('Global Features', 'sleek-elementor-addon'), 'icon' => 'dashicons-admin-site'],
        'sleek-ea-integrations' => ['label' => __('Integrations', 'sleek-elementor-addon'), 'icon' => 'dashicons-networking'],
    ];

    echo '<div class="nav-tab-wrapper sleek-admin-wrapper-font">';
    foreach ($tabs as $tab => $data) {
        $active = ($tab === $current) ? 'nav-tab-active' : '';
        echo '<a class="nav-tab ' . esc_attr($active) . '" href="?page=' . esc_attr($tab) . '">
                <span class="dashicons ' . esc_attr($data['icon']) . '"></span>
                ' . esc_html($data['label']) . '
              </a>';
    }
    echo '</div>';
}

function sleek_admin_enqueue_styles($hook) {
    // Load styles only on the plugin settings page
    if ($hook !== 'toplevel_page_sleek-addons') {
        return;
    }
    wp_enqueue_style('sleek-admin-style', plugins_url('assets/css/admin-style.css', __FILE__), [], '1.0.0');
}
add_action('admin_enqueue_scripts', 'sleek_admin_enqueue_styles');

// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage

function sleek_ea_settings_header() {
    // Get the URL to your plugin directory
    $plugin_url = plugin_dir_url(__FILE__);

    // Define the full image URL
    $image_url = $plugin_url . '../assets/img/sleek.png';

    ?>
    <div class="sleek-header">
        <img src="<?php echo esc_url($image_url); ?>" alt="Sleek Addons Logo">
        <div class="sleek-banner sleek-admin-wrapper-font">
            <span>Get Sleek Addons PRO</span>
            <p>Supercharge your Elementor with PRO Widgets & Addons.</p>
            <a href="https://elenovadigital.com/" target="_blank" class="sleek-button">Get Pro</a>
        </div>
    </div>
    <?php
}

// phpcs:enable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage

function sleek_ea_toggle_widget() {
    // Verify nonce for security
    check_ajax_referer('sleek_ea_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => __('Unauthorized action.', 'sleek-elementor-addon')]);
    }

    $widget_id = isset($_POST['widget_id']) ? sanitize_text_field(wp_unslash($_POST['widget_id'])) : '';
    $status = isset($_POST['status']) ? filter_var(wp_unslash($_POST['status']), FILTER_VALIDATE_BOOLEAN) : false;


    // Fetch current widget settings
    $widgets_settings = get_option('sleek_ea_widgets_settings', []);

    // Ensure it's an array
    if (!is_array($widgets_settings)) {
        $widgets_settings = [];
    }

    // Update or remove widget
    if ($status) {
        $widgets_settings[$widget_id] = true;
    } else {
        unset($widgets_settings[$widget_id]);
    }

    // Save the updated widget settings
    update_option('sleek_ea_widgets_settings', $widgets_settings);

    // Return success response
    wp_send_json_success(['message' => __('Widget settings updated.', 'sleek-elementor-addon')]);
}
add_action('wp_ajax_sleek_ea_toggle_widget', 'sleek_ea_toggle_widget');


function sleek_ea_admin_scripts() {
    wp_enqueue_script('sleek-ea-admin-js', plugin_dir_url(__FILE__) . 'admin.js', array('jquery'), '1.0.0', true);
    wp_localize_script('sleek-ea-admin-js', 'sleekEA', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('sleek_ea_nonce'),
    ));
}
add_action('admin_enqueue_scripts', 'sleek_ea_admin_scripts');
