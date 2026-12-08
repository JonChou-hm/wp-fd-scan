<?php
if (!defined('ABSPATH')) exit;
function uwac_admin_menu_function() {
    $menu_slug = 'uwacmz_account';
    $menu_title = __('Ultimate Whatsapp & WordPress Chat', 'ultimate-chat');
    $capability = 'manage_options';
    $icon = 'dashicons-whatsapp';

    add_menu_page(
        $menu_title,
        $menu_title,
        $capability,
        $menu_slug,
        'uwacmz_account_func_handler',
        $icon
    );

    $submenus = [
        [
            'parent_slug' => $menu_slug,
            'page_title'  => __('About Chat Plugin', 'ultimate-chat'),
            'menu_title'  => __('About Chat Plugin', 'ultimate-chat'),
            'capability'  => $capability,
            'menu_slug'   => 'uwacmz_about_plugin',
            'callback'    => 'uwacmz_about_plugin_func_handler'
        ],
    ];

    foreach ($submenus as $submenu) {
        add_submenu_page(
            $submenu['parent_slug'],
            $submenu['page_title'],
            $submenu['menu_title'],
            $submenu['capability'],
            $submenu['menu_slug'],
            $submenu['callback']
        );
    }
}
add_action('admin_menu', 'uwac_admin_menu_function');


function uwacmz_account_func_handler() {
    $media_url = site_url('wp-admin/upload.php');

    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['uwac_save_settings'])) {
        $nonce = isset($_POST['uwac_save_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['uwac_save_settings_nonce'])) : '';

        if (wp_verify_nonce($nonce, 'uwac_save_settings_action')) {

            $settings = [
                'activeac_one'     => sanitize_text_field(wp_unslash($_POST['activeac_one'] ?? '')),
                'singleacname_one' => sanitize_text_field(wp_unslash($_POST['singleacname_one'] ?? '')),
                'singlerole_one'   => sanitize_text_field(wp_unslash($_POST['singlerole_one'] ?? '')),
                'singlepm_one'     => sanitize_text_field(wp_unslash($_POST['singlepm_one'] ?? '')),
                'uwac_contact_one' => sanitize_text_field(wp_unslash($_POST['uwac_contact_one'] ?? '')),
                'singlenumber_one' => sanitize_text_field(wp_unslash($_POST['singlenumber_one'] ?? '')),
                'activeac_two'     => sanitize_text_field(wp_unslash($_POST['activeac_two'] ?? '')),
                'singleacname_two' => sanitize_text_field(wp_unslash($_POST['singleacname_two'] ?? '')),
                'singlerole_two'   => sanitize_text_field(wp_unslash($_POST['singlerole_two'] ?? '')),
                'singlepm_two'     => sanitize_text_field(wp_unslash($_POST['singlepm_two'] ?? '')),
                'uwac_contact_two' => sanitize_text_field(wp_unslash($_POST['uwac_contact_two'] ?? '')),
                'singlenumber_two' => sanitize_text_field(wp_unslash($_POST['singlenumber_two'] ?? '')),
                'activewidget'     => sanitize_text_field(wp_unslash($_POST['activewidget'] ?? '')),
                'widgetbtntxt'     => sanitize_text_field(wp_unslash($_POST['widgetbtntxt'] ?? '')),
                'widgetheadertxt'  => sanitize_text_field(wp_unslash($_POST['widgetheadertxt'] ?? '')),
                'widgetheaderdes'  => sanitize_text_field(wp_unslash($_POST['widgetheaderdes'] ?? '')),
                'widgetreplytxt'   => sanitize_text_field(wp_unslash($_POST['widgetreplytxt'] ?? '')),
                'displaywidget'    => sanitize_text_field(wp_unslash($_POST['displaywidget'] ?? '')),
                'widgetposition'   => sanitize_text_field(wp_unslash($_POST['widgetposition'] ?? '')),
                'widgetcolor'      => sanitize_text_field(wp_unslash($_POST['widgetcolor'] ?? '')),
                'picurlwhts_one'   => esc_url_raw(wp_unslash($_POST['picurlwhts_one'] ?? '')),
                'picurlwhts_two'   => esc_url_raw(wp_unslash($_POST['picurlwhts_two'] ?? '')),
                'widgeticon'   => esc_url_raw(wp_unslash($_POST['widgeticon'] ?? '')),
            ];

            update_option('uwac_settings', $settings);

            echo '<div class="updated-uwac-setting"><p>' . esc_html__('Settings saved successfully', 'ultimate-chat') . '</p></div>';
        } else {
            echo '<div class="error"><p>' . esc_html__('Nonce verification failed. Please try again.', 'ultimate-chat') . '</p></div>';
        }
    }

    $saved_settings = get_option('uwac_settings', []);

    require_once plugin_dir_path(__FILE__) . 'setting/uwacmz-admin.php';

}


function uwacmz_about_plugin_func_handler(){
    include 'setting/about.php';
}

function uwacmz_widget_load() {
    require_once 'widget/widget-template-handler.php';
}
add_action('wp_footer', 'uwacmz_widget_load');