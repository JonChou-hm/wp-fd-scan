<?php
// Register settings
function rwr_sip_calculator_register_settings() {
    register_setting('rwr_sip_settings_group', 'rwr_sip_calculator_title', 'sanitize_text_field');
    register_setting('rwr_sip_settings_group', 'rwr_sip_calculator_title_color', 'sanitize_hex_color');
    register_setting('rwr_sip_settings_group', 'rwr_sip_range_color', 'sanitize_hex_color');
    register_setting('rwr_sip_settings_group', 'rwr_sip_button_color', 'sanitize_hex_color');
    register_setting('rwr_sip_settings_group', 'rwr_sip_background_color', 'sanitize_hex_color');

    add_settings_field(
        'rwr_sip_background_color',
        'Background Color',
        'rwr_sip_background_color_callback',
        'rwr-sip-settings',
        'rwr_sip_main_section'
    );


    add_settings_section(
        'rwr_sip_main_section',
        'General Settings',
        null,
        'rwr-sip-settings'
    );

    add_settings_field(
        'rwr_sip_calculator_title',
        'Calculator Title',
        'rwr_sip_calculator_title_callback',
        'rwr-sip-settings',
        'rwr_sip_main_section'
    );

    add_settings_field(
        'rwr_sip_calculator_title_color',
        'Title Color',
        'rwr_sip_calculator_title_color_callback',
        'rwr-sip-settings',
        'rwr_sip_main_section'
    );

    add_settings_field(
        'rwr_sip_range_color',
        'Range Slider Color',
        'rwr_sip_range_color_callback',
        'rwr-sip-settings',
        'rwr_sip_main_section'
    );
}
add_action('admin_init', 'rwr_sip_calculator_register_settings');

// Callback functions for fields
function rwr_sip_calculator_title_callback() {
    $value = get_option('rwr_sip_calculator_title', '');
    echo '<input type="text" name="rwr_sip_calculator_title" value="' . esc_attr($value) . '" />';
}

function rwr_sip_calculator_title_color_callback() {
    $value = get_option('rwr_sip_calculator_title_color', '#000000');
    echo '<input type="color" name="rwr_sip_calculator_title_color" value="' . esc_attr($value) . '" />';
}

function rwr_sip_range_color_callback() {
    $value = get_option('rwr_sip_range_color', '#0073aa');
    echo '<input type="color" name="rwr_sip_range_color" value="' . esc_attr($value) . '" />';
}

function rwr_sip_background_color_callback() {
    $value = get_option('rwr_sip_background_color', '#ffffff');
    echo '<input type="color" name="rwr_sip_background_color" value="' . esc_attr($value) . '" />';
}

