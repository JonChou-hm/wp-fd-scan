<?php
/**
 * Add plugin menu pages
 */
function wpmp_add_menu_pages() {
    add_menu_page(
        __('WP Mas Posts', 'wp-mas-posts'),
        __('WP Mas Posts', 'wp-mas-posts'),
        'manage_options',
        'wp-mas-posts',
        'wpmp_page_callback',
        'dashicons-screenoptions'
    );

    global $general_page_hook;

    $general_page_hook = add_submenu_page(
        'wp-mas-posts',
        __('General', 'wp-mas-posts'),
        __('General', 'wp-mas-posts'),
        'manage_options',
        'wp-mas-general',
        'wpmp_general_callback'
    );

    global $options_page_hook;

    $options_page_hook = add_submenu_page(
        'wp-mas-posts',
        __('Styles & Settings', 'wp-mas-posts'),
        __('Styles & Settings', 'wp-mas-posts'),
        'manage_options',
        'wp-mas-options',
        'wpmp_options_callback'
    );

    global $information_page_hook;

    $information_page_hook = add_submenu_page(
        'wp-mas-posts',
        __('Information', 'wp-mas-posts'),
        __('Information', 'wp-mas-posts'),
        'manage_options',
        'wp-mas-information',
        'wpmp_information_callback'
    );

    remove_submenu_page('wp-mas-posts', 'wp-mas-posts');
}
add_action('admin_menu', 'wpmp_add_menu_pages');

/**
 * plugin main page callback
 */
function wpmp_page_callback() {
    include WPMP_ADMIN_PATH . 'general-page.php';
}

/**
 * General submenu page callback
 */
function wpmp_general_callback() {
    include WPMP_ADMIN_PATH . 'general-page.php';
}

/**
 * Options submenu page callback
 */
function wpmp_options_callback() {
    include WPMP_ADMIN_PATH . 'options-page.php';
}

/**
 * Information submenu page callback
 */
function wpmp_information_callback() {
    include WPMP_ADMIN_PATH . 'information-page.php';
}