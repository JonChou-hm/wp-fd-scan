<?php
const CSES_INTVAL_OPTION = ['sanitize_callback' => 'intval'];
const CSES_TEXT_FIELD_OPTION = ['sanitize_callback' => 'sanitize_text_field'];
const CSES_ARRAY_SANITIZE_OPTION = ['sanitize_callback' => 'cses_sanitize_array'];

function cses_register_settings() {
    if (isset($_POST['cses_nonce'])) {
        $nonce = sanitize_text_field(wp_unslash($_POST['cses_nonce']));
        if (!wp_verify_nonce($nonce, 'cses_nonce_action')) {
            die(esc_html_e('Nonce verification failed', 'cs-easy-share'));
        }
    }
    
    register_setting('cses_options_group', 'cses_enable_box', CSES_INTVAL_OPTION);
    register_setting('cses_options_group', 'cses_enable_fontawesome', CSES_INTVAL_OPTION);
    register_setting('cses_options_group', 'cses_question_text', CSES_TEXT_FIELD_OPTION);
    register_setting('cses_options_group', 'cses_display_location', CSES_ARRAY_SANITIZE_OPTION);
    register_setting('cses_options_group', 'cses_display_position', CSES_TEXT_FIELD_OPTION);
    register_setting('cses_options_group', 'cses_display_buttons', CSES_ARRAY_SANITIZE_OPTION);
    register_setting('cses_options_group', 'cses_display_icon_names', CSES_INTVAL_OPTION);

    if (isset($_GET['settings-updated']) && $_GET['settings-updated'] == 'true') {
        add_settings_error(
            'cses_message',
            esc_html__('Configuration saved successfully.', 'cs-easy-share'),
            'updated'
        );
    }
}
add_action('admin_init', 'cses_register_settings');

function cses_sanitize_array($input) {
    return array_map('sanitize_text_field', (array)$input);
}