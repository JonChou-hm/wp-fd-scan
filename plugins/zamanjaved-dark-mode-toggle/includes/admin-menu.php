<?php

function zjdm_admin_menu() {
    add_menu_page(
        'ZJ Dark Mode',
        'ZJ Dark Mode',
        'manage_options',
        'zjdm-settings',
        'zjdm_settings_page',
        'dashicons-lightbulb'
    );
}
add_action('admin_menu', 'zjdm_admin_menu');