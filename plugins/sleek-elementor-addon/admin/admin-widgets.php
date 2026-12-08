<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function sleek_ea_widgets_settings_page() {
    // Fetch enabled widgets from database
    $enabled_widgets = get_option('sleek_ea_enabled_widgets', []);

    // Define all available widgets dynamically
    $plugin_url = plugin_dir_url(__FILE__);

    $widgets = [
        'sleek_gradient_heading' => [
            'name' => 'Sleek Gradient Heading',
            'icon' => $plugin_url . '../assets/icons/gradient-heading.png',
        ],
        'sleek_gradient_button' => [
            'name' => 'Sleek Gradient Button',
            'icon' => $plugin_url . '../assets/icons/gradient-button.png',
        ],
        'sleek_icon_box' => [
            'name' => 'Sleek Icon Box',
            'icon' => $plugin_url . '../assets/icons/icon-box.png',
        ],
        'sleek_image_box' => [
            'name' => 'Sleek Image Box',
            'icon' => $plugin_url . '../assets/icons/image-box.png',
        ],
        'sleek_flip_box' => [
            'name' => 'Sleek Flip Box',
            'icon' => $plugin_url . '../assets/icons/flip-box.png',
        ],
    ];
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
    // Check if all widgets are enabled
    $all_enabled = count($enabled_widgets) === count($widgets);
    ?>

    <div>
        <?php sleek_ea_settings_header(); ?> <!-- Add the header -->
        <h1 class="sleek-admin-wrapper-font"><?php esc_html_e('Widgets & Add-ons', 'sleek-elementor-addon'); ?></h1>
        <?php sleek_ea_admin_tabs('sleek-ea-widgets'); ?>

        <!-- Master Enable/Disable Buttons -->
        <div class="sleek-ea-widgets-bg p-4 rounded-lg shadow-md">
            <div class="sleek-ea-widgets-flex sleek-ea-widgets-between">
                <h2 class="text-xl font-bold sleek-admin-wrapper-font"><?php esc_html_e('Use this to switch on or off ALL Widgets & Add-ons at once.', 'sleek-elementor-addon'); ?></h2>
                
                <div>
                    <button id="sleek-enable-all" class="sleek-toggle-button-enable px-6 py-2 text-white rounded-md mt-3 bg-green-500">
                        <?php esc_html_e('Enable All', 'sleek-elementor-addon'); ?>
                    </button>
                    <button id="sleek-disable-all" class="sleek-toggle-button-disable px-6 py-2 text-white rounded-md mt-3 bg-gray-500">
                        <?php esc_html_e('Disable All', 'sleek-elementor-addon'); ?>
                    </button>
                </div>
            </div>
        </div>

        <div class="sleek-ea-widgets-bg p-4 rounded-lg shadow-md">
            <div id="sleek-ea-widgets-list" class="sleek-ea-widgets-mt">
                <?php foreach ($widgets as $widget_id => $widget): ?>
                    <div class="sleek-ea-widgets-item sleek-ea-widgets-flex sleek-ea-widgets-center sleek-ea-widgets-between bg-gray-100 p-4 rounded-lg sleek-ea-widgets-mt">
                        <div class="sleek-ea-widgets-flex sleek-ea-widgets-center sleek-ea-widgets-space">
                            <img src="<?php echo esc_url($widget['icon']); ?>" class="w-10 h-10" alt="<?php echo esc_attr($widget['name']); ?>">
                            <h3 class="text-lg font-bold sleek-admin-wrapper-font"><?php echo esc_html($widget['name']); ?></h3>
                        </div>
                        <label class="relative inline-sleek-ea-widgets-flex sleek-ea-widgets-center cursor-pointer">
                            <input type="checkbox" class="sr-only sleek-ea-widgets-toggle" data-widget-id="<?php echo esc_attr($widget_id); ?>" 
                                <?php checked(!empty($enabled_widgets[$widget_id]), true); ?> >
                            <div class="w-11 h-6 bg-gray-200 rounded-full peer peer-checked:bg-green-500"></div>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php
    // phpcs:enable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
}

// Handle individual widget toggle AJAX
add_action('wp_ajax_sleek_ea_save_widget_status', function () {
    check_ajax_referer('sleek_ea_save_widget_nonce', '_wpnonce');

    $widget_id = isset($_POST['widget']) ? sanitize_text_field(wp_unslash($_POST['widget'])) : '';
    $status = isset($_POST['status']) ? absint(wp_unslash($_POST['status'])) : 0;

    $enabled_widgets = get_option('sleek_ea_enabled_widgets', []);

    if ($status) {
        $enabled_widgets[$widget_id] = true;
    } else {
        unset($enabled_widgets[$widget_id]);
    }

    update_option('sleek_ea_enabled_widgets', $enabled_widgets);

    wp_send_json_success(['enabled_widgets' => $enabled_widgets]);
});

// Handle master enable/disable AJAX
add_action('wp_ajax_sleek_ea_toggle_all_widgets', function () {
    check_ajax_referer('sleek_ea_toggle_all_widgets_nonce', '_wpnonce');

    $status = isset($_POST['status']) ? absint(wp_unslash($_POST['status'])) : 0;

    $widgets = [
        'sleek_gradient_heading',
        'sleek_gradient_button',
        'sleek_icon_box',
        'sleek_image_box',
        'sleek_flip_box',
    ];

    $enabled_widgets = ($status) ? array_fill_keys($widgets, true) : [];

    update_option('sleek_ea_enabled_widgets', $enabled_widgets);

    wp_send_json_success(['enabled_widgets' => $enabled_widgets]);
});
